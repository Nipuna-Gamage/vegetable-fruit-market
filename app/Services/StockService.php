<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function receive(array $data, int $userId): StockReceiving
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage stock')) {
            throw new AuthorizationException('Unauthorized to receive stock.');
        }

        if (empty($data['items']) || !is_array($data['items'])) {
            throw ValidationException::withMessages(['items' => 'At least one receiving item is required.']);
        }

        return DB::transaction(function () use ($data, $userId) {
            $receiving = StockReceiving::create([
                'reference_no' => $data['reference_no'] ?? ('GRN-' . now()->format('ymd-His')),
                'received_at' => $data['received_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $farmerIds = collect($data['items'])->pluck('farmer_id')->unique()->sort()->values()->all();
            Farmer::query()->whereIn('id', $farmerIds)->orderBy('id')->lockForUpdate()->get();

            foreach ($data['items'] as $item) {
                $qty = Decimal::qty($item['quantity_received'] ?? '0');
                $buyingPrice = Decimal::money($item['buying_price'] ?? '0');
                $sellingPrice = Decimal::money($item['selling_price'] ?? '0');

                if (!Decimal::gt($qty, '0.000', 3) || !Decimal::gt($buyingPrice, '0.00', 2) || !Decimal::gt($sellingPrice, '0.00', 2)) {
                    throw ValidationException::withMessages(['items' => 'Quantity and prices must be greater than zero.']);
                }

                $batch = $receiving->items()->create([
                    'farmer_id' => $item['farmer_id'],
                    'product_id' => $item['product_id'],
                    'quantity_received' => $qty,
                    'quantity_sold' => Decimal::zero(3),
                    'quantity_damaged' => Decimal::zero(3),
                    'quantity_returned' => Decimal::zero(3),
                    'buying_price' => $buyingPrice,
                    'selling_price' => $sellingPrice,
                ]);

                // Credit farmer account for the goods received
                $totalCredit = Decimal::mul($qty, $buyingPrice, 2);
                FarmerAccountEntry::create([
                    'farmer_id' => $item['farmer_id'],
                    'entry_type' => 'receiving',
                    'source_type' => StockReceivingItem::class,
                    'source_id' => $batch->id,
                    'debit' => Decimal::zero(2),
                    'credit' => $totalCredit,
                    'entry_date' => now()->toDateString(),
                    'description' => "GRN {$receiving->reference_no} Batch #{$batch->id}: {$qty} units @ Rs {$buyingPrice}",
                    'created_by' => $userId,
                ]);
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'stock.received',
                'subject_type' => StockReceiving::class,
                'subject_id' => $receiving->id,
                'description' => "Stock received with reference {$receiving->reference_no}",
                'created_at' => now(),
            ]);

            return $receiving->load(['items.farmer', 'items.product.unit']);
        }, 3);
    }

    public function adjust(int $batchId, string $type, int|float|string $quantity, string $reason, int $userId): StockAdjustment
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage stock')) {
            throw new AuthorizationException('Unauthorized to adjust stock.');
        }

        return DB::transaction(function () use ($batchId, $type, $quantity, $reason, $userId) {
            $batch = StockReceivingItem::query()->lockForUpdate()->with(['product', 'farmer'])->findOrFail($batchId);
            $qty = Decimal::qty($quantity);
            $available = $batch->remaining_quantity;

            if (!Decimal::gt($qty, '0.000', 3) || Decimal::gt($qty, $available, 3)) {
                throw ValidationException::withMessages([
                    'quantity' => "Cannot adjust {$qty} units. Available in batch #{$batch->id} is {$available}.",
                ]);
            }

            if (!in_array($type, ['damaged', 'returned'], true)) {
                throw ValidationException::withMessages(['type' => 'Adjustment type must be damaged or returned.']);
            }

            if ($type === 'damaged') {
                $batch->quantity_damaged = Decimal::add($batch->quantity_damaged, $qty, 3);
            } elseif ($type === 'returned') {
                Farmer::query()->lockForUpdate()->findOrFail($batch->farmer_id);
                $batch->quantity_returned = Decimal::add($batch->quantity_returned, $qty, 3);

                // If returned to farmer, debit farmer account (reduces market payable to farmer)
                $debitAmount = Decimal::mul($qty, $batch->buying_price, 2);
                FarmerAccountEntry::create([
                    'farmer_id' => $batch->farmer_id,
                    'entry_type' => 'return',
                    'source_type' => StockReceivingItem::class,
                    'source_id' => $batch->id,
                    'debit' => $debitAmount,
                    'credit' => Decimal::zero(2),
                    'entry_date' => now()->toDateString(),
                    'description' => "Return to farmer: {$qty} units of {$batch->product->name} (Batch #{$batch->id}). Reason: {$reason}",
                    'created_by' => $userId,
                ]);
            }

            $batch->save();

            $adjustment = StockAdjustment::create([
                'stock_receiving_item_id' => $batch->id,
                'type' => $type,
                'quantity' => $qty,
                'reason' => $reason,
                'adjusted_at' => now(),
                'created_by' => $userId,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'stock.adjusted',
                'subject_type' => StockAdjustment::class,
                'subject_id' => $adjustment->id,
                'description' => "Batch #{$batch->id} ({$batch->product->name}) adjusted: {$qty} marked as {$type}. Reason: {$reason}",
                'created_at' => now(),
            ]);

            return $adjustment;
        }, 3);
    }

    public function remaining(StockReceivingItem $batch): string
    {
        $deductions = Decimal::sum([
            $batch->quantity_sold,
            $batch->quantity_damaged,
            $batch->quantity_returned,
        ], 3);

        return Decimal::max('0.000', Decimal::sub($batch->quantity_received, $deductions, 3), 3);
    }
}

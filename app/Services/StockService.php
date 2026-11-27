<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FarmerAccountEntry;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function receive(array $data, int $userId): StockReceiving
    {
        return DB::transaction(function () use ($data, $userId) {
            $receiving = StockReceiving::create([
                'reference_no' => $data['reference_no'] ?? ('GRN-' . now()->format('ymd-His')),
                'received_at' => $data['received_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            foreach ($data['items'] as $item) {
                $qty = (float) $item['quantity_received'];
                $buyingPrice = (float) $item['buying_price'];
                $sellingPrice = (float) $item['selling_price'];

                if ($qty <= 0 || $buyingPrice <= 0 || $sellingPrice <= 0) {
                    throw ValidationException::withMessages(['items' => 'Quantity and prices must be greater than zero.']);
                }

                $batch = $receiving->items()->create([
                    'farmer_id' => $item['farmer_id'],
                    'product_id' => $item['product_id'],
                    'quantity_received' => $qty,
                    'quantity_sold' => 0,
                    'quantity_damaged' => 0,
                    'quantity_returned' => 0,
                    'buying_price' => $buyingPrice,
                    'selling_price' => $sellingPrice,
                ]);

                // Credit farmer account for the goods received
                $totalCredit = round($qty * $buyingPrice, 2);
                FarmerAccountEntry::create([
                    'farmer_id' => $item['farmer_id'],
                    'entry_type' => 'receiving',
                    'source_type' => StockReceivingItem::class,
                    'source_id' => $batch->id,
                    'debit' => 0,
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

    public function adjust(int $batchId, string $type, float $quantity, string $reason, int $userId): StockAdjustment
    {
        return DB::transaction(function () use ($batchId, $type, $quantity, $reason, $userId) {
            $batch = StockReceivingItem::query()->lockForUpdate()->with(['product', 'farmer'])->findOrFail($batchId);
            $available = (float) $batch->remaining_quantity;

            if ($quantity <= 0 || $quantity > $available) {
                throw ValidationException::withMessages([
                    'quantity' => "Cannot adjust {$quantity} units. Available in batch #{$batch->id} is {$available}.",
                ]);
            }

            if (!in_array($type, ['damaged', 'returned'])) {
                throw ValidationException::withMessages(['type' => 'Adjustment type must be damaged or returned.']);
            }

            if ($type === 'damaged') {
                $batch->quantity_damaged = round((float) $batch->quantity_damaged + $quantity, 3);
            } elseif ($type === 'returned') {
                $batch->quantity_returned = round((float) $batch->quantity_returned + $quantity, 3);

                // If returned to farmer, debit farmer account (reduces market payable to farmer)
                $debitAmount = round($quantity * (float) $batch->buying_price, 2);
                FarmerAccountEntry::create([
                    'farmer_id' => $batch->farmer_id,
                    'entry_type' => 'return',
                    'source_type' => StockReceivingItem::class,
                    'source_id' => $batch->id,
                    'debit' => $debitAmount,
                    'credit' => 0,
                    'entry_date' => now()->toDateString(),
                    'description' => "Return to farmer: {$quantity} units of {$batch->product->name} (Batch #{$batch->id}). Reason: {$reason}",
                    'created_by' => $userId,
                ]);
            }

            $batch->save();

            $adjustment = StockAdjustment::create([
                'stock_receiving_item_id' => $batch->id,
                'type' => $type,
                'quantity' => $quantity,
                'reason' => $reason,
                'adjusted_at' => now(),
                'created_by' => $userId,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'stock.adjusted',
                'subject_type' => StockAdjustment::class,
                'subject_id' => $adjustment->id,
                'description' => "Batch #{$batch->id} ({$batch->product->name}) adjusted: {$quantity} marked as {$type}. Reason: {$reason}",
                'created_at' => now(),
            ]);

            return $adjustment;
        }, 3);
    }

    public function remaining(StockReceivingItem $batch): float
    {
        return max(0, round(
            (float) $batch->quantity_received - (float) $batch->quantity_sold - (float) $batch->quantity_damaged - (float) $batch->quantity_returned,
            3
        ));
    }
}

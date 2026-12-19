<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\FarmerPayment;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function __construct(protected ?TreasuryService $treasury = null) {}

    public function receive(array $data, int $userId): StockReceiving
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage stock')) {
            throw new AuthorizationException('Unauthorized to receive stock.');
        }

        if (empty($data['items']) || !is_array($data['items'])) {
            throw ValidationException::withMessages(['items' => 'At least one receiving item is required.']);
        }

        $purchaseType = $data['purchase_type'] ?? 'credit';
        if (!in_array($purchaseType, ['credit', 'partial', 'paid'], true)) {
            throw ValidationException::withMessages(['purchase_type' => 'Invalid purchase type selected.']);
        }

        $paymentMethod = $data['payment_method'] ?? 'cash';
        if ($purchaseType !== 'credit' && !in_array($paymentMethod, TreasuryService::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'payment_method' => "Unsupported payment method '{$paymentMethod}'.",
            ]);
        }
        $requestedPaid = Decimal::money($data['paid_amount'] ?? '0');
        $paymentReference = $data['payment_reference'] ?? null;

        $receivedAt = isset($data['received_at']) ? Carbon::parse($data['received_at']) : now();
        $treasury = $this->treasury ?? app(TreasuryService::class);
        $needsCashLock = $purchaseType !== 'credit' && $paymentMethod === 'cash';

        $runner = function () use ($data, $userId, $actor, $purchaseType, $paymentMethod, $requestedPaid, $paymentReference, $receivedAt, $treasury) {
            return DB::transaction(function () use ($data, $userId, $actor, $purchaseType, $paymentMethod, $requestedPaid, $paymentReference, $receivedAt, $treasury) {
            $totalCost = Decimal::zero(2);
            $costByFarmer = [];
            $validatedItems = [];

            foreach ($data['items'] as $item) {
                $qty = Decimal::qty($item['quantity_received'] ?? '0');
                $buyingPrice = Decimal::money($item['buying_price'] ?? '0');
                $sellingPrice = Decimal::money($item['selling_price'] ?? '0');

                if (!Decimal::gt($qty, '0.000', 3) || !Decimal::gt($buyingPrice, '0.00', 2) || !Decimal::gt($sellingPrice, '0.00', 2)) {
                    throw ValidationException::withMessages(['items' => 'Quantity and prices must be greater than zero.']);
                }

                $farmerId = (int) $item['farmer_id'];
                $lineCost = Decimal::mul($qty, $buyingPrice, 2);
                $totalCost = Decimal::add($totalCost, $lineCost, 2);
                $costByFarmer[$farmerId] = Decimal::add($costByFarmer[$farmerId] ?? Decimal::zero(2), $lineCost, 2);

                $validatedItems[] = [
                    'farmer_id' => $farmerId,
                    'product_id' => (int) $item['product_id'],
                    'quantity_received' => $qty,
                    'buying_price' => $buyingPrice,
                    'selling_price' => $sellingPrice,
                    'line_cost' => $lineCost,
                ];
            }

            $payNowTotal = Decimal::zero(2);
            $perFarmerPay = [];

            if ($purchaseType === 'paid') {
                $payNowTotal = $totalCost;
                $perFarmerPay = $costByFarmer;
            } elseif ($purchaseType === 'partial') {
                if (!Decimal::gt($requestedPaid, '0.00', 2) || Decimal::gte($requestedPaid, $totalCost, 2)) {
                    throw ValidationException::withMessages([
                        'paid_amount' => 'Partial payment must be greater than zero and less than total GRN cost.',
                    ]);
                }
                if (count($costByFarmer) > 1) {
                    throw ValidationException::withMessages([
                        'purchase_type' => 'අර්ධ ගෙවීම (Partial Payment) එක් ගොවියෙකු සඳහා වූ GRN එකකට පමණක් සීමා වේ. (Partial GRN payment requires single-farmer items.)',
                    ]);
                }
                $onlyFarmerId = (int) array_key_first($costByFarmer);
                $payNowTotal = $requestedPaid;
                $perFarmerPay[$onlyFarmerId] = $requestedPaid;
            }

            if (Decimal::gt($payNowTotal, '0.00', 2) && !$actor->can('manage farmer payments')) {
                throw new AuthorizationException('Unauthorized to record farmer payments during GRN.');
            }

            $receiving = StockReceiving::create([
                'reference_no' => $data['reference_no'] ?? ('GRN-' . $receivedAt->format('ymd-His')),
                'received_at' => $receivedAt,
                'notes' => $data['notes'] ?? null,
                'purchase_type' => $purchaseType,
                'payment_method' => Decimal::gt($payNowTotal, '0.00', 2) ? $paymentMethod : null,
                'total_cost' => $totalCost,
                'paid_amount' => $payNowTotal,
                'balance_amount' => Decimal::sub($totalCost, $payNowTotal, 2),
                'created_by' => $userId,
            ]);

            $farmerIds = array_keys($costByFarmer);
            sort($farmerIds);
            $farmersById = Farmer::query()->whereIn('id', $farmerIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            foreach ($validatedItems as $item) {
                $batch = $receiving->items()->create([
                    'farmer_id' => $item['farmer_id'],
                    'product_id' => $item['product_id'],
                    'quantity_received' => $item['quantity_received'],
                    'quantity_sold' => Decimal::zero(3),
                    'quantity_damaged' => Decimal::zero(3),
                    'quantity_returned' => Decimal::zero(3),
                    'buying_price' => $item['buying_price'],
                    'selling_price' => $item['selling_price'],
                ]);

                // Credit farmer account for the goods received
                FarmerAccountEntry::create([
                    'farmer_id' => $item['farmer_id'],
                    'entry_type' => 'receiving',
                    'source_type' => StockReceivingItem::class,
                    'source_id' => $batch->id,
                    'debit' => Decimal::zero(2),
                    'credit' => $item['line_cost'],
                    'entry_date' => now()->toDateString(),
                    'description' => "GRN {$receiving->reference_no} Batch #{$batch->id}: {$item['quantity_received']} units @ Rs {$item['buying_price']}",
                    'created_by' => $userId,
                ]);
            }

            $treasury = $this->treasury ?? app(TreasuryService::class);
            foreach ($perFarmerPay as $farmerId => $payAmt) {
                $farmer = $farmersById->get($farmerId);
                $payment = FarmerPayment::create([
                    'farmer_id' => $farmerId,
                    'amount' => $payAmt,
                    'method' => $paymentMethod,
                    'is_advance' => false,
                    'reference' => $paymentReference ?: $receiving->reference_no,
                    'paid_at' => $receiving->received_at,
                    'notes' => "GRN {$receiving->reference_no} ({$purchaseType})",
                    'created_by' => $userId,
                ]);

                FarmerAccountEntry::create([
                    'farmer_id' => $farmerId,
                    'entry_type' => 'payment',
                    'source_type' => FarmerPayment::class,
                    'source_id' => $payment->id,
                    'debit' => $payAmt,
                    'credit' => Decimal::zero(2),
                    'entry_date' => now()->toDateString(),
                    'description' => "GRN {$receiving->reference_no} payment of Rs " . Decimal::format($payAmt, 2) . " via " . strtoupper($paymentMethod),
                    'created_by' => $userId,
                ]);

                $treasury->postPaymentMovement(
                    $paymentMethod,
                    'out',
                    'farmer_payment',
                    $payAmt,
                    $receiving->received_at,
                    "GRN {$receiving->reference_no} payment to " . ($farmer?->name ?? "Farmer #{$farmerId}"),
                    FarmerPayment::class,
                    $payment->id,
                    $payment->reference,
                    $userId
                );
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'stock.received',
                'subject_type' => StockReceiving::class,
                'subject_id' => $receiving->id,
                'description' => "Stock received ({$purchaseType}) ref {$receiving->reference_no}: Total Rs " . Decimal::format($totalCost, 2) . ", Paid Rs " . Decimal::format($payNowTotal, 2),
                'created_at' => now(),
            ]);

            return $receiving->load(['items.farmer', 'items.product.unit']);
        }, 3);
        };

        return $needsCashLock
            ? $treasury->withCashDateLock($receivedAt->toDateString(), $runner)
            : $runner();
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

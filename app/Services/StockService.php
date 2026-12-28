<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\FarmerPayment;
use App\Models\Product;
use App\Models\SaleItem;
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

        $intakeMode = $data['intake_mode'] ?? 'weighed';
        if (!in_array($intakeMode, ['weighed', 'unweighed'], true)) {
            throw ValidationException::withMessages(['intake_mode' => 'Invalid intake mode selected.']);
        }

        $purchaseType = $intakeMode === 'unweighed'
            ? 'consignment'
            : ($data['purchase_type'] ?? 'credit');

        if (!in_array($purchaseType, ['credit', 'partial', 'paid', 'consignment'], true)) {
            throw ValidationException::withMessages(['purchase_type' => 'Invalid purchase type selected.']);
        }

        $paymentMethod = $data['payment_method'] ?? 'cash';
        if (!in_array($purchaseType, ['credit', 'consignment'], true) && !in_array($paymentMethod, TreasuryService::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'payment_method' => "Unsupported payment method '{$paymentMethod}'.",
            ]);
        }
        $requestedPaid = Decimal::money($data['paid_amount'] ?? '0');
        $paymentReference = $data['payment_reference'] ?? null;

        $receivedAt = isset($data['received_at']) ? Carbon::parse($data['received_at']) : now();
        $treasury = $this->treasury ?? app(TreasuryService::class);
        $needsCashLock = !in_array($purchaseType, ['credit', 'consignment'], true) && $paymentMethod === 'cash';

        $runner = function () use ($data, $userId, $actor, $intakeMode, $purchaseType, $paymentMethod, $requestedPaid, $paymentReference, $receivedAt, $treasury) {
            return DB::transaction(function () use ($data, $userId, $actor, $intakeMode, $purchaseType, $paymentMethod, $requestedPaid, $paymentReference, $receivedAt, $treasury) {
            $totalCost = Decimal::zero(2);
            $costByFarmer = [];
            $validatedItems = [];
            $hasUnweighed = false;

            foreach ($data['items'] as $item) {
                $itemMode = $item['intake_mode'] ?? $intakeMode;
                if (!in_array($itemMode, ['weighed', 'unweighed'], true)) {
                    throw ValidationException::withMessages(['items' => 'Invalid item intake mode.']);
                }

                $farmerId = (int) ($item['farmer_id'] ?? 0);
                $productId = (int) ($item['product_id'] ?? 0);
                if ($farmerId <= 0 || $productId <= 0) {
                    throw ValidationException::withMessages(['items' => 'Vendor/farmer and product are required for every line.']);
                }

                if ($itemMode === 'unweighed') {
                    $hasUnweighed = true;
                    $sellingPrice = Decimal::money($item['selling_price'] ?? '0');
                    if (Decimal::lt($sellingPrice, '0.00', 2)) {
                        throw ValidationException::withMessages(['items' => 'Selling price cannot be negative.']);
                    }

                    $validatedItems[] = [
                        'farmer_id' => $farmerId,
                        'product_id' => $productId,
                        'intake_mode' => 'unweighed',
                        'quantity_received' => Decimal::zero(3),
                        'buying_price' => Decimal::zero(2),
                        'selling_price' => $sellingPrice,
                        'settlement_status' => 'open',
                        'line_cost' => Decimal::zero(2),
                    ];
                    $costByFarmer[$farmerId] = $costByFarmer[$farmerId] ?? Decimal::zero(2);
                    continue;
                }

                $qty = Decimal::qty($item['quantity_received'] ?? '0');
                $buyingPrice = Decimal::money($item['buying_price'] ?? '0');
                $sellingPrice = Decimal::money($item['selling_price'] ?? '0');

                if (!Decimal::gt($qty, '0.000', 3) || !Decimal::gt($buyingPrice, '0.00', 2) || !Decimal::gt($sellingPrice, '0.00', 2)) {
                    throw ValidationException::withMessages(['items' => 'Quantity and prices must be greater than zero.']);
                }

                $lineCost = Decimal::mul($qty, $buyingPrice, 2);
                $totalCost = Decimal::add($totalCost, $lineCost, 2);
                $costByFarmer[$farmerId] = Decimal::add($costByFarmer[$farmerId] ?? Decimal::zero(2), $lineCost, 2);

                $validatedItems[] = [
                    'farmer_id' => $farmerId,
                    'product_id' => $productId,
                    'intake_mode' => 'weighed',
                    'quantity_received' => $qty,
                    'buying_price' => $buyingPrice,
                    'selling_price' => $sellingPrice,
                    'settlement_status' => 'settled',
                    'line_cost' => $lineCost,
                ];
            }

            if ($hasUnweighed && $purchaseType !== 'consignment') {
                throw ValidationException::withMessages([
                    'purchase_type' => 'Unweighed consignment batches are settled after sale and cannot be paid upfront.',
                ]);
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
                    'intake_mode' => $item['intake_mode'],
                    'quantity_received' => $item['quantity_received'],
                    'quantity_sold' => Decimal::zero(3),
                    'quantity_damaged' => Decimal::zero(3),
                    'quantity_returned' => Decimal::zero(3),
                    'buying_price' => $item['buying_price'],
                    'selling_price' => $item['selling_price'],
                    'settlement_status' => $item['settlement_status'],
                ]);

                // Credit farmer account immediately only for weighed batches with known cost
                if ($item['intake_mode'] === 'weighed' && Decimal::gt($item['line_cost'], '0.00', 2)) {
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

    public function settleUnweighedBatch(int $batchId, array $data, int $userId): StockReceivingItem
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage stock')) {
            throw new AuthorizationException('Unauthorized to settle unweighed stock batches.');
        }

        $mode = $data['settlement_mode'] ?? 'commission';
        if (!in_array($mode, ['rate', 'commission'], true)) {
            throw ValidationException::withMessages(['settlement_mode' => 'Invalid settlement calculation mode.']);
        }

        $payNow = (bool) ($data['pay_now'] ?? false);
        $payMethod = $data['payment_method'] ?? 'cash';
        $payAmount = $payNow ? Decimal::money($data['pay_amount'] ?? '0') : Decimal::zero(2);
        $payRef = $data['payment_reference'] ?? null;
        $settledAt = isset($data['settled_at']) ? Carbon::parse($data['settled_at']) : now();

        if ($payNow && Decimal::gt($payAmount, '0.00', 2)) {
            if (!$actor->can('manage farmer payments')) {
                throw new AuthorizationException('Unauthorized to record farmer payments during settlement.');
            }
            if (!in_array($payMethod, TreasuryService::SUPPORTED_CHANNELS, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => "Unsupported payment method '{$payMethod}'.",
                ]);
            }
        }

        $treasury = $this->treasury ?? app(TreasuryService::class);
        $needsCashLock = $payNow && $payMethod === 'cash' && Decimal::gt($payAmount, '0.00', 2);

        $runner = function () use ($batchId, $data, $userId, $mode, $payNow, $payMethod, $payAmount, $payRef, $settledAt) {
            return DB::transaction(function () use ($batchId, $data, $userId, $mode, $payNow, $payMethod, $payAmount, $payRef, $settledAt) {
                $batch = StockReceivingItem::query()
                    ->lockForUpdate()
                    ->with(['product', 'farmer', 'receiving'])
                    ->findOrFail($batchId);

                if ($batch->intake_mode !== 'unweighed') {
                    throw ValidationException::withMessages(['batch' => "Batch #{$batch->id} is not an unweighed consignment batch."]);
                }
                if ($batch->settlement_status !== 'open') {
                    throw ValidationException::withMessages(['batch' => "Batch #{$batch->id} is already settled."]);
                }

                $farmer = Farmer::query()->lockForUpdate()->findOrFail($batch->farmer_id);
                $receiving = StockReceiving::query()->lockForUpdate()->findOrFail($batch->stock_receiving_id);

                $saleItems = SaleItem::query()
                    ->where('stock_receiving_item_id', $batch->id)
                    ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                $soldQty = Decimal::sum($saleItems->pluck('quantity'), 3);
                $grossSales = Decimal::sum($saleItems->pluck('line_total'), 2);

                if (!Decimal::gt($soldQty, '0.000', 3)) {
                    $payableAmount = Decimal::zero(2);
                    $unitBuyingPrice = Decimal::zero(2);
                    $commissionRate = $mode === 'commission' ? Decimal::money($data['commission_rate'] ?? '0') : Decimal::zero(2);
                } elseif ($mode === 'rate') {
                    $unitBuyingPrice = Decimal::money($data['buying_price'] ?? '0');
                    if (!Decimal::gt($unitBuyingPrice, '0.00', 2)) {
                        throw ValidationException::withMessages([
                            'buying_price' => 'Buying rate per unit must be greater than zero when sales exist.',
                        ]);
                    }
                    $payableAmount = Decimal::mul($soldQty, $unitBuyingPrice, 2);
                    $commissionRate = Decimal::zero(2);
                } else {
                    $commissionRate = Decimal::money($data['commission_rate'] ?? '0');
                    if (Decimal::lt($commissionRate, '0.00', 2) || Decimal::gte($commissionRate, '100.00', 2)) {
                        throw ValidationException::withMessages([
                            'commission_rate' => 'Commission percentage must be between 0 and 99.99%.',
                        ]);
                    }
                    $commissionFee = Decimal::div(Decimal::mul($grossSales, $commissionRate, 4), '100', 2);
                    $payableAmount = Decimal::max('0.00', Decimal::sub($grossSales, $commissionFee, 2), 2);
                    $unitBuyingPrice = Decimal::div($payableAmount, $soldQty, 2);
                }

                if ($payNow && Decimal::gt($payAmount, $payableAmount, 2)) {
                    throw ValidationException::withMessages([
                        'pay_amount' => "Immediate payout (Rs " . Decimal::format($payAmount, 2) . ") cannot exceed calculated payable (Rs " . Decimal::format($payableAmount, 2) . ").",
                    ]);
                }

                // Backfill exact settled COGS across completed sale items on this batch
                $itemCount = $saleItems->count();
                if ($itemCount > 0) {
                    $allocatedCost = Decimal::zero(2);
                    foreach ($saleItems->values() as $idx => $si) {
                        $isLast = ($idx === $itemCount - 1);
                        if ($isLast) {
                            $lineCost = Decimal::max('0.00', Decimal::sub($payableAmount, $allocatedCost, 2), 2);
                        } elseif ($mode === 'rate') {
                            $lineCost = Decimal::mul($si->quantity, $unitBuyingPrice, 2);
                        } else {
                            $lineCost = Decimal::gt($grossSales, '0.00', 2)
                                ? Decimal::div(Decimal::mul($si->line_total, $payableAmount, 4), $grossSales, 2)
                                : Decimal::zero(2);
                        }
                        $allocatedCost = Decimal::add($allocatedCost, $lineCost, 2);
                        $si->unit_cost = Decimal::gt($si->quantity, '0.000', 3)
                            ? Decimal::div($lineCost, $si->quantity, 2)
                            : $unitBuyingPrice;
                        $si->line_cost = $lineCost;
                        $si->save();
                    }
                }

                $batch->update([
                    'quantity_received' => $soldQty,
                    'quantity_sold' => $soldQty,
                    'buying_price' => $unitBuyingPrice,
                    'settlement_status' => 'settled',
                    'settlement_mode' => $mode,
                    'commission_rate' => $commissionRate,
                    'settled_gross_sales' => $grossSales,
                    'settled_payable_amount' => $payableAmount,
                    'settled_at' => $settledAt,
                    'settled_by' => $userId,
                    'settlement_notes' => $data['notes'] ?? null,
                ]);

                $receiving->total_cost = Decimal::add($receiving->total_cost ?? '0.00', $payableAmount, 2);
                $receiving->balance_amount = Decimal::max('0.00', Decimal::sub($receiving->total_cost, $receiving->paid_amount ?? '0.00', 2), 2);
                $receiving->save();

                if (Decimal::gt($payableAmount, '0.00', 2)) {
                    $calcDetail = $mode === 'rate'
                        ? "{$soldQty} units @ Rs " . Decimal::format($unitBuyingPrice, 2)
                        : "Gross Rs " . Decimal::format($grossSales, 2) . " less {$commissionRate}% commission";

                    FarmerAccountEntry::create([
                        'farmer_id' => $farmer->id,
                        'entry_type' => 'receiving',
                        'source_type' => StockReceivingItem::class,
                        'source_id' => $batch->id,
                        'debit' => Decimal::zero(2),
                        'credit' => $payableAmount,
                        'entry_date' => $settledAt->toDateString(),
                        'description' => "Consignment Batch #{$batch->id} ({$batch->product->name}) settled: {$calcDetail}",
                        'created_by' => $userId,
                    ]);
                }

                if ($payNow && Decimal::gt($payAmount, '0.00', 2)) {
                    app(FarmerPaymentService::class)->recordPayment([
                        'farmer_id' => $farmer->id,
                        'amount' => $payAmount,
                        'method' => $payMethod,
                        'is_advance' => false,
                        'reference' => $payRef ?: "SETTLE-B{$batch->id}",
                        'paid_at' => $settledAt,
                        'notes' => "Settlement payout for Consignment Batch #{$batch->id} ({$batch->product->name})",
                    ], $userId);

                    $receiving->paid_amount = Decimal::add($receiving->paid_amount ?? '0.00', $payAmount, 2);
                    $receiving->balance_amount = Decimal::max('0.00', Decimal::sub($receiving->total_cost, $receiving->paid_amount, 2), 2);
                    $receiving->payment_method = $payMethod;
                    $receiving->save();
                }

                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'stock.consignment_settled',
                    'subject_type' => StockReceivingItem::class,
                    'subject_id' => $batch->id,
                    'description' => "Consignment Batch #{$batch->id} ({$farmer->name} - {$batch->product->name}) settled ({$mode}): Sold {$soldQty}, Gross Rs " . Decimal::format($grossSales, 2) . ", Payable Rs " . Decimal::format($payableAmount, 2) . ($payNow ? ", Paid Rs " . Decimal::format($payAmount, 2) : ''),
                    'created_at' => now(),
                ]);

                return $batch->fresh(['farmer', 'product.unit', 'receiving', 'settledBy', 'saleItems.sale']);
            }, 3);
        };

        return $needsCashLock
            ? $treasury->withCashDateLock($settledAt->toDateString(), $runner)
            : $runner();
    }

    /**
     * Settles all open direct unweighed POS sales for a supplier + product pair using commission % or buying rate.
     * Reuses the exact consignment settlement calculation, COGS backfill, farmer ledger credit, optional payout, and audit log.
     */
    public function settleUnweighedSupplierSales(int $farmerId, int $productId, array $data, int $userId): array
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage stock')) {
            throw new AuthorizationException('Unauthorized to settle unweighed supplier sales.');
        }

        $mode = $data['settlement_mode'] ?? 'commission';
        if (!in_array($mode, ['rate', 'commission'], true)) {
            throw ValidationException::withMessages(['settlement_mode' => 'Invalid settlement calculation mode.']);
        }

        $payNow = !empty($data['pay_now']);
        $payMethod = $data['payment_method'] ?? 'cash';
        $payAmount = Decimal::money($data['pay_amount'] ?? '0');
        $payRef = $data['payment_reference'] ?? null;

        if ($payNow) {
            if (!$actor->can('manage farmer payments')) {
                throw new AuthorizationException('Unauthorized to record vendor settlement payouts.');
            }
            if (!in_array($payMethod, TreasuryService::SUPPORTED_CHANNELS, true)) {
                throw ValidationException::withMessages([
                    'payment_method' => "Unsupported payment method '{$payMethod}'.",
                ]);
            }
            if (!Decimal::gt($payAmount, '0.00', 2)) {
                throw ValidationException::withMessages([
                    'pay_amount' => 'Settlement payout amount must be greater than zero.',
                ]);
            }
        }

        $settledAt = isset($data['settled_at']) ? Carbon::parse($data['settled_at']) : now();
        $treasury = $this->treasury ?? app(TreasuryService::class);
        $needsCashLock = $payNow && $payMethod === 'cash';

        $runner = function () use ($farmerId, $productId, $data, $userId, $actor, $mode, $payNow, $payMethod, $payAmount, $payRef, $settledAt) {
            return DB::transaction(function () use ($farmerId, $productId, $data, $userId, $actor, $mode, $payNow, $payMethod, $payAmount, $payRef, $settledAt) {
                $farmer = Farmer::query()->lockForUpdate()->findOrFail($farmerId);
                $product = Product::with('unit')->findOrFail($productId);

                $saleItems = SaleItem::query()
                    ->with(['sale'])
                    ->where('farmer_id', $farmer->id)
                    ->where('product_id', $product->id)
                    ->where('sale_type', 'unweighed')
                    ->whereNull('stock_receiving_item_id')
                    ->where('settlement_status', 'open')
                    ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                if ($saleItems->isEmpty()) {
                    throw ValidationException::withMessages([
                        'settlement' => "No open unweighed sales found for {$farmer->name} - {$product->name}.",
                    ]);
                }

                $soldQty = Decimal::sum($saleItems->pluck('quantity'), 3);
                $grossSales = Decimal::sum($saleItems->pluck('line_total'), 2);

                if ($mode === 'rate') {
                    $unitBuyingPrice = Decimal::money($data['buying_price'] ?? '0');
                    if (!Decimal::gt($unitBuyingPrice, '0.00', 2)) {
                        throw ValidationException::withMessages([
                            'buying_price' => 'Buying rate per unit must be greater than zero.',
                        ]);
                    }
                    $payableAmount = Decimal::mul($soldQty, $unitBuyingPrice, 2);
                    $commissionFee = Decimal::max('0.00', Decimal::sub($grossSales, $payableAmount, 2), 2);
                    $commissionRate = Decimal::gt($grossSales, '0.00', 2)
                        ? Decimal::div(Decimal::mul($commissionFee, '100', 4), $grossSales, 2)
                        : Decimal::zero(2);
                } else {
                    $commissionRate = Decimal::money($data['commission_rate'] ?? '0');
                    if (Decimal::lt($commissionRate, '0.00', 2) || Decimal::gte($commissionRate, '100.00', 2)) {
                        throw ValidationException::withMessages([
                            'commission_rate' => 'Commission percentage must be between 0 and 99.99%.',
                        ]);
                    }
                    $commissionFee = Decimal::div(Decimal::mul($grossSales, $commissionRate, 4), '100', 2);
                    $payableAmount = Decimal::max('0.00', Decimal::sub($grossSales, $commissionFee, 2), 2);
                    $unitBuyingPrice = Decimal::gt($soldQty, '0.000', 3)
                        ? Decimal::div($payableAmount, $soldQty, 2)
                        : Decimal::zero(2);
                }

                if ($payNow && Decimal::gt($payAmount, $payableAmount, 2)) {
                    throw ValidationException::withMessages([
                        'pay_amount' => "Immediate payout (Rs " . Decimal::format($payAmount, 2) . ") cannot exceed calculated payable (Rs " . Decimal::format($payableAmount, 2) . ").",
                    ]);
                }

                $itemCount = $saleItems->count();
                $allocatedCost = Decimal::zero(2);
                $allocatedComm = Decimal::zero(2);

                foreach ($saleItems->values() as $idx => $si) {
                    $isLast = ($idx === $itemCount - 1);
                    if ($isLast) {
                        $lineCost = Decimal::max('0.00', Decimal::sub($payableAmount, $allocatedCost, 2), 2);
                        $lineComm = Decimal::max('0.00', Decimal::sub($commissionFee, $allocatedComm, 2), 2);
                    } elseif ($mode === 'rate') {
                        $lineCost = Decimal::mul($si->quantity, $unitBuyingPrice, 2);
                        $lineComm = Decimal::max('0.00', Decimal::sub($si->line_total, $lineCost, 2), 2);
                    } else {
                        $lineCost = Decimal::gt($grossSales, '0.00', 2)
                            ? Decimal::div(Decimal::mul($si->line_total, $payableAmount, 4), $grossSales, 2)
                            : Decimal::zero(2);
                        $lineComm = Decimal::gt($grossSales, '0.00', 2)
                            ? Decimal::div(Decimal::mul($si->line_total, $commissionFee, 4), $grossSales, 2)
                            : Decimal::zero(2);
                    }

                    $allocatedCost = Decimal::add($allocatedCost, $lineCost, 2);
                    $allocatedComm = Decimal::add($allocatedComm, $lineComm, 2);

                    $si->update([
                        'unit_cost' => Decimal::gt($si->quantity, '0.000', 3)
                            ? Decimal::div($lineCost, $si->quantity, 2)
                            : $unitBuyingPrice,
                        'line_cost' => $lineCost,
                        'settlement_status' => 'settled',
                        'settlement_mode' => $mode,
                        'commission_rate' => $commissionRate,
                        'commission_amount' => $lineComm,
                        'payable_amount' => $lineCost,
                        'settled_at' => $settledAt,
                        'settled_by' => $userId,
                        'settlement_notes' => $data['notes'] ?? null,
                    ]);
                }

                if (Decimal::gt($payableAmount, '0.00', 2)) {
                    $calcDetail = $mode === 'rate'
                        ? "{$soldQty} units @ Rs " . Decimal::format($unitBuyingPrice, 2)
                        : "Gross Rs " . Decimal::format($grossSales, 2) . " less {$commissionRate}% commission (Rs " . Decimal::format($commissionFee, 2) . ")";

                    FarmerAccountEntry::create([
                        'farmer_id' => $farmer->id,
                        'entry_type' => 'receiving',
                        'source_type' => SaleItem::class,
                        'source_id' => $saleItems->first()->id,
                        'debit' => Decimal::zero(2),
                        'credit' => $payableAmount,
                        'entry_date' => $settledAt->toDateString(),
                        'description' => "Unweighed Sales ({$product->name}) settled: {$calcDetail}",
                        'created_by' => $userId,
                    ]);
                }

                if ($payNow && Decimal::gt($payAmount, '0.00', 2)) {
                    app(FarmerPaymentService::class)->recordPayment([
                        'farmer_id' => $farmer->id,
                        'amount' => $payAmount,
                        'method' => $payMethod,
                        'is_advance' => false,
                        'reference' => $payRef ?: "UNWEIGHED-F{$farmer->id}-P{$product->id}",
                        'paid_at' => $settledAt,
                        'notes' => "Settlement payout for Unweighed Sales ({$product->name})",
                    ], $userId);
                }

                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'stock.consignment_settled',
                    'subject_type' => Farmer::class,
                    'subject_id' => $farmer->id,
                    'description' => "Unweighed sales settled ({$farmer->name} - {$product->name}, {$mode}): Sold {$soldQty}, Gross Rs " . Decimal::format($grossSales, 2) . ", Commission Rs " . Decimal::format($commissionFee, 2) . ", Payable Rs " . Decimal::format($payableAmount, 2) . ($payNow ? ", Paid Rs " . Decimal::format($payAmount, 2) : ''),
                    'created_at' => now(),
                ]);

                return [
                    'farmer' => $farmer,
                    'product' => $product,
                    'sold_qty' => $soldQty,
                    'gross_sales' => $grossSales,
                    'commission_rate' => $commissionRate,
                    'commission_amount' => $commissionFee,
                    'payable_amount' => $payableAmount,
                    'unit_buying_price' => $unitBuyingPrice,
                    'settlement_mode' => $mode,
                    'settled_at' => $settledAt,
                    'settled_by' => $actor,
                    'notes' => $data['notes'] ?? null,
                    'items' => $saleItems->fresh(['sale']),
                ];
            }, 3);
        };

        return $needsCashLock
            ? $treasury->withCashDateLock($settledAt->toDateString(), $runner)
            : $runner();
    }

    public function remaining(StockReceivingItem $batch): string
    {
        if ($batch->isUnweighed()) {
            return '0.000';
        }

        $deductions = Decimal::sum([
            $batch->quantity_sold,
            $batch->quantity_damaged,
            $batch->quantity_returned,
        ], 3);

        return Decimal::max('0.000', Decimal::sub($batch->quantity_received, $deductions, 3), 3);
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerAccountEntry;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\StockReceivingItem;
use App\Models\User;
use App\Support\Decimal;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalesService
{
    public function __construct(protected TreasuryService $treasury) {}

    /**
     * Expected line shape: batch_id, quantity, unit_price.
     * The cashier explicitly chooses each batch. Never auto-allocate stock.
     */
    public function checkout(array $data, int $userId): Sale
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage pos')) {
            throw new AuthorizationException('Unauthorized to process POS sales.');
        }

        if (empty($data['items']) || !is_array($data['items'])) {
            throw ValidationException::withMessages(['items' => 'At least one sale item is required.']);
        }

        $requestedMethod = $data['payment_method'] ?? 'cash';
        if ($requestedMethod !== 'credit' && !in_array($requestedMethod, TreasuryService::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'payment_method' => "Unsupported payment method '{$requestedMethod}'.",
            ]);
        }

        if ($requestedMethod === 'credit' && isset($data['down_payment_method']) && !in_array($data['down_payment_method'], TreasuryService::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'down_payment_method' => "Unsupported down-payment method '{$data['down_payment_method']}'.",
            ]);
        }

        $canOverridePrice = $actor->can('override pos price');
        $soldAt = now();
        $effectiveChannel = $requestedMethod === 'credit'
            ? ($data['down_payment_method'] ?? 'cash')
            : $requestedMethod;
        $needsCashLock = $effectiveChannel === 'cash' && Decimal::gt(Decimal::money($data['paid_amount'] ?? '0'), '0.00', 2);

        $runner = function () use ($data, $userId, $canOverridePrice, $soldAt) {
            return DB::transaction(function () use ($data, $userId, $canOverridePrice, $soldAt) {
            // Aggregate quantities per batch first to prevent duplicate-line overselling
            $requestedByBatch = [];
            foreach ($data['items'] as $line) {
                $batchId = (int) ($line['batch_id'] ?? 0);
                if ($batchId <= 0) {
                    throw ValidationException::withMessages(['items' => 'Invalid stock batch selected.']);
                }

                $qty = Decimal::qty($line['quantity'] ?? '0');
                if (!Decimal::gt($qty, '0.000', 3)) {
                    throw ValidationException::withMessages(['items' => 'Item quantity must be greater than zero.']);
                }

                $requestedByBatch[$batchId] = Decimal::add($requestedByBatch[$batchId] ?? '0.000', $qty, 3);
            }

            // Lock all distinct batches in deterministic ascending ID order to avoid deadlocks
            $batchIds = array_keys($requestedByBatch);
            sort($batchIds);

            $batches = StockReceivingItem::query()
                ->with(['product', 'farmer'])
                ->whereIn('id', $batchIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($requestedByBatch as $batchId => $totalQty) {
                $batch = $batches->get($batchId);
                if (!$batch) {
                    throw ValidationException::withMessages(['items' => "Selected batch #{$batchId} was not found."]);
                }

                if ($batch->isUnweighed()) {
                    if ($batch->settlement_status !== 'open') {
                        throw ValidationException::withMessages([
                            'items' => "Unweighed batch #{$batch->id} ({$batch->product->name} - {$batch->farmer->name}) is already settled and closed.",
                        ]);
                    }
                    continue;
                }

                $remaining = $batch->remaining_quantity;
                if (Decimal::gt($totalQty, $remaining, 3)) {
                    throw ValidationException::withMessages([
                        'items' => "Selected batch #{$batch->id} ({$batch->product->name} - {$batch->farmer->name}) does not have enough stock. Requested total: {$totalQty}, Available: {$remaining}.",
                    ]);
                }
            }

            $prepared = [];
            $subtotal = Decimal::zero(2);

            foreach ($data['items'] as $line) {
                $batch = $batches->get((int) $line['batch_id']);
                $qty = Decimal::qty($line['quantity']);
                $batchPrice = Decimal::money($batch->selling_price);
                $price = isset($line['unit_price']) && $line['unit_price'] !== ''
                    ? Decimal::money($line['unit_price'])
                    : $batchPrice;

                if (!Decimal::gt($price, '0.00', 2)) {
                    throw ValidationException::withMessages(['items' => 'Selling price must be greater than zero.']);
                }

                // Server-side price enforcement against the selected batch selling price (unweighed consignment batches are editable at POS)
                if (!$batch->isUnweighed() && !Decimal::eq($price, $batchPrice, 2) && !$canOverridePrice) {
                    throw ValidationException::withMessages([
                        'items' => "Selling price for batch #{$batch->id} must match batch price (Rs {$batchPrice}). Price override requires manager authorization.",
                    ]);
                }

                $lineTotal = Decimal::mul($qty, $price, 2);
                $subtotal = Decimal::add($subtotal, $lineTotal, 2);
                $prepared[] = [$batch, $qty, $price, $lineTotal];
            }

            $discount = Decimal::money($data['discount'] ?? '0');
            if (Decimal::lt($discount, '0.00', 2) || Decimal::gt($discount, $subtotal, 2)) {
                throw ValidationException::withMessages(['payment' => 'Discount cannot be negative or exceed subtotal.']);
            }

            $total = Decimal::max('0.00', Decimal::sub($subtotal, $discount, 2), 2);
            $paid = Decimal::money($data['paid_amount'] ?? '0');

            if (Decimal::lt($paid, '0.00', 2) || Decimal::gt($paid, $total, 2)) {
                throw ValidationException::withMessages(['payment' => 'Paid amount cannot be negative or exceed total.']);
            }

            $balance = Decimal::sub($total, $paid, 2);

            $customerId = !empty($data['customer_id']) ? (int) $data['customer_id'] : null;
            if ((Decimal::gt($balance, '0.00', 2) || ($data['payment_method'] ?? '') === 'credit') && !$customerId) {
                throw ValidationException::withMessages([
                    'customer_id' => 'ණයට විකිණීම සඳහා ගැනුම්කරුවෙකු තෝරා ගත යුතුය. (Customer is required for credit sales.)',
                ]);
            }

            $customer = null;
            if ($customerId) {
                $customer = Customer::query()->lockForUpdate()->findOrFail($customerId);
                if (Decimal::gt($balance, '0.00', 2) && Decimal::gt($customer->credit_limit, '0.00', 2)) {
                    $entries = CustomerAccountEntry::query()
                        ->where('customer_id', $customer->id)
                        ->lockForUpdate()
                        ->get(['debit', 'credit']);

                    $currentBal = Decimal::sub(
                        Decimal::sum($entries->pluck('debit'), 2),
                        Decimal::sum($entries->pluck('credit'), 2),
                        2
                    );
                    $projectedBal = Decimal::add($currentBal, $balance, 2);

                    if (Decimal::gt($projectedBal, $customer->credit_limit, 2)) {
                        throw ValidationException::withMessages([
                            'customer_id' => "Credit sale exceeds {$customer->name}'s credit limit (Rs " . Decimal::format($customer->credit_limit) . ").",
                        ]);
                    }
                }
            }

            do {
                $invoiceNo = 'INV-' . $soldAt->format('ymd-His') . '-' . random_int(10000, 99999);
            } while (Sale::query()->where('invoice_no', $invoiceNo)->exists());

            $sale = Sale::create([
                'invoice_no' => $invoiceNo,
                'customer_id' => $customer?->id,
                'sold_at' => $soldAt,
                'status' => 'completed',
                'subtotal' => $subtotal,
                'discount' => $discount,
                'total' => $total,
                'paid_amount' => $paid,
                'balance_amount' => $balance,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            foreach ($prepared as [$batch, $qty, $price, $lineTotal]) {
                $cost = Decimal::money($batch->buying_price);
                $sale->items()->create([
                    'stock_receiving_item_id' => $batch->id,
                    'product_id' => $batch->product_id,
                    'quantity' => $qty,
                    'unit_price' => $price,
                    'unit_cost' => $cost,
                    'line_total' => $lineTotal,
                    'line_cost' => Decimal::mul($qty, $cost, 2),
                ]);

                $batch->quantity_sold = Decimal::add($batch->quantity_sold, $qty, 3);
                $batch->save();
            }

            if (Decimal::gt($paid, '0.00', 2)) {
                $rawMethod = $data['payment_method'] ?? 'cash';
                $method = $rawMethod === 'credit'
                    ? ($data['down_payment_method'] ?? 'cash')
                    : $rawMethod;

                $payment = $sale->payments()->create([
                    'method' => $method,
                    'entry_type' => 'payment',
                    'amount' => $paid,
                    'reference' => $data['reference'] ?? null,
                    'paid_at' => now(),
                    'received_by' => $userId,
                ]);

                $this->treasury->postPaymentMovement(
                    $method,
                    'in',
                    'sale',
                    $paid,
                    $sale->sold_at,
                    "Sale {$sale->invoice_no}",
                    SalePayment::class,
                    $payment->id,
                    $payment->reference,
                    $userId
                );
            }

            if ($customer) {
                CustomerAccountEntry::create([
                    'customer_id' => $customer->id,
                    'entry_type' => 'sale',
                    'source_type' => Sale::class,
                    'source_id' => $sale->id,
                    'debit' => $total,
                    'credit' => $paid,
                    'entry_date' => now()->toDateString(),
                    'description' => "Sale {$sale->invoice_no} (Total: Rs " . Decimal::format($total, 2) . ", Paid: Rs " . Decimal::format($paid, 2) . ")",
                    'created_by' => $userId,
                ]);
            }

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'sale.created',
                'subject_type' => Sale::class,
                'subject_id' => $sale->id,
                'description' => "Invoice {$sale->invoice_no} created with total Rs " . Decimal::format($total, 2),
                'created_at' => now(),
            ]);

            return $sale->load(['items.batch.farmer', 'items.batch.product.unit', 'items.product', 'payments', 'creator', 'customer']);
        }, 3);
        };

        return $needsCashLock
            ? $this->treasury->withCashDateLock($soldAt->toDateString(), $runner)
            : $runner();
    }

    /**
     * Voids a completed sale, restores batch stock, reverses payments/cash, and writes an audit log.
     */
    public function void(int $saleId, int $userId, string $reason): Sale
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('void sales')) {
            throw new AuthorizationException('Unauthorized to void sales.');
        }

        if (trim($reason) === '') {
            throw ValidationException::withMessages(['reason' => 'A void reason is required.']);
        }

        $now = now();

        return $this->treasury->withCashDateLock($now->toDateString(), function () use ($saleId, $userId, $reason, $now) {
            return DB::transaction(function () use ($saleId, $userId, $reason, $now) {
            $sale = Sale::query()->lockForUpdate()->with(['items', 'payments'])->findOrFail($saleId);

            if ($sale->status === 'voided') {
                throw ValidationException::withMessages(['sale' => 'This sale is already voided.']);
            }

            // Lock all impacted batches in ascending order before restoring stock
            $batchIds = $sale->items->pluck('stock_receiving_item_id')->unique()->sort()->values()->all();
            $batches = StockReceivingItem::query()
                ->with(['product', 'farmer'])
                ->whereIn('id', $batchIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($batches as $batch) {
                if ($batch->intake_mode === 'unweighed' && $batch->settlement_status === 'settled') {
                    throw ValidationException::withMessages([
                        'sale' => "Cannot void {$sale->invoice_no} because unweighed vendor batch #{$batch->id} ({$batch->product->name} - {$batch->farmer->name}) has already been settled.",
                    ]);
                }
            }

            foreach ($sale->items as $item) {
                $batch = $batches->get($item->stock_receiving_item_id);
                if ($batch) {
                    $restored = Decimal::sub($batch->quantity_sold, $item->quantity, 3);
                    $batch->quantity_sold = Decimal::max('0.000', $restored, 3);
                    $batch->save();
                }
            }

            $reversedTotal = Decimal::zero(2);

            // Reverse all non-reversed payments associated with this sale
            $activePayments = SalePayment::query()
                ->where('sale_id', $sale->id)
                ->where('entry_type', 'payment')
                ->whereNull('voided_at')
                ->lockForUpdate()
                ->get();

            foreach ($activePayments as $payment) {
                $payment->voided_at = $now;
                $payment->save();

                $reversalAmount = Decimal::mul($payment->amount, '-1', 2);
                $reversedTotal = Decimal::add($reversedTotal, $payment->amount, 2);

                $reversal = SalePayment::create([
                    'sale_id' => $sale->id,
                    'method' => $payment->method,
                    'entry_type' => 'reversal',
                    'reversed_payment_id' => $payment->id,
                    'amount' => $reversalAmount,
                    'reference' => $payment->reference,
                    'paid_at' => $now,
                    'voided_at' => $now,
                    'notes' => "Void reversal for {$sale->invoice_no}: {$reason}",
                    'received_by' => $userId,
                ]);

                $this->treasury->postPaymentMovement(
                    $payment->method,
                    'out',
                    'sale_void',
                    $payment->amount,
                    $now,
                    "Void reversal for {$sale->invoice_no}: {$reason}",
                    SalePayment::class,
                    $reversal->id,
                    $payment->reference,
                    $userId
                );
            }

            $reversedAllocatedTotal = Decimal::zero(2);

            if ($sale->customer_id) {
                Customer::query()->lockForUpdate()->find($sale->customer_id);

                // Reverse the invoice charge minus any checkout SalePayment already reversed above
                CustomerAccountEntry::create([
                    'customer_id' => $sale->customer_id,
                    'entry_type' => 'void_reversal',
                    'source_type' => Sale::class,
                    'source_id' => $sale->id,
                    'debit' => $reversedTotal,
                    'credit' => $sale->total,
                    'entry_date' => $now->toDateString(),
                    'description' => "Void reversal for {$sale->invoice_no}: {$reason}",
                    'created_by' => $userId,
                ]);

                // Reconcile any subsequent CustomerPayment allocations tied to this voided credit invoice
                $activeAllocations = CustomerPaymentAllocation::query()
                    ->where('sale_id', $sale->id)
                    ->whereNull('reversed_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($activeAllocations as $alloc) {
                    $origPayment = CustomerPayment::query()->lockForUpdate()->findOrFail($alloc->customer_payment_id);
                    $allocAmount = Decimal::money($alloc->amount);
                    $reversedAllocatedTotal = Decimal::add($reversedAllocatedTotal, $allocAmount, 2);

                    $revCustPayment = CustomerPayment::create([
                        'customer_id' => $sale->customer_id,
                        'sale_id' => $sale->id,
                        'entry_type' => 'reversal',
                        'reversed_payment_id' => $origPayment->id,
                        'amount' => Decimal::mul($allocAmount, '-1', 2),
                        'method' => $origPayment->method,
                        'reference' => $origPayment->reference,
                        'paid_at' => $now,
                        'voided_at' => $now,
                        'notes' => "Void reversal for allocated payment #{$origPayment->id} on {$sale->invoice_no}: {$reason}",
                        'created_by' => $userId,
                    ]);

                    $alloc->reversed_at = $now;
                    $alloc->reversal_payment_id = $revCustPayment->id;
                    $alloc->reversed_by = $userId;
                    $alloc->save();

                    $remainingActiveAllocs = CustomerPaymentAllocation::query()
                        ->where('customer_payment_id', $origPayment->id)
                        ->whereNull('reversed_at')
                        ->lockForUpdate()
                        ->count();

                    if ($remainingActiveAllocs === 0) {
                        $origPayment->voided_at = $now;
                        $origPayment->save();
                    }

                    CustomerAccountEntry::create([
                        'customer_id' => $sale->customer_id,
                        'entry_type' => 'payment_reversal',
                        'source_type' => CustomerPayment::class,
                        'source_id' => $revCustPayment->id,
                        'debit' => $allocAmount,
                        'credit' => Decimal::zero(2),
                        'entry_date' => $now->toDateString(),
                        'description' => "Reversed allocated customer payment #{$origPayment->id} on voided {$sale->invoice_no}: Rs " . Decimal::format($allocAmount, 2),
                        'created_by' => $userId,
                    ]);

                    $this->treasury->postPaymentMovement(
                        $origPayment->method,
                        'out',
                        'sale_void',
                        $allocAmount,
                        $now,
                        "Refund of allocated payment #{$origPayment->id} for voided {$sale->invoice_no}: {$reason}",
                        CustomerPayment::class,
                        $revCustPayment->id,
                        $origPayment->reference,
                        $userId
                    );

                    AuditLog::create([
                        'user_id' => $userId,
                        'action' => 'customer.payment_reversed',
                        'subject_type' => CustomerPayment::class,
                        'subject_id' => $revCustPayment->id,
                        'description' => "Reversed allocated payment #{$origPayment->id} (Rs " . Decimal::format($allocAmount, 2) . ") upon voiding {$sale->invoice_no}",
                        'created_at' => $now,
                    ]);
                }
            }

            $sale->update([
                'status' => 'voided',
                'paid_amount' => Decimal::zero(2),
                'balance_amount' => Decimal::zero(2),
                'voided_at' => $now,
                'void_reason' => $reason,
                'voided_by' => $userId,
            ]);

            $combinedReversed = Decimal::add($reversedTotal, $reversedAllocatedTotal, 2);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'sale.voided',
                'subject_type' => Sale::class,
                'subject_id' => $sale->id,
                'description' => "Sale {$sale->invoice_no} voided. Stock restored and Rs " . Decimal::format($combinedReversed, 2) . " payment(s) reversed. Reason: {$reason}",
                'created_at' => $now,
            ]);

            return $sale->fresh(['items.batch.farmer', 'items.product', 'payments', 'creator', 'voidedBy', 'customer']);
        }, 3);
        });
    }
}

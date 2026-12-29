<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\Product;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class StockService
{
    public function __construct(protected ?TreasuryService $treasury = null) {}

    /**
     * Settles all open unweighed sales for a supplier + product pair using commission % or per-unit buying rate.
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
}

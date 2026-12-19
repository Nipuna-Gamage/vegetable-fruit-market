<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerAccountEntry;
use App\Models\CustomerPayment;
use App\Models\CustomerPaymentAllocation;
use App\Models\Sale;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CustomerPaymentService
{
    public function __construct(protected TreasuryService $treasury) {}

    public function recordPayment(array $data, int $userId): CustomerPayment
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage customers')) {
            throw new AuthorizationException('Unauthorized to record customer payments.');
        }

        $method = $data['method'] ?? 'cash';
        if (!in_array($method, TreasuryService::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'method' => "Unsupported payment method '{$method}'.",
            ]);
        }

        $paidAt = isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();
        $runner = function () use ($data, $userId, $method, $paidAt) {
            return DB::transaction(function () use ($data, $userId, $method, $paidAt) {
            $customer = Customer::query()->lockForUpdate()->findOrFail($data['customer_id']);
            $amount = Decimal::money($data['amount'] ?? '0');

            if (!Decimal::gt($amount, '0.00', 2)) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }

            $entries = CustomerAccountEntry::query()
                ->where('customer_id', $customer->id)
                ->lockForUpdate()
                ->get(['debit', 'credit']);

            $outstanding = Decimal::sub(
                Decimal::sum($entries->pluck('debit'), 2),
                Decimal::sum($entries->pluck('credit'), 2),
                2
            );

            if (Decimal::gt($amount, $outstanding, 2)) {
                $available = Decimal::max('0.00', $outstanding, 2);
                throw ValidationException::withMessages([
                    'amount' => "Payment amount (Rs " . Decimal::format($amount) . ") exceeds customer's outstanding receivable balance (Rs " . Decimal::format($available) . ").",
                ]);
            }

            $targetSaleId = !empty($data['sale_id']) ? (int) $data['sale_id'] : null;
            if ($targetSaleId) {
                $targetSale = Sale::query()
                    ->where('customer_id', $customer->id)
                    ->where('status', 'completed')
                    ->lockForUpdate()
                    ->findOrFail($targetSaleId);

                if (!Decimal::gt($targetSale->balance_amount, '0.00', 2)) {
                    throw ValidationException::withMessages(['sale_id' => 'Selected invoice has no remaining credit balance.']);
                }
            }

            $payment = CustomerPayment::create([
                'customer_id' => $customer->id,
                'sale_id' => $targetSaleId,
                'entry_type' => 'payment',
                'amount' => $amount,
                'method' => $method,
                'reference' => $data['reference'] ?? null,
                'paid_at' => $paidAt,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            // Apply payment against targeted invoice first, then FIFO across any remaining open credit invoices
            $toAllocate = $amount;
            if ($targetSaleId) {
                $targetSale = Sale::query()->lockForUpdate()->find($targetSaleId);
                if ($targetSale && Decimal::gt($targetSale->balance_amount, '0.00', 2)) {
                    $applied = Decimal::min($toAllocate, $targetSale->balance_amount, 2);
                    $targetSale->paid_amount = Decimal::add($targetSale->paid_amount, $applied, 2);
                    $targetSale->balance_amount = Decimal::sub($targetSale->balance_amount, $applied, 2);
                    $targetSale->save();

                    CustomerPaymentAllocation::create([
                        'customer_payment_id' => $payment->id,
                        'sale_id' => $targetSale->id,
                        'amount' => $applied,
                    ]);

                    $toAllocate = Decimal::sub($toAllocate, $applied, 2);
                }
            }

            if (Decimal::gt($toAllocate, '0.00', 2)) {
                $openSales = Sale::query()
                    ->where('customer_id', $customer->id)
                    ->where('status', 'completed')
                    ->where('balance_amount', '>', 0)
                    ->when($targetSaleId, fn ($q) => $q->where('id', '!=', $targetSaleId))
                    ->orderBy('sold_at')
                    ->orderBy('id')
                    ->lockForUpdate()
                    ->get();

                foreach ($openSales as $openSale) {
                    if (!Decimal::gt($toAllocate, '0.00', 2)) {
                        break;
                    }
                    $applied = Decimal::min($toAllocate, $openSale->balance_amount, 2);
                    $openSale->paid_amount = Decimal::add($openSale->paid_amount, $applied, 2);
                    $openSale->balance_amount = Decimal::sub($openSale->balance_amount, $applied, 2);
                    $openSale->save();

                    CustomerPaymentAllocation::create([
                        'customer_payment_id' => $payment->id,
                        'sale_id' => $openSale->id,
                        'amount' => $applied,
                    ]);

                    $toAllocate = Decimal::sub($toAllocate, $applied, 2);
                }
            }

            CustomerAccountEntry::create([
                'customer_id' => $customer->id,
                'entry_type' => 'payment',
                'source_type' => CustomerPayment::class,
                'source_id' => $payment->id,
                'debit' => Decimal::zero(2),
                'credit' => $amount,
                'entry_date' => now()->toDateString(),
                'description' => "Customer payment of Rs " . Decimal::format($amount, 2) . " via " . strtoupper($payment->method) . ($payment->reference ? " (Ref: {$payment->reference})" : ""),
                'created_by' => $userId,
            ]);

            $this->treasury->postPaymentMovement(
                $payment->method,
                'in',
                'customer_payment',
                $amount,
                $payment->paid_at,
                "Payment from customer {$customer->name}",
                CustomerPayment::class,
                $payment->id,
                $payment->reference,
                $userId
            );

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'customer.payment',
                'subject_type' => CustomerPayment::class,
                'subject_id' => $payment->id,
                'description' => "Received Rs " . Decimal::format($amount, 2) . " from customer {$customer->name}",
                'created_at' => now(),
            ]);

            return $payment->load('customer');
        }, 3);
        };

        return $method === 'cash'
            ? $this->treasury->withCashDateLock($paidAt->toDateString(), $runner)
            : $runner();
    }
}

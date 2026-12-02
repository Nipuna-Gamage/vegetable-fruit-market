<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerAccountEntry;
use App\Models\CustomerPayment;
use App\Models\User;
use App\Support\Decimal;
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

        return DB::transaction(function () use ($data, $userId) {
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

            $payment = CustomerPayment::create([
                'customer_id' => $customer->id,
                'amount' => $amount,
                'method' => $data['method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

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
    }
}

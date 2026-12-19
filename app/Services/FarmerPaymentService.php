<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\FarmerPayment;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FarmerPaymentService
{
    public function __construct(protected TreasuryService $treasury) {}

    public function recordPayment(array $data, int $userId): FarmerPayment
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage farmer payments')) {
            throw new AuthorizationException('Unauthorized to record farmer payments.');
        }

        $isAdvance = (bool) ($data['is_advance'] ?? false);
        $method = $data['method'] ?? 'cash';
        if (!in_array($method, TreasuryService::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'method' => "Unsupported payment method '{$method}'.",
            ]);
        }

        $paidAt = isset($data['paid_at']) ? Carbon::parse($data['paid_at']) : now();
        $runner = function () use ($data, $userId, $actor, $isAdvance, $method, $paidAt) {
            return DB::transaction(function () use ($data, $userId, $actor, $isAdvance, $method, $paidAt) {
            $farmer = Farmer::query()->lockForUpdate()->findOrFail($data['farmer_id']);
            $amount = Decimal::money($data['amount'] ?? '0');

            if (!Decimal::gt($amount, '0.00', 2)) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }

            // Lock farmer ledger entries and calculate exact outstanding balance
            $entries = FarmerAccountEntry::query()
                ->where('farmer_id', $farmer->id)
                ->lockForUpdate()
                ->get(['debit', 'credit']);

            $totalCredit = Decimal::sum($entries->pluck('credit'), 2);
            $totalDebit = Decimal::sum($entries->pluck('debit'), 2);
            $outstanding = Decimal::sub($totalCredit, $totalDebit, 2);

            if (Decimal::gt($amount, $outstanding, 2)) {
                if (!$isAdvance) {
                    $available = Decimal::max('0.00', $outstanding, 2);
                    throw ValidationException::withMessages([
                        'amount' => "Payment amount (Rs " . Decimal::format($amount) . ") exceeds farmer's outstanding balance (Rs " . Decimal::format($available) . ").",
                    ]);
                }

                if (!$actor->can('allow farmer advance')) {
                    throw new AuthorizationException('Unauthorized to issue advance payments exceeding farmer balance.');
                }
            }

            $payment = FarmerPayment::create([
                'farmer_id' => $farmer->id,
                'amount' => $amount,
                'method' => $data['method'] ?? 'cash',
                'is_advance' => $isAdvance,
                'reference' => $data['reference'] ?? null,
                'paid_at' => $paidAt,
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            $label = $isAdvance ? 'Advance Payment' : 'Payment';

            // Record Debit entry in farmer ledger (reduces market payable)
            FarmerAccountEntry::create([
                'farmer_id' => $farmer->id,
                'entry_type' => $isAdvance ? 'advance' : 'payment',
                'source_type' => FarmerPayment::class,
                'source_id' => $payment->id,
                'debit' => $amount,
                'credit' => Decimal::zero(2),
                'entry_date' => now()->toDateString(),
                'description' => "{$label} of Rs " . Decimal::format($amount, 2) . " via " . strtoupper($payment->method) . ($payment->reference ? " (Ref: {$payment->reference})" : ""),
                'created_by' => $userId,
            ]);

            $this->treasury->postPaymentMovement(
                $payment->method,
                'out',
                'farmer_payment',
                $amount,
                $payment->paid_at,
                "{$label} to farmer {$farmer->name}",
                FarmerPayment::class,
                $payment->id,
                $payment->reference,
                $userId
            );

            AuditLog::create([
                'user_id' => $userId,
                'action' => $isAdvance ? 'farmer.advance_payment' : 'farmer.payment',
                'subject_type' => FarmerPayment::class,
                'subject_id' => $payment->id,
                'description' => "{$label} of Rs " . Decimal::format($amount, 2) . " to farmer {$farmer->name}",
                'created_at' => now(),
            ]);

            return $payment->load('farmer');
        }, 3);
        };

        return $method === 'cash'
            ? $this->treasury->withCashDateLock($paidAt->toDateString(), $runner)
            : $runner();
    }
}

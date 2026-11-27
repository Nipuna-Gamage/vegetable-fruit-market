<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\FarmerPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FarmerPaymentService
{
    public function recordPayment(array $data, int $userId): FarmerPayment
    {
        return DB::transaction(function () use ($data, $userId) {
            $farmer = Farmer::query()->lockForUpdate()->findOrFail($data['farmer_id']);
            $amount = (float) $data['amount'];

            if ($amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Payment amount must be greater than zero.']);
            }

            $payment = FarmerPayment::create([
                'farmer_id' => $farmer->id,
                'amount' => $amount,
                'method' => $data['method'] ?? 'cash',
                'reference' => $data['reference'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'notes' => $data['notes'] ?? null,
                'created_by' => $userId,
            ]);

            // Record Debit entry in farmer ledger (reduces market payable)
            FarmerAccountEntry::create([
                'farmer_id' => $farmer->id,
                'entry_type' => 'payment',
                'source_type' => FarmerPayment::class,
                'source_id' => $payment->id,
                'debit' => $amount,
                'credit' => 0,
                'entry_date' => now()->toDateString(),
                'description' => "Payment of Rs " . number_format($amount, 2) . " via " . strtoupper($payment->method) . ($payment->reference ? " (Ref: {$payment->reference})" : ""),
                'created_by' => $userId,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'farmer.payment',
                'subject_type' => FarmerPayment::class,
                'subject_id' => $payment->id,
                'description' => "Paid Rs " . number_format($amount, 2) . " to farmer {$farmer->name}",
                'created_at' => now(),
            ]);

            return $payment->load('farmer');
        }, 3);
    }
}

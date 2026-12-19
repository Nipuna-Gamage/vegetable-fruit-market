<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankTransaction;
use App\Models\CashTransaction;
use App\Models\DailyCashClosing;
use App\Models\User;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class TreasuryService
{
    public const SUPPORTED_CHANNELS = ['cash', 'bank', 'card', 'cheque'];

    /** @var array<string, int> */
    protected static array $dateLockDepths = [];

    /**
     * Acquire a per-date session advisory mutex around cash closing / cash mutations
     * so closing and concurrent cash transactions strictly serialize beyond commit boundaries.
     */
    public function withCashDateLock(string $dateStr, callable $callback): mixed
    {
        $conn = DB::connection();
        $driver = $conn->getDriverName();
        if (!in_array($driver, ['mysql', 'mariadb'], true)) {
            return $callback();
        }

        $pdoId = spl_object_id($conn->getPdo());
        $depthKey = $pdoId . '|' . $dateStr;
        $depth = self::$dateLockDepths[$depthKey] ?? 0;
        $lockName = 'vfm_cash_' . $dateStr;

        if ($depth === 0) {
            $row = $conn->selectOne('SELECT GET_LOCK(?, 10) AS acquired', [$lockName]);
            if ((int) ($row->acquired ?? 0) !== 1) {
                throw new RuntimeException("Could not acquire daily cash lock for {$dateStr}. Please retry.");
            }
        }

        self::$dateLockDepths[$depthKey] = $depth + 1;

        try {
            return $callback();
        } finally {
            $nextDepth = (self::$dateLockDepths[$depthKey] ?? 1) - 1;
            if ($nextDepth <= 0) {
                unset(self::$dateLockDepths[$depthKey]);
                try {
                    $conn->selectOne('SELECT RELEASE_LOCK(?) AS released', [$lockName]);
                } catch (\Throwable) {
                    // Connection already dropped or reset
                }
            } else {
                self::$dateLockDepths[$depthKey] = $nextDepth;
            }
        }
    }

    /**
     * Centralized closed-day guard called inside any DB transaction that records a cash movement.
     */
    public function ensureCashDateNotClosed(string $dateStr): void
    {
        $isClosed = DailyCashClosing::query()
            ->where('closing_date', $dateStr)
            ->lockForUpdate()
            ->exists();

        if ($isClosed) {
            throw ValidationException::withMessages([
                'closing_date' => "Daily cash for {$dateStr} is already closed. Cash transactions cannot be recorded on a closed date.",
            ]);
        }
    }

    /**
     * Automatically post a cash or bank/card/cheque movement inside the caller's DB transaction.
     */
    public function postPaymentMovement(
        string $method,
        string $direction,
        string $category,
        int|float|string $amount,
        mixed $date,
        string $description,
        ?string $sourceType,
        ?int $sourceId,
        ?string $reference,
        int $userId
    ): void {
        if (!in_array($method, self::SUPPORTED_CHANNELS, true)) {
            throw ValidationException::withMessages([
                'payment_method' => "Unsupported payment method '{$method}'. Supported channels are cash, bank, card, and cheque.",
            ]);
        }

        $amountDec = Decimal::money($amount);
        if (!Decimal::gt($amountDec, '0.00', 2)) {
            return;
        }

        $txDate = $date ? Carbon::parse($date) : now();

        if ($method === 'cash') {
            $this->ensureCashDateNotClosed($txDate->toDateString());

            CashTransaction::create([
                'transaction_date' => $txDate,
                'type' => $direction,
                'category' => $category,
                'amount' => $amountDec,
                'source_type' => $sourceType,
                'source_id' => $sourceId,
                'description' => $description,
                'created_by' => $userId,
            ]);
            return;
        }

        BankTransaction::create([
            'transaction_date' => $txDate,
            'type' => $direction,
            'channel' => $method,
            'reference' => $reference,
            'category' => $category,
            'amount' => $amountDec,
            'status' => $method === 'cheque' ? 'pending' : 'cleared',
            'source_type' => $sourceType,
            'source_id' => $sourceId,
            'description' => $description,
            'created_by' => $userId,
        ]);
    }

    public function recordManualCashEntry(array $data, int $userId): CashTransaction
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage cash book')) {
            throw new AuthorizationException('Unauthorized to manage cash book.');
        }

        $txDate = Carbon::parse($data['transaction_date'] ?? now());
        $dateStr = $txDate->toDateString();

        return $this->withCashDateLock($dateStr, function () use ($data, $userId, $txDate, $dateStr) {
            return DB::transaction(function () use ($data, $userId, $txDate, $dateStr) {
                $this->ensureCashDateNotClosed($dateStr);

                $amount = Decimal::money($data['amount'] ?? '0');
                if (!Decimal::gt($amount, '0.00', 2)) {
                    throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
                }

                $tx = CashTransaction::create([
                    'transaction_date' => $txDate,
                    'type' => $data['type'],
                    'category' => $data['category'],
                    'amount' => $amount,
                    'description' => $data['description'] ?? null,
                    'created_by' => $userId,
                ]);

                if ($data['category'] === 'deposit_to_bank' && $data['type'] === 'out') {
                    BankTransaction::create([
                        'transaction_date' => $txDate,
                        'type' => 'in',
                        'channel' => 'bank',
                        'bank_name' => $data['bank_name'] ?? null,
                        'reference' => $data['reference'] ?? null,
                        'category' => 'cash_deposit',
                        'amount' => $amount,
                        'status' => 'cleared',
                        'source_type' => CashTransaction::class,
                        'source_id' => $tx->id,
                        'description' => !empty($data['description']) ? $data['description'] : 'Cash deposited to bank',
                        'created_by' => $userId,
                    ]);
                }

                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'cash.manual_entry',
                    'subject_type' => CashTransaction::class,
                    'subject_id' => $tx->id,
                    'description' => "Cash {$tx->type} ({$tx->category}) Rs " . Decimal::format($amount, 2),
                    'created_at' => now(),
                ]);

                return $tx;
            }, 3);
        });
    }

    public function recordManualBankEntry(array $data, int $userId): BankTransaction
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage bank register')) {
            throw new AuthorizationException('Unauthorized to manage bank register.');
        }

        return DB::transaction(function () use ($data, $userId) {
            $amount = Decimal::money($data['amount'] ?? '0');
            if (!Decimal::gt($amount, '0.00', 2)) {
                throw ValidationException::withMessages(['amount' => 'Amount must be greater than zero.']);
            }

            $tx = BankTransaction::create([
                'transaction_date' => Carbon::parse($data['transaction_date'] ?? now()),
                'type' => $data['type'],
                'channel' => $data['channel'] ?? 'bank',
                'bank_name' => $data['bank_name'] ?? null,
                'reference' => $data['reference'] ?? null,
                'category' => $data['category'] ?? ($data['type'] === 'in' ? 'manual_in' : 'manual_out'),
                'amount' => $amount,
                'status' => $data['status'] ?? 'cleared',
                'description' => $data['description'] ?? null,
                'created_by' => $userId,
            ]);

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'bank.manual_entry',
                'subject_type' => BankTransaction::class,
                'subject_id' => $tx->id,
                'description' => "Bank {$tx->type} ({$tx->channel}) Rs " . Decimal::format($amount, 2),
                'created_at' => now(),
            ]);

            return $tx;
        }, 3);
    }

    public function updateBankStatus(int $id, string $status, int $userId): BankTransaction
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage bank register')) {
            throw new AuthorizationException('Unauthorized to update bank transaction status.');
        }

        if (!in_array($status, ['pending', 'cleared', 'bounced'], true)) {
            throw ValidationException::withMessages(['status' => 'Invalid bank transaction status.']);
        }

        return DB::transaction(function () use ($id, $status, $userId) {
            $tx = BankTransaction::query()->lockForUpdate()->findOrFail($id);
            $oldStatus = $tx->status;
            $tx->status = $status;
            $tx->save();

            AuditLog::create([
                'user_id' => $userId,
                'action' => 'bank.status_updated',
                'subject_type' => BankTransaction::class,
                'subject_id' => $tx->id,
                'description' => "Bank tx #{$tx->id} status changed from {$oldStatus} to {$status}",
                'created_at' => now(),
            ]);

            return $tx;
        }, 3);
    }

    public function calculateCashSummaryForDate(string $date, bool $lock = false): array
    {
        $prevClosing = DailyCashClosing::query()
            ->whereDate('closing_date', '<', $date)
            ->orderByDesc('closing_date')
            ->first();

        if ($prevClosing) {
            $betweenQuery = CashTransaction::query()
                ->whereDate('transaction_date', '>', $prevClosing->closing_date->toDateString())
                ->whereDate('transaction_date', '<', $date);
            if ($lock) {
                $betweenQuery->lockForUpdate();
            }
            $between = $betweenQuery->get(['type', 'amount']);
            $opening = Decimal::add(
                $prevClosing->counted_cash,
                Decimal::sub(
                    Decimal::sum($between->where('type', 'in')->pluck('amount'), 2),
                    Decimal::sum($between->where('type', 'out')->pluck('amount'), 2),
                    2
                ),
                2
            );
        } else {
            $priorQuery = CashTransaction::query()->whereDate('transaction_date', '<', $date);
            if ($lock) {
                $priorQuery->lockForUpdate();
            }
            $prior = $priorQuery->get(['type', 'amount']);
            $opening = Decimal::sub(
                Decimal::sum($prior->where('type', 'in')->pluck('amount'), 2),
                Decimal::sum($prior->where('type', 'out')->pluck('amount'), 2),
                2
            );
        }

        $dayQuery = CashTransaction::query()->whereDate('transaction_date', $date);
        if ($lock) {
            $dayQuery->lockForUpdate();
        }
        $dayTx = $dayQuery->get(['type', 'amount']);

        $cashIn = Decimal::sum($dayTx->where('type', 'in')->pluck('amount'), 2);
        $cashOut = Decimal::sum($dayTx->where('type', 'out')->pluck('amount'), 2);
        $expected = Decimal::sub(Decimal::add($opening, $cashIn, 2), $cashOut, 2);

        return [
            'opening_cash' => $opening,
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expected,
        ];
    }

    public function closeDay(string $date, int|float|string $countedCash, ?string $notes, int $userId): DailyCashClosing
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('close daily cash')) {
            throw new AuthorizationException('Unauthorized to close daily cash.');
        }

        $dateStr = Carbon::parse($date)->toDateString();

        try {
            return $this->withCashDateLock($dateStr, function () use ($dateStr, $countedCash, $notes, $userId) {
                return DB::transaction(function () use ($dateStr, $countedCash, $notes, $userId) {
                    $existing = DailyCashClosing::query()
                        ->where('closing_date', $dateStr)
                        ->lockForUpdate()
                        ->first();

                    if ($existing) {
                        throw ValidationException::withMessages([
                            'closing_date' => "Daily cash for {$dateStr} has already been closed.",
                        ]);
                    }

                    $counted = Decimal::money($countedCash);
                    if (Decimal::lt($counted, '0.00', 2)) {
                        throw ValidationException::withMessages(['counted_cash' => 'Counted cash cannot be negative.']);
                    }

                    $summary = $this->calculateCashSummaryForDate($dateStr, true);
                    $variance = Decimal::sub($counted, $summary['expected_cash'], 2);

                    $closing = DailyCashClosing::create([
                        'closing_date' => $dateStr,
                        'opening_cash' => $summary['opening_cash'],
                        'cash_in' => $summary['cash_in'],
                        'cash_out' => $summary['cash_out'],
                        'expected_cash' => $summary['expected_cash'],
                        'counted_cash' => $counted,
                        'variance' => $variance,
                        'notes' => $notes,
                        'closed_by' => $userId,
                        'closed_at' => now(),
                    ]);

                    AuditLog::create([
                        'user_id' => $userId,
                        'action' => 'cash.day_closed',
                        'subject_type' => DailyCashClosing::class,
                        'subject_id' => $closing->id,
                        'description' => "Closed daily cash for {$dateStr}: Expected Rs " . Decimal::format($summary['expected_cash'], 2) . ", Counted Rs " . Decimal::format($counted, 2) . ", Variance Rs " . Decimal::format($variance, 2),
                        'created_at' => now(),
                    ]);

                    return $closing->load('closedBy');
                }, 3);
            });
        } catch (UniqueConstraintViolationException $e) {
            throw ValidationException::withMessages([
                'closing_date' => "Daily cash for {$dateStr} has already been closed.",
            ]);
        }
    }
}

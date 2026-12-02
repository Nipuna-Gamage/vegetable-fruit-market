<?php

namespace App\Livewire\Treasury;

use App\Models\BankTransaction;
use App\Services\TreasuryService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class BankRegister extends Component
{
    use WithPagination;

    public string $channelFilter = 'all';
    public string $statusFilter = 'all';
    public string $fromDate = '';
    public string $toDate = '';

    public bool $showModal = false;
    public string $transaction_date = '';
    public string $type = 'in';
    public string $channel = 'bank';
    public string $bank_name = '';
    public string $reference = '';
    public string $amount = '0.00';
    public string $status = 'cleared';
    public string $description = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage bank register'), 403);
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
        $this->transaction_date = now()->format('Y-m-d\TH:i');
    }

    public function openModal(): void
    {
        abort_unless(Auth::user()?->can('manage bank register'), 403);
        $this->transaction_date = now()->format('Y-m-d\TH:i');
        $this->type = 'in';
        $this->channel = 'bank';
        $this->bank_name = '';
        $this->reference = '';
        $this->amount = '0.00';
        $this->status = 'cleared';
        $this->description = '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function saveEntry(TreasuryService $treasury): void
    {
        abort_unless(Auth::user()?->can('manage bank register'), 403);

        $this->validate([
            'transaction_date' => 'required|date',
            'type' => 'required|in:in,out',
            'channel' => 'required|in:bank,card,cheque',
            'bank_name' => 'nullable|string|max:100',
            'reference' => 'nullable|string|max:100',
            'amount' => 'required|numeric|min:0.01',
            'status' => 'required|in:pending,cleared,bounced',
            'description' => 'nullable|string|max:300',
        ]);

        try {
            $treasury->recordManualBankEntry([
                'transaction_date' => $this->transaction_date,
                'type' => $this->type,
                'channel' => $this->channel,
                'bank_name' => $this->bank_name,
                'reference' => $this->reference,
                'amount' => $this->amount,
                'status' => $this->status,
                'description' => $this->description,
            ], Auth::id());

            session()->flash('success', 'Bank register entry recorded successfully.');
            $this->closeModal();
        } catch (\Exception $e) {
            $this->addError('amount', $e->getMessage());
        }
    }

    public function markStatus(int $id, string $newStatus, TreasuryService $treasury): void
    {
        abort_unless(Auth::user()?->can('manage bank register'), 403);

        try {
            $treasury->updateBankStatus($id, $newStatus, Auth::id());
            session()->flash('success', 'Bank transaction status updated.');
        } catch (\Exception $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render()
    {
        $query = BankTransaction::with('creator')->latest('transaction_date')->latest('id');

        if ($this->channelFilter !== 'all') {
            $query->where('channel', $this->channelFilter);
        }
        if ($this->statusFilter !== 'all') {
            $query->where('status', $this->statusFilter);
        }
        if ($this->fromDate) {
            $query->whereDate('transaction_date', '>=', $this->fromDate);
        }
        if ($this->toDate) {
            $query->whereDate('transaction_date', '<=', $this->toDate);
        }

        $entries = $query->paginate(20);

        $clearedIn = BankTransaction::where('status', 'cleared')->where('type', 'in')->sum('amount');
        $clearedOut = BankTransaction::where('status', 'cleared')->where('type', 'out')->sum('amount');
        $netCleared = Decimal::sub($clearedIn, $clearedOut, 2);
        $pendingAmount = Decimal::money(BankTransaction::where('status', 'pending')->sum('amount'));

        return view('livewire.treasury.bank-register', compact('entries', 'clearedIn', 'clearedOut', 'netCleared', 'pendingAmount'))
            ->layout('layouts.app');
    }
}

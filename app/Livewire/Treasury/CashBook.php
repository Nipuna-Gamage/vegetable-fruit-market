<?php

namespace App\Livewire\Treasury;

use App\Models\CashTransaction;
use App\Services\TreasuryService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class CashBook extends Component
{
    use WithPagination;

    public string $fromDate = '';
    public string $toDate = '';
    public string $typeFilter = 'all';

    public bool $showModal = false;
    public string $transaction_date = '';
    public string $type = 'in';
    public string $category = 'opening_float';
    public string $amount = '0.00';
    public string $bank_name = '';
    public string $reference = '';
    public string $description = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage cash book'), 403);
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
        $this->transaction_date = now()->format('Y-m-d\TH:i');
    }

    public function openModal(): void
    {
        abort_unless(Auth::user()?->can('manage cash book'), 403);
        $this->transaction_date = now()->format('Y-m-d\TH:i');
        $this->type = 'in';
        $this->category = 'opening_float';
        $this->amount = '0.00';
        $this->bank_name = '';
        $this->reference = '';
        $this->description = '';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function updatedType(): void
    {
        $this->category = $this->type === 'in' ? 'opening_float' : 'deposit_to_bank';
    }

    public function saveEntry(TreasuryService $treasury): void
    {
        abort_unless(Auth::user()?->can('manage cash book'), 403);

        $this->validate([
            'transaction_date' => 'required|date',
            'type' => 'required|in:in,out',
            'category' => 'required|in:opening_float,manual_in,deposit_to_bank,manual_out',
            'amount' => 'required|numeric|min:0.01',
            'bank_name' => 'nullable|string|max:100',
            'reference' => 'nullable|string|max:100',
            'description' => 'nullable|string|max:300',
        ]);

        try {
            $treasury->recordManualCashEntry([
                'transaction_date' => $this->transaction_date,
                'type' => $this->type,
                'category' => $this->category,
                'amount' => $this->amount,
                'bank_name' => $this->bank_name,
                'reference' => $this->reference,
                'description' => $this->description,
            ], Auth::id());

            session()->flash('success', 'Cash book entry recorded successfully.');
            $this->closeModal();
        } catch (\Exception $e) {
            $this->addError('amount', $e->getMessage());
        }
    }

    public function render()
    {
        $query = CashTransaction::with('creator')->latest('transaction_date')->latest('id');

        if ($this->typeFilter !== 'all') {
            $query->where('type', $this->typeFilter);
        }
        if ($this->fromDate) {
            $query->whereDate('transaction_date', '>=', $this->fromDate);
        }
        if ($this->toDate) {
            $query->whereDate('transaction_date', '<=', $this->toDate);
        }

        $entries = $query->paginate(20);

        $allIn = CashTransaction::where('type', 'in')->sum('amount');
        $allOut = CashTransaction::where('type', 'out')->sum('amount');
        $currentDrawerBalance = Decimal::sub($allIn, $allOut, 2);

        $periodIn = CashTransaction::where('type', 'in')
            ->when($this->fromDate, fn ($q) => $q->whereDate('transaction_date', '>=', $this->fromDate))
            ->when($this->toDate, fn ($q) => $q->whereDate('transaction_date', '<=', $this->toDate))
            ->sum('amount');
        $periodOut = CashTransaction::where('type', 'out')
            ->when($this->fromDate, fn ($q) => $q->whereDate('transaction_date', '>=', $this->fromDate))
            ->when($this->toDate, fn ($q) => $q->whereDate('transaction_date', '<=', $this->toDate))
            ->sum('amount');

        return view('livewire.treasury.cash-book', compact(
            'entries',
            'currentDrawerBalance',
            'periodIn',
            'periodOut'
        ))->layout('layouts.app');
    }
}

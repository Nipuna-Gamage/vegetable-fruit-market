<?php

namespace App\Livewire\Treasury;

use App\Models\DailyCashClosing;
use App\Services\TreasuryService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class DailyCashClosingIndex extends Component
{
    use WithPagination;

    public string $closingDate = '';
    public string $countedCash = '0.00';
    public string $notes = '';

    public function mount(TreasuryService $treasury): void
    {
        abort_unless(Auth::user()?->can('close daily cash'), 403);
        $this->closingDate = now()->toDateString();
        $summary = $treasury->calculateCashSummaryForDate($this->closingDate);
        $this->countedCash = $summary['expected_cash'];
    }

    public function updatedClosingDate(TreasuryService $treasury): void
    {
        if ($this->closingDate) {
            $summary = $treasury->calculateCashSummaryForDate($this->closingDate);
            $this->countedCash = $summary['expected_cash'];
        }
    }

    public function closeDay(TreasuryService $treasury): void
    {
        abort_unless(Auth::user()?->can('close daily cash'), 403);

        $this->validate([
            'closingDate' => 'required|date',
            'countedCash' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $treasury->closeDay($this->closingDate, $this->countedCash, $this->notes ?: null, Auth::id());
            session()->flash('success', "Daily cash closed for {$this->closingDate}.");
            $this->notes = '';
        } catch (\Exception $e) {
            $this->addError('countedCash', $e->getMessage());
        }
    }

    public function render(TreasuryService $treasury)
    {
        $summary = $this->closingDate
            ? $treasury->calculateCashSummaryForDate($this->closingDate)
            : ['opening_cash' => '0.00', 'cash_in' => '0.00', 'cash_out' => '0.00', 'expected_cash' => '0.00'];

        $alreadyClosed = $this->closingDate
            ? DailyCashClosing::whereDate('closing_date', $this->closingDate)->exists()
            : false;

        $closings = DailyCashClosing::with('closedBy')->latest('closing_date')->paginate(15);

        return view('livewire.treasury.daily-cash-closing-index', compact('summary', 'alreadyClosed', 'closings'))
            ->layout('layouts.app');
    }
}

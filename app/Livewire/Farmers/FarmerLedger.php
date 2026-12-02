<?php

namespace App\Livewire\Farmers;

use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Services\FarmerPaymentService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class FarmerLedger extends Component
{
    public Farmer $farmer;

    public bool $showPaymentModal = false;
    public string $paymentAmount = '0.00';
    public string $paymentMethod = 'cash';
    public bool $isAdvance = false;
    public string $paymentReference = '';
    public string $paymentNotes = '';

    public function mount(Farmer $farmer): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $this->farmer = $farmer->load(['batches.product.unit', 'payments', 'ledgerEntries']);
    }

    public function openPaymentModal(): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);
        $this->paymentAmount = Decimal::max('0.00', $this->farmer->balance, 2);
        $this->paymentMethod = 'cash';
        $this->isAdvance = false;
        $this->paymentReference = '';
        $this->paymentNotes = '';
        $this->showPaymentModal = true;
    }

    public function closePaymentModal(): void
    {
        $this->showPaymentModal = false;
    }

    public function submitPayment(FarmerPaymentService $paymentService): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);

        $this->validate([
            'paymentAmount' => 'required|numeric|min:1',
            'paymentMethod' => 'required|in:cash,bank,cheque,other',
            'isAdvance' => 'boolean',
            'paymentReference' => 'nullable|string|max:100',
            'paymentNotes' => 'nullable|string|max:500',
        ]);

        try {
            $paymentService->recordPayment([
                'farmer_id' => $this->farmer->id,
                'amount' => $this->paymentAmount,
                'method' => $this->paymentMethod,
                'is_advance' => $this->isAdvance,
                'reference' => $this->paymentReference,
                'notes' => $this->paymentNotes,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'Farmer payment recorded successfully.');
            $this->closePaymentModal();
            $this->farmer->refresh();
        } catch (\Exception $e) {
            $this->addError('paymentAmount', $e->getMessage());
        }
    }

    public function render()
    {
        $ledger = FarmerAccountEntry::where('farmer_id', $this->farmer->id)
            ->latest('entry_date')
            ->latest('id')
            ->get();

        $batches = $this->farmer->batches()->with('product.unit')->latest()->take(20)->get();

        return view('livewire.farmers.farmer-ledger', compact('ledger', 'batches'))->layout('layouts.app');
    }
}

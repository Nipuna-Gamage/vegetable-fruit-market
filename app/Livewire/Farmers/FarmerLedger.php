<?php

namespace App\Livewire\Farmers;

use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Services\FarmerPaymentService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class FarmerLedger extends Component
{
    public Farmer $farmer;

    public bool $showPaymentModal = false;
    public float $paymentAmount = 0.0;
    public string $paymentMethod = 'cash';
    public string $paymentReference = '';
    public string $paymentNotes = '';

    public function mount(Farmer $farmer): void
    {
        $this->farmer = $farmer->load(['batches.product.unit', 'payments', 'ledgerEntries']);
    }

    public function openPaymentModal(): void
    {
        $this->paymentAmount = max(0, $this->farmer->balance);
        $this->paymentMethod = 'cash';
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
        $this->validate([
            'paymentAmount' => 'required|numeric|min:1',
            'paymentMethod' => 'required|in:cash,bank,cheque,other',
            'paymentReference' => 'nullable|string|max:100',
            'paymentNotes' => 'nullable|string|max:500',
        ]);

        try {
            $paymentService->recordPayment([
                'farmer_id' => $this->farmer->id,
                'amount' => $this->paymentAmount,
                'method' => $this->paymentMethod,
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

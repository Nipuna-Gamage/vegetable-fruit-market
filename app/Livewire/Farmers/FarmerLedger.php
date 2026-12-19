<?php

namespace App\Livewire\Farmers;

use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\StockReceivingItem;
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

    public bool $showSlipModal = false;
    public ?StockReceivingItem $slipBatch = null;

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
            'paymentAmount' => 'required|numeric|min:0.01',
            'paymentMethod' => 'required|in:cash,bank,cheque',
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

    public function openSlipModal(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $this->slipBatch = StockReceivingItem::with(['farmer', 'product.unit', 'receiving', 'settledBy', 'saleItems.sale'])
            ->where('farmer_id', $this->farmer->id)
            ->where('intake_mode', 'unweighed')
            ->where('settlement_status', 'settled')
            ->findOrFail($batchId);
        $this->showSlipModal = true;
    }

    public function closeSlipModal(): void
    {
        $this->showSlipModal = false;
        $this->slipBatch = null;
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

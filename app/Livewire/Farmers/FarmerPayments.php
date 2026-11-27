<?php

namespace App\Livewire\Farmers;

use App\Models\Farmer;
use App\Models\FarmerPayment;
use App\Services\FarmerPaymentService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class FarmerPayments extends Component
{
    use WithPagination;

    public string $search = '';
    public ?int $selectedFarmerId = null;

    public bool $showPaymentModal = false;
    public ?int $farmer_id = null;
    public float $amount = 0.0;
    public string $method = 'cash';
    public string $reference = '';
    public string $notes = '';

    public function openModal(?int $farmerId = null): void
    {
        $this->farmer_id = $farmerId;
        $this->amount = 0.0;
        $this->method = 'cash';
        $this->reference = '';
        $this->notes = '';

        if ($farmerId) {
            $farmer = Farmer::find($farmerId);
            if ($farmer) {
                $this->amount = max(0, $farmer->balance);
            }
        }

        $this->showPaymentModal = true;
    }

    public function closeModal(): void
    {
        $this->showPaymentModal = false;
    }

    public function onFarmerChange(): void
    {
        if ($this->farmer_id) {
            $farmer = Farmer::find($this->farmer_id);
            if ($farmer) {
                $this->amount = max(0, $farmer->balance);
            }
        }
    }

    public function savePayment(FarmerPaymentService $paymentService): void
    {
        $this->validate([
            'farmer_id' => 'required|exists:farmers,id',
            'amount' => 'required|numeric|min:1',
            'method' => 'required|in:cash,bank,cheque,other',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $paymentService->recordPayment([
                'farmer_id' => $this->farmer_id,
                'amount' => $this->amount,
                'method' => $this->method,
                'reference' => $this->reference,
                'notes' => $this->notes,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'Farmer payment recorded.');
            $this->closeModal();
        } catch (\Exception $e) {
            $this->addError('amount', $e->getMessage());
        }
    }

    public function render()
    {
        $query = FarmerPayment::with(['farmer'])->latest('paid_at');

        if ($this->search) {
            $query->whereHas('farmer', fn($q) => $q->where('name', 'like', '%' . trim($this->search) . '%'));
        }

        if ($this->selectedFarmerId) {
            $query->where('farmer_id', $this->selectedFarmerId);
        }

        $payments = $query->paginate(15);
        $allFarmers = Farmer::where('is_active', true)->orderBy('name')->get();

        return view('livewire.farmers.farmer-payments', compact('payments', 'allFarmers'))->layout('layouts.app');
    }
}

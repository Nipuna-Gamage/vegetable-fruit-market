<?php

namespace App\Livewire\Farmers;

use App\Models\DailyCashClosing;
use App\Models\Farmer;
use App\Models\FarmerPayment;
use App\Services\FarmerPaymentService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;
use Livewire\WithPagination;

class FarmerPayments extends Component
{
    use WithPagination;

    public string $search = '';
    public ?int $selectedFarmerId = null;

    public bool $showPaymentModal = false;
    public ?int $farmer_id = null;
    public string $amount = '0.00';
    public string $method = 'cash';
    public bool $is_advance = false;
    public string $reference = '';
    public string $notes = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);
    }

    public function openModal(?int $farmerId = null): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);
        $this->farmer_id = $farmerId;
        $this->amount = '0.00';
        $this->method = 'cash';
        $this->is_advance = false;
        $this->reference = '';
        $this->notes = '';

        if ($farmerId) {
            $farmer = Farmer::find($farmerId);
            if ($farmer) {
                $this->amount = Decimal::max('0.00', $farmer->balance, 2);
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
                $this->amount = Decimal::max('0.00', $farmer->balance, 2);
            }
        }
    }

    public function savePayment(FarmerPaymentService $paymentService): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);

        $this->validate([
            'farmer_id' => 'required|exists:farmers,id',
            'amount' => 'required|numeric|min:0.01',
            'method' => 'required|in:cash,bank,cheque',
            'is_advance' => 'boolean',
            'reference' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        try {
            $paymentService->recordPayment([
                'farmer_id' => $this->farmer_id,
                'amount' => $this->amount,
                'method' => $this->method,
                'is_advance' => $this->is_advance,
                'reference' => $this->reference,
                'notes' => $this->notes,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'Farmer payment recorded.');
            $this->closeModal();
        } catch (ValidationException $e) {
            if (array_key_exists('closing_date', $e->errors())) {
                $todayStr = now()->toDateString();
                $this->addError('method', "අද දින ({$todayStr}) දෛනික මුදල් පියවීම අවසන් කර ඇති බැවින් Cash මගින් ගෙවිය නොහැක. බැංකු (Bank) හෝ චෙක්පත් (Cheque) තෝරන්න.");
            } else {
                $this->addError('amount', $e->getMessage());
            }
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
        $todayCashClosed = DailyCashClosing::whereDate('closing_date', now()->toDateString())->exists();

        return view('livewire.farmers.farmer-payments', compact('payments', 'allFarmers', 'todayCashClosed'))->layout('layouts.app');
    }
}

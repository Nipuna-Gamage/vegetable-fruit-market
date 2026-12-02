<?php

namespace App\Livewire\Customers;

use App\Models\Customer;
use App\Models\CustomerAccountEntry;
use App\Services\CustomerPaymentService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CustomerLedger extends Component
{
    public Customer $customer;

    public bool $showPaymentModal = false;
    public string $paymentAmount = '0.00';
    public string $paymentMethod = 'cash';
    public string $paymentReference = '';
    public string $paymentNotes = '';

    public function mount(Customer $customer): void
    {
        abort_unless(Auth::user()?->can('view customers'), 403);
        $this->customer = $customer->load(['ledgerEntries', 'sales']);
    }

    public function openPaymentModal(): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);
        $this->paymentAmount = Decimal::max('0.00', $this->customer->balance, 2);
        $this->paymentMethod = 'cash';
        $this->paymentReference = '';
        $this->paymentNotes = '';
        $this->showPaymentModal = true;
    }

    public function closePaymentModal(): void
    {
        $this->showPaymentModal = false;
    }

    public function submitPayment(CustomerPaymentService $paymentService): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);

        $this->validate([
            'paymentAmount' => 'required|numeric|min:0.01',
            'paymentMethod' => 'required|in:cash,bank,card,cheque,other',
            'paymentReference' => 'nullable|string|max:100',
            'paymentNotes' => 'nullable|string|max:500',
        ]);

        try {
            $paymentService->recordPayment([
                'customer_id' => $this->customer->id,
                'amount' => $this->paymentAmount,
                'method' => $this->paymentMethod,
                'reference' => $this->paymentReference,
                'notes' => $this->paymentNotes,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'Customer payment recorded successfully.');
            $this->closePaymentModal();
            $this->customer->refresh();
        } catch (\Exception $e) {
            $this->addError('paymentAmount', $e->getMessage());
        }
    }

    public function render()
    {
        $ledger = CustomerAccountEntry::where('customer_id', $this->customer->id)
            ->latest('entry_date')
            ->latest('id')
            ->get();

        $sales = $this->customer->sales()->latest('sold_at')->take(20)->get();

        return view('livewire.customers.customer-ledger', compact('ledger', 'sales'))->layout('layouts.app');
    }
}

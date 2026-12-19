<?php

namespace App\Livewire\Customers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class CustomerList extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = 'all';
    public string $typeFilter = 'all';

    public bool $showModal = false;
    public ?int $editingCustomerId = null;
    public string $name = '';
    public string $customer_type = 'wholesale';
    public string $phone = '';
    public string $address = '';
    public string $nic_or_br = '';
    public string $credit_limit = '0.00';
    public string $notes = '';
    public bool $is_active = true;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('view customers'), 403);
    }

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:150',
            'customer_type' => 'required|in:wholesale,retail',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:300',
            'nic_or_br' => 'nullable|string|max:50',
            'credit_limit' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ];
    }

    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);
        $this->reset(['editingCustomerId', 'name', 'phone', 'address', 'nic_or_br', 'notes']);
        $this->customer_type = 'wholesale';
        $this->credit_limit = '0.00';
        $this->is_active = true;
        $this->showModal = true;
    }

    public function openEditModal(int $id): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);
        $customer = Customer::findOrFail($id);
        $this->editingCustomerId = $customer->id;
        $this->name = $customer->name;
        $this->customer_type = $customer->customer_type ?? 'retail';
        $this->phone = $customer->phone ?? '';
        $this->address = $customer->address ?? '';
        $this->nic_or_br = $customer->nic_or_br ?? '';
        $this->credit_limit = Decimal::money($customer->credit_limit);
        $this->notes = $customer->notes ?? '';
        $this->is_active = (bool) $customer->is_active;
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset(['editingCustomerId', 'name', 'phone', 'address', 'nic_or_br', 'notes']);
        $this->customer_type = 'wholesale';
        $this->credit_limit = '0.00';
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);
        $data = $this->validate();
        $data['credit_limit'] = Decimal::money($data['credit_limit']);

        $msg = DB::transaction(function () use ($data) {
            if ($this->editingCustomerId) {
                $customer = Customer::query()->lockForUpdate()->findOrFail($this->editingCustomerId);
                $customer->update($data);
                $action = 'customer.updated';
                $msg = 'Customer updated successfully.';
            } else {
                $customer = Customer::create($data);
                $action = 'customer.created';
                $msg = 'Customer created successfully.';
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => Customer::class,
                'subject_id' => $customer->id,
                'description' => "Customer {$customer->name} saved",
                'created_at' => now(),
            ]);

            return $msg;
        });

        session()->flash('success', $msg);
        $this->closeModal();
    }

    public function render()
    {
        $query = Customer::with('ledgerEntries')->latest();

        if ($this->search) {
            $term = '%' . trim($this->search) . '%';
            $query->where(fn ($q) => $q
                ->where('name', 'like', $term)
                ->orWhere('phone', 'like', $term)
                ->orWhere('nic_or_br', 'like', $term));
        }

        if ($this->status === 'active') {
            $query->where('is_active', true);
        } elseif ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        if (in_array($this->typeFilter, ['wholesale', 'retail'], true)) {
            $query->where('customer_type', $this->typeFilter);
        }

        $customers = $query->paginate(12);

        return view('livewire.customers.customer-list', compact('customers'))->layout('layouts.app');
    }
}

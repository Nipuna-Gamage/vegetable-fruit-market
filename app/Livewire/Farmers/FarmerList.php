<?php

namespace App\Livewire\Farmers;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\Product;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class FarmerList extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = 'all';
    public string $supplierTypeFilter = 'all';
    public string $productFilter = '';

    public bool $showModal = false;
    public ?int $editingFarmerId = null;
    public string $name = '';
    public string $supplier_type = 'farmer';
    public string $phone = '';
    public string $address = '';
    public string $nic = '';
    public string $notes = '';
    public bool $is_active = true;
    public array $selectedProductIds = [];
    public string $productSearch = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function updatingStatus(): void
    {
        $this->resetPage();
    }

    public function updatingSupplierTypeFilter(): void
    {
        $this->resetPage();
    }

    public function updatingProductFilter(): void
    {
        $this->resetPage();
    }

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:2|max:150',
            'supplier_type' => 'required|in:farmer,trader',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:300',
            'nic' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'is_active' => 'boolean',
            'selectedProductIds' => 'array',
            'selectedProductIds.*' => 'integer|exists:products,id',
        ];
    }

    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $this->reset(['editingFarmerId', 'name', 'phone', 'address', 'nic', 'notes', 'selectedProductIds', 'productSearch']);
        $this->supplier_type = 'farmer';
        $this->is_active = true;
        $this->resetErrorBag();
        $this->showModal = true;
    }

    public function openEditModal(int $farmerId): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $farmer = Farmer::with('suppliedProducts:id')->findOrFail($farmerId);
        $this->editingFarmerId = $farmer->id;
        $this->name = $farmer->name;
        $this->supplier_type = in_array($farmer->supplier_type, ['farmer', 'trader'], true) ? $farmer->supplier_type : 'farmer';
        $this->phone = $farmer->phone ?? '';
        $this->address = $farmer->address ?? '';
        $this->nic = $farmer->nic ?? '';
        $this->notes = $farmer->notes ?? '';
        $this->is_active = (bool) $farmer->is_active;
        $this->selectedProductIds = $farmer->suppliedProducts->pluck('id')->map(fn ($id) => (int) $id)->all();
        $this->productSearch = '';
        $this->resetErrorBag();
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset(['editingFarmerId', 'name', 'phone', 'address', 'nic', 'notes', 'selectedProductIds', 'productSearch']);
        $this->supplier_type = 'farmer';
    }

    public function toggleStatus(int $farmerId): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);

        $farmer = DB::transaction(function () use ($farmerId) {
            $f = Farmer::query()->lockForUpdate()->findOrFail($farmerId);
            $f->is_active = !$f->is_active;
            $f->save();

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $f->is_active ? 'farmer.activated' : 'farmer.deactivated',
                'subject_type' => Farmer::class,
                'subject_id' => $f->id,
                'description' => "Supplier {$f->name} marked " . ($f->is_active ? 'active' : 'inactive'),
                'created_at' => now(),
            ]);

            return $f;
        });

        session()->flash('success', $farmer->is_active
            ? "{$farmer->name} සක්‍රීය කරන ලදි."
            : "{$farmer->name} අක්‍රීය කරන ලදි.");
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $data = $this->validate();

        $productIds = collect($data['selectedProductIds'] ?? [])
            ->map(fn ($id) => (int) $id)
            ->filter(fn ($id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $payload = [
            'name' => trim($data['name']),
            'supplier_type' => $data['supplier_type'],
            'phone' => trim((string) ($data['phone'] ?? '')) ?: null,
            'address' => trim((string) ($data['address'] ?? '')) ?: null,
            'nic' => trim((string) ($data['nic'] ?? '')) ?: null,
            'notes' => trim((string) ($data['notes'] ?? '')) ?: null,
            'is_active' => (bool) $data['is_active'],
        ];

        $msg = DB::transaction(function () use ($payload, $productIds) {
            if ($this->editingFarmerId) {
                $farmer = Farmer::query()->lockForUpdate()->findOrFail($this->editingFarmerId);
                $farmer->update($payload);
                $action = 'farmer.updated';
                $msg = 'සැපයුම්කරුගේ තොරතුරු යාවත්කාලීන කරන ලදි.';
            } else {
                $farmer = Farmer::create($payload);
                $action = 'farmer.created';
                $msg = 'නව සැපයුම්කරු සාර්ථකව ලියාපදිංචි කරන ලදි.';
            }

            $farmer->suppliedProducts()->sync($productIds);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => Farmer::class,
                'subject_id' => $farmer->id,
                'description' => "Supplier {$farmer->name} ({$farmer->supplier_type}) saved with " . count($productIds) . " supplied products",
                'created_at' => now(),
            ]);

            return $msg;
        });

        session()->flash('success', $msg);
        $this->closeModal();
    }

    public function render()
    {
        $query = Farmer::withCount(['payments', 'suppliedProducts'])
            ->withSum([
                'saleItems as pending_sales_sum' => fn ($q) => $q
                    ->where('settlement_status', 'open')
                    ->whereHas('sale', fn ($sq) => $sq->where('status', 'completed')),
            ], 'line_total')
            ->with(['ledgerEntries', 'suppliedProducts:id,name'])
            ->latest();

        if ($this->search) {
            $term = '%' . trim($this->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                  ->orWhere('phone', 'like', $term)
                  ->orWhere('nic', 'like', $term)
                  ->orWhereHas('suppliedProducts', fn ($pq) => $pq->where('name', 'like', $term));
            });
        }

        if ($this->status === 'active') {
            $query->where('is_active', true);
        } elseif ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        if (in_array($this->supplierTypeFilter, ['farmer', 'trader'], true)) {
            $query->where('supplier_type', $this->supplierTypeFilter);
        }

        if ($this->productFilter !== '' && is_numeric($this->productFilter)) {
            $pid = (int) $this->productFilter;
            $query->whereHas('suppliedProducts', fn ($pq) => $pq->where('products.id', $pid));
        }

        $farmers = $query->paginate(12);

        $allProducts = Product::where('is_active', true)
            ->with(['category:id,name', 'unit:id,symbol'])
            ->orderBy('name')
            ->get();

        $modalProducts = $allProducts;
        if (trim($this->productSearch) !== '') {
            $needle = mb_strtolower(trim($this->productSearch));
            $modalProducts = $allProducts->filter(fn ($p) => str_contains(mb_strtolower($p->name), $needle));
        }

        return view('livewire.farmers.farmer-list', compact('farmers', 'allProducts', 'modalProducts'))
            ->layout('layouts.app');
    }
}

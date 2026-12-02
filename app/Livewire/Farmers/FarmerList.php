<?php

namespace App\Livewire\Farmers;

use App\Models\AuditLog;
use App\Models\Farmer;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class FarmerList extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = 'all';

    public bool $showModal = false;
    public ?int $editingFarmerId = null;
    public string $name = '';
    public string $phone = '';
    public string $address = '';
    public string $nic = '';
    public string $notes = '';
    public bool $is_active = true;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
    }

    protected function rules(): array
    {
        return [
            'name' => 'required|string|min:3|max:150',
            'phone' => 'nullable|string|max:30',
            'address' => 'nullable|string|max:300',
            'nic' => 'nullable|string|max:50',
            'notes' => 'nullable|string|max:500',
            'is_active' => 'boolean',
        ];
    }

    public function openCreateModal(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $this->reset(['editingFarmerId', 'name', 'phone', 'address', 'nic', 'notes']);
        $this->is_active = true;
        $this->showModal = true;
    }

    public function openEditModal(int $farmerId): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $farmer = Farmer::findOrFail($farmerId);
        $this->editingFarmerId = $farmer->id;
        $this->name = $farmer->name;
        $this->phone = $farmer->phone ?? '';
        $this->address = $farmer->address ?? '';
        $this->nic = $farmer->nic ?? '';
        $this->notes = $farmer->notes ?? '';
        $this->is_active = (bool) $farmer->is_active;
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
        $this->reset(['editingFarmerId', 'name', 'phone', 'address', 'nic', 'notes']);
    }

    public function save(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $data = $this->validate();

        $msg = DB::transaction(function () use ($data) {
            if ($this->editingFarmerId) {
                $farmer = Farmer::query()->lockForUpdate()->findOrFail($this->editingFarmerId);
                $farmer->update($data);
                $action = 'farmer.updated';
                $msg = 'Farmer updated successfully.';
            } else {
                $farmer = Farmer::create($data);
                $action = 'farmer.created';
                $msg = 'Farmer added successfully.';
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => $action,
                'subject_type' => Farmer::class,
                'subject_id' => $farmer->id,
                'description' => "Farmer {$farmer->name} saved",
                'created_at' => now(),
            ]);

            return $msg;
        });

        session()->flash('success', $msg);
        $this->closeModal();
    }

    public function render()
    {
        $query = Farmer::withCount(['batches', 'payments'])
            ->with(['ledgerEntries'])
            ->latest();

        if ($this->search) {
            $query->where(function ($q) {
                $q->where('name', 'like', '%' . trim($this->search) . '%')
                  ->orWhere('phone', 'like', '%' . trim($this->search) . '%')
                  ->orWhere('nic', 'like', '%' . trim($this->search) . '%');
            });
        }

        if ($this->status === 'active') {
            $query->where('is_active', true);
        } elseif ($this->status === 'inactive') {
            $query->where('is_active', false);
        }

        $farmers = $query->paginate(12);

        return view('livewire.farmers.farmer-list', compact('farmers'))->layout('layouts.app');
    }
}

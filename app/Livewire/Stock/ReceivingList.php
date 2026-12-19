<?php

namespace App\Livewire\Stock;

use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class ReceivingList extends Component
{
    use WithPagination;

    public string $search = '';
    public string $purchaseType = 'all';
    public ?int $selectedGrnId = null;
    public ?StockReceiving $selectedGrn = null;
    public bool $showDetailsModal = false;

    public bool $showSlipModal = false;
    public ?StockReceivingItem $slipBatch = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
    }

    public function viewDetails(int $id): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->selectedGrnId = $id;
        $this->selectedGrn = StockReceiving::with(['items.farmer', 'items.product.unit'])->find($id);
        $this->showDetailsModal = true;
    }

    public function closeModal(): void
    {
        $this->showDetailsModal = false;
        $this->selectedGrn = null;
    }

    public function openSlipModal(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->slipBatch = StockReceivingItem::with(['farmer', 'product.unit', 'receiving', 'settledBy', 'saleItems.sale'])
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
        $query = StockReceiving::with(['items.farmer', 'items.product.unit'])
            ->latest('received_at');

        if ($this->search) {
            $term = '%' . trim($this->search) . '%';
            $query->where(fn ($q) => $q->where('reference_no', 'like', $term)->orWhere('notes', 'like', $term));
        }

        if ($this->purchaseType !== 'all') {
            $query->where('purchase_type', $this->purchaseType);
        }

        $receivings = $query->paginate(15);

        return view('livewire.stock.receiving-list', compact('receivings'))->layout('layouts.app');
    }
}

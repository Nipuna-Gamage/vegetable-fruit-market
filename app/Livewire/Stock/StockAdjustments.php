<?php

namespace App\Livewire\Stock;

use App\Models\StockAdjustment;
use App\Models\StockReceivingItem;
use App\Services\StockService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class StockAdjustments extends Component
{
    use WithPagination;

    public bool $showModal = false;
    public ?int $batch_id = null;
    public string $type = 'damaged';
    public string $quantity = '1.000';
    public string $reason = '';
    public string $batchSearch = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
    }

    public function openModal(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->reset(['batch_id', 'reason', 'batchSearch']);
        $this->type = 'damaged';
        $this->quantity = '1.000';
        $this->showModal = true;
    }

    public function closeModal(): void
    {
        $this->showModal = false;
    }

    public function selectBatch(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->batch_id = $batchId;
    }

    public function saveAdjustment(StockService $stockService): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);

        $this->validate([
            'batch_id' => 'required|exists:stock_receiving_items,id',
            'type' => 'required|in:damaged,returned',
            'quantity' => 'required|numeric|min:0.001',
            'reason' => 'required|string|min:4|max:500',
        ]);

        try {
            $stockService->adjust($this->batch_id, $this->type, $this->quantity, $this->reason, Auth::id());
            session()->flash('success', 'Stock adjustment recorded successfully.');
            $this->closeModal();
        } catch (\Exception $e) {
            $this->addError('quantity', $e->getMessage());
        }
    }

    public function render()
    {
        $adjustments = StockAdjustment::with(['batch.farmer', 'batch.product.unit'])
            ->latest('adjusted_at')
            ->paginate(15);

        $availableBatches = StockReceivingItem::with(['product.unit', 'farmer'])
            ->whereRaw('(quantity_received - quantity_sold - quantity_damaged - quantity_returned) > 0')
            ->when($this->batchSearch, function ($q) {
                $term = '%' . trim($this->batchSearch) . '%';
                $q->where(fn ($sub) => $sub
                    ->whereHas('product', fn ($p) => $p->where('name', 'like', $term))
                    ->orWhereHas('farmer', fn ($f) => $f->where('name', 'like', $term)));
            })
            ->latest()
            ->take(15)
            ->get();

        $selectedBatch = $this->batch_id ? StockReceivingItem::with(['product.unit', 'farmer'])->find($this->batch_id) : null;

        return view('livewire.stock.stock-adjustments', compact('adjustments', 'availableBatches', 'selectedBatch'))->layout('layouts.app');
    }
}

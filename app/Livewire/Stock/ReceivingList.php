<?php

namespace App\Livewire\Stock;

use App\Models\StockReceiving;
use Livewire\Component;
use Livewire\WithPagination;

class ReceivingList extends Component
{
    use WithPagination;

    public string $search = '';
    public ?int $selectedGrnId = null;
    public ?StockReceiving $selectedGrn = null;
    public bool $showDetailsModal = false;

    public function viewDetails(int $id): void
    {
        $this->selectedGrnId = $id;
        $this->selectedGrn = StockReceiving::with(['items.farmer', 'items.product.unit'])->find($id);
        $this->showDetailsModal = true;
    }

    public function closeModal(): void
    {
        $this->showDetailsModal = false;
        $this->selectedGrn = null;
    }

    public function render()
    {
        $query = StockReceiving::with(['items.farmer', 'items.product.unit'])
            ->latest('received_at');

        if ($this->search) {
            $query->where('reference_no', 'like', '%' . trim($this->search) . '%')
                  ->orWhere('notes', 'like', '%' . trim($this->search) . '%');
        }

        $receivings = $query->paginate(15);

        return view('livewire.stock.receiving-list', compact('receivings'))->layout('layouts.app');
    }
}

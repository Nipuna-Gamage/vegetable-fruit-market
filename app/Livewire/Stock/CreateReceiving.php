<?php

namespace App\Livewire\Stock;

use App\Models\Farmer;
use App\Models\Product;
use App\Services\StockService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CreateReceiving extends Component
{
    public string $reference_no = '';
    public string $received_at = '';
    public string $notes = '';

    public array $items = [];

    public function mount(): void
    {
        $this->reference_no = 'GRN-' . now()->format('ymd-His');
        $this->received_at = now()->format('Y-m-d\TH:i');

        // Add 1 default empty item line
        $this->addItemLine();
    }

    public function addItemLine(): void
    {
        $firstFarmer = Farmer::where('is_active', true)->first()?->id;
        $firstProduct = Product::where('is_active', true)->first()?->id;

        $this->items[] = [
            'farmer_id' => $firstFarmer,
            'product_id' => $firstProduct,
            'quantity_received' => 10,
            'buying_price' => 100,
            'selling_price' => 140,
        ];
    }

    public function removeItemLine(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function getTotalCostProperty(): float
    {
        return round(array_sum(array_map(fn($i) => (float)$i['quantity_received'] * (float)$i['buying_price'], $this->items)), 2);
    }

    public function getTotalRetailProperty(): float
    {
        return round(array_sum(array_map(fn($i) => (float)$i['quantity_received'] * (float)$i['selling_price'], $this->items)), 2);
    }

    public function saveReceiving(StockService $stockService)
    {
        $this->validate([
            'reference_no' => 'required|string|max:50|unique:stock_receivings,reference_no',
            'received_at' => 'required|date',
            'notes' => 'nullable|string|max:500',
            'items' => 'required|array|min:1',
            'items.*.farmer_id' => 'required|exists:farmers,id',
            'items.*.product_id' => 'required|exists:products,id',
            'items.*.quantity_received' => 'required|numeric|min:0.001',
            'items.*.buying_price' => 'required|numeric|min:0.01',
            'items.*.selling_price' => 'required|numeric|min:0.01',
        ]);

        try {
            $grn = $stockService->receive([
                'reference_no' => $this->reference_no,
                'received_at' => $this->received_at,
                'notes' => $this->notes,
                'items' => $this->items,
            ], Auth::id());

            session()->flash('success', "Goods Receiving Note {$grn->reference_no} recorded successfully with " . count($this->items) . " batches.");
            return redirect()->route('stock.receivings');
        } catch (\Exception $e) {
            $this->addError('items', $e->getMessage());
        }
    }

    public function render()
    {
        $farmers = Farmer::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->with('unit')->orderBy('name')->get();

        return view('livewire.stock.create-receiving', compact('farmers', 'products'))->layout('layouts.app');
    }
}

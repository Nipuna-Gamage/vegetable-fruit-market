<?php

namespace App\Livewire\Stock;

use App\Models\Farmer;
use App\Models\Product;
use App\Services\StockService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CreateReceiving extends Component
{
    public string $reference_no = '';
    public string $received_at = '';
    public string $notes = '';
    public string $purchase_type = 'credit';
    public string $payment_method = 'cash';
    public string $paid_amount = '0.00';
    public string $payment_reference = '';

    public array $items = [];

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->reference_no = 'GRN-' . now()->format('ymd-His');
        $this->received_at = now()->format('Y-m-d\TH:i');
        if (in_array(request()->query('type'), ['credit', 'partial', 'paid'], true)) {
            $this->purchase_type = request()->query('type');
        }
        $this->addItemLine();
    }

    public function addItemLine(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $firstFarmer = Farmer::where('is_active', true)->first()?->id;
        $firstProduct = Product::where('is_active', true)->first()?->id;

        $this->items[] = [
            'farmer_id' => $firstFarmer,
            'product_id' => $firstProduct,
            'quantity_received' => '10.000',
            'buying_price' => '100.00',
            'selling_price' => '140.00',
        ];
    }

    public function removeItemLine(int $index): void
    {
        unset($this->items[$index]);
        $this->items = array_values($this->items);
    }

    public function getTotalCostProperty(): string
    {
        $sum = Decimal::zero(2);
        foreach ($this->items as $i) {
            $qty = is_numeric($i['quantity_received'] ?? null) ? $i['quantity_received'] : '0';
            $cost = is_numeric($i['buying_price'] ?? null) ? $i['buying_price'] : '0';
            $sum = Decimal::add($sum, Decimal::mul($qty, $cost, 2), 2);
        }
        return $sum;
    }

    public function getTotalRetailProperty(): string
    {
        $sum = Decimal::zero(2);
        foreach ($this->items as $i) {
            $qty = is_numeric($i['quantity_received'] ?? null) ? $i['quantity_received'] : '0';
            $sell = is_numeric($i['selling_price'] ?? null) ? $i['selling_price'] : '0';
            $sum = Decimal::add($sum, Decimal::mul($qty, $sell, 2), 2);
        }
        return $sum;
    }

    public function updatedPurchaseType(string $value): void
    {
        if ($value === 'credit') {
            $this->paid_amount = '0.00';
        } elseif ($value === 'paid') {
            $this->paid_amount = $this->totalCost;
        }
    }

    public function getCreditBalanceProperty(): string
    {
        if ($this->purchase_type === 'paid') {
            return '0.00';
        }
        if ($this->purchase_type === 'credit') {
            return $this->totalCost;
        }
        $paid = is_numeric($this->paid_amount) ? Decimal::money($this->paid_amount) : '0.00';
        return Decimal::max('0.00', Decimal::sub($this->totalCost, $paid, 2), 2);
    }

    public function saveReceiving(StockService $stockService)
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);

        $this->validate([
            'reference_no' => 'required|string|max:50|unique:stock_receivings,reference_no',
            'received_at' => 'required|date',
            'notes' => 'nullable|string|max:500',
            'purchase_type' => 'required|in:credit,partial,paid',
            'payment_method' => 'required|in:cash,bank,cheque,other',
            'paid_amount' => 'required|numeric|min:0',
            'payment_reference' => 'nullable|string|max:100',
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
                'purchase_type' => $this->purchase_type,
                'payment_method' => $this->payment_method,
                'paid_amount' => $this->purchase_type === 'paid' ? $this->totalCost : ($this->purchase_type === 'partial' ? $this->paid_amount : '0.00'),
                'payment_reference' => $this->payment_reference ?: null,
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

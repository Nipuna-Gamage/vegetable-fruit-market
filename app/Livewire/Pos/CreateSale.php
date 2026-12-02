<?php

namespace App\Livewire\Pos;

use App\Models\Product;
use App\Models\Sale;
use App\Models\StockReceivingItem;
use App\Services\SalesService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CreateSale extends Component
{
    public string $search = '';
    public array $cart = [];
    public float $discount = 0.0;
    public float $paidAmount = 0.0;
    public string $paymentMethod = 'cash';
    public string $paymentReference = '';

    public ?Sale $lastCompletedSale = null;
    public float $lastTenderedAmount = 0.0;
    public float $lastChangeAmount = 0.0;
    public bool $showReceiptModal = false;

    public function addBatch(int $batchId): void
    {
        $batch = StockReceivingItem::with(['product.unit', 'farmer'])->findOrFail($batchId);
        $available = (float) $batch->remaining_quantity;

        if ($available <= 0) {
            $this->addError('cart', "Batch #{$batch->id} is out of stock.");
            return;
        }

        $key = (string) $batch->id;
        if (isset($this->cart[$key])) {
            $currentQty = (float) $this->cart[$key]['quantity'];
            if ($currentQty + 1 <= $available) {
                $this->cart[$key]['quantity'] = $currentQty + 1;
            } else {
                $this->addError('cart', "Cannot add more. Available in batch #{$batch->id} is {$available}.");
            }
        } else {
            $this->cart[$key] = [
                'batch_id' => $batch->id,
                'product' => $batch->product->name,
                'unit' => $batch->product->unit->symbol ?? '',
                'farmer' => $batch->farmer->name,
                'available' => $available,
                'quantity' => 1,
                'unit_price' => (float) $batch->selling_price,
            ];
        }

        $this->updatePaidAmount();
    }

    public function removeBatch(string $key): void
    {
        unset($this->cart[$key]);
        $this->updatePaidAmount();
    }

    public function updatePaidAmount(): void
    {
        $this->paidAmount = $this->total;
    }

    public function getSubtotalProperty(): float
    {
        return round(array_sum(array_map(fn($i) => (float)$i['quantity'] * (float)$i['unit_price'], $this->cart)), 2);
    }

    public function getTotalProperty(): float
    {
        return max(0, round($this->subtotal - $this->discount, 2));
    }

    public function getChangeAmountProperty(): float
    {
        return max(0, round($this->paidAmount - $this->total, 2));
    }

    public function closeReceiptModal(): void
    {
        $this->showReceiptModal = false;
        $this->lastCompletedSale = null;
        $this->lastTenderedAmount = 0.0;
        $this->lastChangeAmount = 0.0;
    }

    public function checkout(SalesService $salesService): void
    {
        $this->validate([
            'cart' => 'required|array|min:1',
            'discount' => 'numeric|min:0',
            'paidAmount' => 'numeric|min:0',
            'paymentMethod' => 'required|in:cash,card,bank,other',
        ]);

        if ($this->discount > $this->subtotal) {
            $this->addError('discount', 'Discount cannot exceed invoice subtotal.');
            return;
        }

        // Validate each item quantity against available stock
        foreach ($this->cart as $line) {
            $batch = StockReceivingItem::find($line['batch_id']);
            if (!$batch || (float)$line['quantity'] <= 0 || (float)$line['quantity'] > (float)$batch->remaining_quantity) {
                $this->addError('cart', "Batch #{$line['batch_id']} ({$line['product']}) does not have {$line['quantity']} available.");
                return;
            }
        }

        $items = array_map(fn($i) => [
            'batch_id' => $i['batch_id'],
            'quantity' => (float)$i['quantity'],
            'unit_price' => (float)$i['unit_price'],
        ], array_values($this->cart));

        $actualPaid = min($this->paidAmount, $this->total);

        try {
            $sale = $salesService->checkout([
                'items' => $items,
                'discount' => $this->discount,
                'paid_amount' => $actualPaid,
                'payment_method' => $this->paymentMethod,
                'reference' => $this->paymentReference,
            ], Auth::id() ?? 1);

            $tendered = (float) $this->paidAmount;
            $change = max(0, round($tendered - $sale->total, 2));

            $this->lastCompletedSale = $sale;
            $this->lastTenderedAmount = $tendered;
            $this->lastChangeAmount = $change;
            $this->showReceiptModal = true;
            session()->flash('success', 'Sale completed: ' . $sale->invoice_no);
            $this->reset(['cart', 'discount', 'paidAmount', 'paymentReference']);
        } catch (\Exception $e) {
            $this->addError('cart', $e->getMessage());
        }
    }

    public function render()
    {
        $products = Product::query()
            ->where('is_active', true)
            ->when($this->search, fn($q) => $q->where('name', 'like', '%' . $this->search . '%')->orWhere('sku', 'like', '%' . $this->search . '%'))
            ->with(['unit', 'batches' => fn($q) => $q->with('farmer')->latest()->limit(30)])
            ->limit(30)
            ->get();

        return view('livewire.pos.create-sale', compact('products'))->layout('layouts.app');
    }
}

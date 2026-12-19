<?php

namespace App\Livewire\Stock;

use App\Models\AuditLog;
use App\Models\Farmer;
use App\Models\Product;
use App\Services\StockService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class CreateReceiving extends Component
{
    public string $reference_no = '';
    public string $received_at = '';
    public string $notes = '';
    public string $intake_mode = 'weighed';
    public string $purchase_type = 'credit';
    public string $payment_method = 'cash';
    public string $paid_amount = '0.00';
    public string $payment_reference = '';

    public array $items = [];

    public bool $showQuickFarmerModal = false;
    public int $quickFarmerLineIndex = 0;
    public string $newFarmerName = '';
    public string $newFarmerPhone = '';
    public string $newFarmerAddress = '';
    public string $newFarmerNic = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->reference_no = 'GRN-' . now()->format('ymd-His');
        $this->received_at = now()->format('Y-m-d\TH:i');
        if (request()->query('mode') === 'unweighed') {
            $this->intake_mode = 'unweighed';
            $this->purchase_type = 'consignment';
            $this->paid_amount = '0.00';
        } elseif (in_array(request()->query('type'), ['credit', 'partial', 'paid'], true)) {
            $this->purchase_type = request()->query('type');
        }
        $this->addItemLine();
    }

    public function updatedIntakeMode(string $value): void
    {
        if ($value === 'unweighed') {
            $this->purchase_type = 'consignment';
            $this->paid_amount = '0.00';
        } elseif ($this->purchase_type === 'consignment') {
            $this->purchase_type = 'credit';
        }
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
        if ($this->intake_mode === 'unweighed') {
            return '0.00';
        }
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
        if ($this->intake_mode === 'unweighed') {
            return '0.00';
        }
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
        if (in_array($value, ['credit', 'consignment'], true)) {
            $this->paid_amount = '0.00';
        } elseif ($value === 'paid') {
            $this->paid_amount = $this->totalCost;
        }
    }

    public function getCreditBalanceProperty(): string
    {
        if (in_array($this->purchase_type, ['paid', 'consignment'], true)) {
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

        $rules = [
            'reference_no' => 'required|string|max:50|unique:stock_receivings,reference_no',
            'received_at' => 'required|date',
            'notes' => 'nullable|string|max:500',
            'intake_mode' => 'required|in:weighed,unweighed',
            'items' => 'required|array|min:1',
            'items.*.farmer_id' => 'required|exists:farmers,id',
            'items.*.product_id' => 'required|exists:products,id',
        ];

        if ($this->intake_mode === 'unweighed') {
            $rules['items.*.selling_price'] = 'nullable|numeric|min:0';
        } else {
            $rules['purchase_type'] = 'required|in:credit,partial,paid';
            $rules['payment_method'] = 'required|in:cash,bank,cheque';
            $rules['paid_amount'] = 'required|numeric|min:0';
            $rules['payment_reference'] = 'nullable|string|max:100';
            $rules['items.*.quantity_received'] = 'required|numeric|min:0.001';
            $rules['items.*.buying_price'] = 'required|numeric|min:0.01';
            $rules['items.*.selling_price'] = 'required|numeric|min:0.01';
        }

        $this->validate($rules);

        try {
            $itemsPayload = $this->intake_mode === 'unweighed'
                ? collect($this->items)->map(fn ($line) => [
                    'farmer_id' => $line['farmer_id'],
                    'product_id' => $line['product_id'],
                    'intake_mode' => 'unweighed',
                    'selling_price' => is_numeric($line['selling_price'] ?? null) ? $line['selling_price'] : '0.00',
                ])->all()
                : $this->items;

            $grn = $stockService->receive([
                'reference_no' => $this->reference_no,
                'received_at' => $this->received_at,
                'notes' => $this->notes,
                'intake_mode' => $this->intake_mode,
                'purchase_type' => $this->intake_mode === 'unweighed' ? 'consignment' : $this->purchase_type,
                'payment_method' => $this->payment_method,
                'paid_amount' => $this->intake_mode === 'unweighed'
                    ? '0.00'
                    : ($this->purchase_type === 'paid' ? $this->totalCost : ($this->purchase_type === 'partial' ? $this->paid_amount : '0.00')),
                'payment_reference' => $this->payment_reference ?: null,
                'items' => $itemsPayload,
            ], Auth::id());

            session()->flash('success', "Goods Receiving Note {$grn->reference_no} recorded successfully with " . count($this->items) . " batches.");
            return redirect()->route($this->intake_mode === 'unweighed' ? 'stock.consignments' : 'stock.receivings');
        } catch (\Exception $e) {
            $this->addError('items', $e->getMessage());
        }
    }

    public function openQuickFarmerModal(int $lineIndex = 0): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);
        $this->quickFarmerLineIndex = $lineIndex;
        $this->reset(['newFarmerName', 'newFarmerPhone', 'newFarmerAddress', 'newFarmerNic']);
        $this->resetValidation(['newFarmerName', 'newFarmerPhone', 'newFarmerAddress', 'newFarmerNic']);
        $this->showQuickFarmerModal = true;
    }

    public function closeQuickFarmerModal(): void
    {
        $this->showQuickFarmerModal = false;
    }

    public function saveQuickFarmer(): void
    {
        abort_unless(Auth::user()?->can('manage farmers'), 403);

        $validated = $this->validate([
            'newFarmerName' => 'required|string|min:2|max:150',
            'newFarmerPhone' => 'nullable|string|max:30',
            'newFarmerAddress' => 'nullable|string|max:300',
            'newFarmerNic' => 'nullable|string|max:50',
        ]);

        $farmer = DB::transaction(function () use ($validated) {
            $f = Farmer::create([
                'name' => trim($validated['newFarmerName']),
                'phone' => $validated['newFarmerPhone'] ?: null,
                'address' => $validated['newFarmerAddress'] ?: null,
                'nic' => $validated['newFarmerNic'] ?: null,
                'is_active' => true,
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'farmer.created',
                'subject_type' => Farmer::class,
                'subject_id' => $f->id,
                'description' => "Vendor/Farmer {$f->name} quick-added from GRN intake",
                'created_at' => now(),
            ]);

            return $f;
        });

        if (isset($this->items[$this->quickFarmerLineIndex])) {
            $this->items[$this->quickFarmerLineIndex]['farmer_id'] = $farmer->id;
        }
        $this->showQuickFarmerModal = false;
    }

    public function render()
    {
        $farmers = Farmer::where('is_active', true)->orderBy('name')->get();
        $products = Product::where('is_active', true)->with('unit')->orderBy('name')->get();

        return view('livewire.stock.create-receiving', compact('farmers', 'products'))->layout('layouts.app');
    }
}

<?php

namespace App\Livewire\Pos;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\SalesService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class CreateSale extends Component
{
    public string $search = '';
    public ?int $selectedCategoryId = null;
    public string $farmerSearch = '';
    public ?int $selectedProductId = null;
    public ?int $selectedFarmerId = null;
    public string $entryQuantity = '1.000';
    public string $entryUnitPrice = '0.00';
    /** @var array<int, int> */
    public array $recentProductIds = [];

    public array $cart = [];
    public ?int $customerId = null;
    public string $discount = '0.00';
    public string $paidAmount = '0.00';
    public string $paymentMethod = 'cash';
    public string $downPaymentMethod = 'cash';
    public string $paymentReference = '';

    public ?Sale $lastCompletedSale = null;
    public string $lastTenderedAmount = '0.00';
    public string $lastChangeAmount = '0.00';
    public bool $showReceiptModal = false;

    public bool $showQuickCustomerModal = false;
    public string $newCustomerName = '';
    public string $newCustomerType = 'wholesale';
    public string $newCustomerPhone = '';
    public string $newCustomerAddress = '';
    public string $newCustomerCreditLimit = '0.00';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403, 'Unauthorized to access POS.');
        $this->recentProductIds = array_values(array_map('intval', (array) session('pos_recent_product_ids', [])));
        if (request()->query('mode') === 'credit') {
            $this->paymentMethod = 'credit';
            $this->paidAmount = '0.00';
        }
    }

    public function clearSearch(): void
    {
        $this->search = '';
        $this->dispatch('pos-focus-search');
    }

    public function selectCategory(?int $categoryId): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->selectedCategoryId = $this->selectedCategoryId === $categoryId ? null : $categoryId;
    }

    public function selectProduct(int $productId): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);

        $product = Product::where('is_active', true)->findOrFail($productId);
        $this->selectedProductId = $product->id;
        $this->selectedFarmerId = null;
        $this->farmerSearch = '';
        $this->entryQuantity = '1.000';
        $this->entryUnitPrice = '0.00';
        $this->search = '';

        $recent = array_values(array_filter(
            $this->recentProductIds,
            fn ($id) => (int) $id !== $product->id
        ));
        array_unshift($recent, $product->id);
        $this->recentProductIds = array_slice($recent, 0, 6);
        session(['pos_recent_product_ids' => $this->recentProductIds]);

        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
        $this->dispatch('pos-focus-farmer');
    }

    public function clearSelectedProduct(): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->resetSelection();
        $this->dispatch('pos-focus-search');
    }

    public function selectFarmer(int $farmerId): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);

        if (!$this->selectedProductId) {
            $this->addError('cart', 'පළමුව භාණ්ඩයක් තෝරා ගන්න.');
            return;
        }

        $farmer = Farmer::where('is_active', true)
            ->whereHas('suppliedProducts', fn ($q) => $q->where('products.id', $this->selectedProductId))
            ->find($farmerId);

        if (!$farmer) {
            $this->addError('cart', 'තෝරාගත් සැපයුම්කරු මෙම භාණ්ඩය සඳහා සක්‍රීය නොවේ.');
            return;
        }

        $this->selectedFarmerId = $farmer->id;
        $this->entryQuantity = '1.000';

        $latestPrice = SaleItem::query()
            ->where('farmer_id', $farmer->id)
            ->where('product_id', $this->selectedProductId)
            ->latest('id')
            ->value('unit_price');

        if (!$latestPrice) {
            $latestPrice = SaleItem::query()
                ->where('product_id', $this->selectedProductId)
                ->latest('id')
                ->value('unit_price');
        }

        $this->entryUnitPrice = $latestPrice ? Decimal::money($latestPrice) : '0.00';
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
        $this->dispatch('pos-focus-qty');
    }

    public function clearSelectedFarmer(): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->selectedFarmerId = null;
        $this->entryQuantity = '1.000';
        $this->entryUnitPrice = '0.00';
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
        $this->dispatch('pos-focus-farmer');
    }

    public function setQuickQuantity(string $qty): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->entryQuantity = Decimal::qty($qty);
        $this->dispatch('pos-focus-qty');
    }

    public function setQuickCash(string $amount): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->paidAmount = $amount === 'exact' ? $this->total : Decimal::money($amount);
    }

    public function addEntryToCart(): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);

        if (!$this->selectedProductId || !$this->selectedFarmerId) {
            $this->addError('cart', 'කරුණාකර භාණ්ඩය සහ සැපයුම්කරු තෝරාගන්න.');
            return;
        }

        $product = Product::with('unit')->where('is_active', true)->findOrFail($this->selectedProductId);
        $farmer = Farmer::where('is_active', true)
            ->whereHas('suppliedProducts', fn ($q) => $q->where('products.id', $product->id))
            ->find($this->selectedFarmerId);

        if (!$farmer) {
            $this->addError('cart', 'තෝරාගත් සැපයුම්කරු මෙම භාණ්ඩය සඳහා සක්‍රීය නොවේ.');
            return;
        }

        $qty = is_numeric($this->entryQuantity) ? Decimal::qty($this->entryQuantity) : '0.000';
        if (!Decimal::gt($qty, '0.000', 3)) {
            $this->addError('entryQuantity', 'වලංගු විකුණුම් ප්‍රමාණයක් (0 ට වැඩි) ඇතුළත් කරන්න.');
            return;
        }

        $unitPrice = is_numeric($this->entryUnitPrice) ? Decimal::money($this->entryUnitPrice) : '0.00';
        if (!Decimal::gt($unitPrice, '0.00', 2)) {
            $this->addError('entryUnitPrice', 'වලංගු විකුණුම් මිලක් (Rs > 0) ඇතුළත් කරන්න.');
            return;
        }

        $key = $farmer->id . '_' . $product->id;
        if (isset($this->cart[$key])) {
            $this->cart[$key]['quantity'] = Decimal::add($this->cart[$key]['quantity'], $qty, 3);
            $this->cart[$key]['unit_price'] = $unitPrice;
        } else {
            $this->cart[$key] = [
                'farmer_id' => $farmer->id,
                'product_id' => $product->id,
                'product' => $product->name,
                'unit' => $product->unit->symbol ?? '',
                'farmer' => $farmer->name,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
            ];
        }

        $this->updatePaidAmount();
        $this->resetSelection();
        session()->flash('cart_added', "{$product->name} ({$farmer->name} - {$qty} {$product->unit?->symbol}) බිල්පතට එක් කෙරිණි.");
        $this->dispatch('pos-focus-search');
    }

    public function getEntryLineTotalProperty(): string
    {
        $qty = is_numeric($this->entryQuantity) ? $this->entryQuantity : '0';
        $price = is_numeric($this->entryUnitPrice) ? $this->entryUnitPrice : '0';
        if (!Decimal::gt($qty, '0.000', 3) || !Decimal::gt($price, '0.00', 2)) {
            return '0.00';
        }

        return Decimal::mul($qty, $price, 2);
    }

    protected function resetSelection(): void
    {
        $this->selectedProductId = null;
        $this->selectedFarmerId = null;
        $this->farmerSearch = '';
        $this->entryQuantity = '1.000';
        $this->entryUnitPrice = '0.00';
        $this->search = '';
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
    }

    public function removeLine(string $key): void
    {
        unset($this->cart[$key]);
        $this->updatePaidAmount();
    }

    public function updatedCart(): void
    {
        $this->updatePaidAmount();
    }

    public function updatedDiscount(): void
    {
        $this->updatePaidAmount();
    }

    public function updatedPaymentMethod(string $value): void
    {
        if ($value === 'credit') {
            $this->paidAmount = '0.00';
        } elseif (Decimal::eq(is_numeric($this->paidAmount) ? $this->paidAmount : '0', '0.00', 2) && Decimal::gt($this->total, '0.00', 2)) {
            $this->paidAmount = $this->total;
        }
    }

    public function updatePaidAmount(): void
    {
        if ($this->paymentMethod === 'credit') {
            $this->paidAmount = '0.00';
            return;
        }
        $this->paidAmount = $this->total;
    }

    public function getSubtotalProperty(): string
    {
        $sum = Decimal::zero(2);
        foreach ($this->cart as $line) {
            $qty = is_numeric($line['quantity'] ?? null) ? $line['quantity'] : '0';
            $price = is_numeric($line['unit_price'] ?? null) ? $line['unit_price'] : '0';
            if (Decimal::gt($qty, '0.000', 3) && Decimal::gt($price, '0.00', 2)) {
                $sum = Decimal::add($sum, Decimal::mul($qty, $price, 2), 2);
            }
        }
        return $sum;
    }

    public function getTotalProperty(): string
    {
        $disc = is_numeric($this->discount) ? Decimal::money($this->discount) : '0.00';
        return Decimal::max('0.00', Decimal::sub($this->subtotal, $disc, 2), 2);
    }

    public function getChangeAmountProperty(): string
    {
        $paid = is_numeric($this->paidAmount) ? Decimal::money($this->paidAmount) : '0.00';
        return Decimal::max('0.00', Decimal::sub($paid, $this->total, 2), 2);
    }

    public function getCreditDueProperty(): string
    {
        $paid = is_numeric($this->paidAmount) ? Decimal::money($this->paidAmount) : '0.00';
        return Decimal::max('0.00', Decimal::sub($this->total, $paid, 2), 2);
    }

    public function getSelectedCustomerProperty(): ?Customer
    {
        if (!$this->customerId) {
            return null;
        }
        return Customer::with('ledgerEntries')->find($this->customerId);
    }

    public function closeReceiptModal(): void
    {
        $this->showReceiptModal = false;
        $this->lastCompletedSale = null;
        $this->lastTenderedAmount = '0.00';
        $this->lastChangeAmount = '0.00';
    }

    public function checkout(SalesService $salesService): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403, 'Unauthorized to process POS sales.');

        $this->validate([
            'cart' => 'required|array|min:1',
            'cart.*.quantity' => 'required|numeric|min:0.001',
            'cart.*.unit_price' => 'required|numeric|min:0.01',
            'customerId' => 'nullable|exists:customers,id',
            'discount' => 'required|numeric|min:0',
            'paidAmount' => 'required|numeric|min:0',
            'paymentMethod' => 'required|in:cash,card,bank,cheque,credit',
            'downPaymentMethod' => 'required|in:cash,card,bank,cheque',
        ]);

        $discountDec = Decimal::money($this->discount);
        $items = [];
        $serverSubtotal = Decimal::zero(2);

        foreach ($this->cart as $line) {
            $qtyDec = Decimal::qty($line['quantity']);
            $farmer = Farmer::where('is_active', true)->find($line['farmer_id'] ?? 0);
            $product = Product::where('is_active', true)->find($line['product_id'] ?? 0);

            if (!$farmer || !$product || !Decimal::gt($qtyDec, '0.000', 3)) {
                $this->addError('cart', ($line['product'] ?? 'Item') . ' සඳහා වලංගු සැපයුම්කරු හෝ ප්‍රමාණය ඇතුළත් කරන්න.');
                return;
            }

            $effectivePrice = Decimal::money($line['unit_price']);
            if (!Decimal::gt($effectivePrice, '0.00', 2)) {
                $this->addError('cart', "{$product->name} ({$farmer->name}) සඳහා වලංගු විකුණුම් මිලක් ඇතුළත් කරන්න.");
                return;
            }

            $serverSubtotal = Decimal::add($serverSubtotal, Decimal::mul($qtyDec, $effectivePrice, 2), 2);
            $items[] = [
                'farmer_id' => $farmer->id,
                'product_id' => $product->id,
                'quantity' => $qtyDec,
                'unit_price' => $effectivePrice,
            ];
        }

        if (Decimal::gt($discountDec, $serverSubtotal, 2)) {
            $this->addError('discount', 'Discount cannot exceed invoice subtotal.');
            return;
        }

        $serverTotal = Decimal::max('0.00', Decimal::sub($serverSubtotal, $discountDec, 2), 2);
        $tendered = Decimal::money($this->paidAmount);
        $actualPaid = Decimal::min($tendered, $serverTotal, 2);
        $actualBalance = Decimal::sub($serverTotal, $actualPaid, 2);

        if ((Decimal::gt($actualBalance, '0.00', 2) || $this->paymentMethod === 'credit') && !$this->customerId) {
            $this->addError('customerId', 'ණයට විකිණීම සඳහා ගැනුම්කරුවෙකු තෝරා ගත යුතුය.');
            return;
        }

        try {
            $sale = $salesService->checkout([
                'items' => $items,
                'customer_id' => $this->customerId ?: null,
                'discount' => $discountDec,
                'paid_amount' => $actualPaid,
                'payment_method' => $this->paymentMethod,
                'down_payment_method' => $this->downPaymentMethod,
                'reference' => $this->paymentReference,
            ], Auth::id());

            $change = Decimal::max('0.00', Decimal::sub($tendered, $sale->total, 2), 2);

            $this->lastCompletedSale = $sale;
            $this->lastTenderedAmount = $tendered;
            $this->lastChangeAmount = $change;
            $this->showReceiptModal = true;
            session()->flash('success', 'Sale completed: ' . $sale->invoice_no);
            $this->reset(['cart', 'customerId', 'paymentReference']);
            $this->resetSelection();
            $this->paymentMethod = 'cash';
            $this->downPaymentMethod = 'cash';
            $this->discount = '0.00';
            $this->paidAmount = '0.00';
        } catch (\Exception $e) {
            $this->addError('cart', $e->getMessage());
        }
    }

    public function openQuickCustomerModal(): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);
        $this->reset(['newCustomerName', 'newCustomerPhone', 'newCustomerAddress']);
        $this->newCustomerType = 'wholesale';
        $this->newCustomerCreditLimit = '0.00';
        $this->resetValidation(['newCustomerName', 'newCustomerType', 'newCustomerPhone', 'newCustomerAddress', 'newCustomerCreditLimit']);
        $this->showQuickCustomerModal = true;
    }

    public function closeQuickCustomerModal(): void
    {
        $this->showQuickCustomerModal = false;
    }

    public function saveQuickCustomer(): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);

        $validated = $this->validate([
            'newCustomerName' => 'required|string|min:2|max:150',
            'newCustomerType' => 'required|in:wholesale,retail',
            'newCustomerPhone' => 'nullable|string|max:30',
            'newCustomerAddress' => 'nullable|string|max:300',
            'newCustomerCreditLimit' => 'required|numeric|min:0',
        ]);

        $customer = DB::transaction(function () use ($validated) {
            $cust = Customer::create([
                'name' => trim($validated['newCustomerName']),
                'customer_type' => $validated['newCustomerType'],
                'phone' => $validated['newCustomerPhone'] ?: null,
                'address' => $validated['newCustomerAddress'] ?: null,
                'credit_limit' => Decimal::money($validated['newCustomerCreditLimit']),
                'is_active' => true,
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'action' => 'customer.created',
                'subject_type' => Customer::class,
                'subject_id' => $cust->id,
                'description' => "Customer {$cust->name} ({$cust->customer_type}) quick-added from POS",
                'created_at' => now(),
            ]);

            return $cust;
        });

        $this->customerId = $customer->id;
        $this->showQuickCustomerModal = false;
    }

    public function render()
    {
        $term = trim($this->search);
        $categories = Category::where('is_active', true)->orderBy('name')->get();

        $products = Product::query()
            ->where('is_active', true)
            ->when($term !== '', fn ($sub) => $sub->where(fn ($q) => $q->where('name', 'like', '%' . $term . '%')->orWhere('sku', 'like', '%' . $term . '%')))
            ->when($this->selectedCategoryId, fn ($q) => $q->where('category_id', $this->selectedCategoryId))
            ->with(['unit', 'category'])
            ->orderBy('name')
            ->limit(40)
            ->get();

        $frequentProductIds = SaleItem::query()
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->where('sales.status', 'completed')
            ->select('sale_items.product_id', DB::raw('COUNT(*) as freq'))
            ->groupBy('sale_items.product_id')
            ->orderByDesc('freq')
            ->limit(6)
            ->pluck('sale_items.product_id')
            ->map(fn ($id) => (int) $id)
            ->all();

        $quickProductIds = array_slice(
            array_values(array_unique(array_merge($this->recentProductIds, $frequentProductIds))),
            0,
            6
        );

        $quickProducts = !empty($quickProductIds)
            ? Product::query()
                ->whereIn('id', $quickProductIds)
                ->where('is_active', true)
                ->with('unit')
                ->get()
                ->sortBy(fn ($p) => array_search($p->id, $quickProductIds, true))
                ->values()
            : collect();

        $allCatalogIds = $products->pluck('id')->merge($quickProducts->pluck('id'))->unique()->values()->all();
        $productAvailability = [];
        if (!empty($allCatalogIds)) {
            $supplierCounts = DB::table('farmer_product')
                ->join('farmers', 'farmers.id', '=', 'farmer_product.farmer_id')
                ->whereIn('farmer_product.product_id', $allCatalogIds)
                ->where('farmers.is_active', true)
                ->selectRaw('farmer_product.product_id, COUNT(*) as supplier_count')
                ->groupBy('farmer_product.product_id')
                ->pluck('supplier_count', 'farmer_product.product_id');

            foreach ($allCatalogIds as $pid) {
                $cnt = (int) ($supplierCounts[$pid] ?? 0);
                $productAvailability[(int) $pid] = [
                    'has_suppliers' => $cnt > 0,
                    'supplier_count' => $cnt,
                ];
            }
        }

        $selectedProduct = $this->selectedProductId
            ? Product::with('unit')->find($this->selectedProductId)
            : null;

        $farmerOptions = collect();
        $selectedSupplier = null;

        if ($selectedProduct) {
            $farmerTerm = trim($this->farmerSearch);
            $farmerOptions = $selectedProduct->suppliers()
                ->where('farmers.is_active', true)
                ->when($farmerTerm !== '', fn ($q) => $q->where('farmers.name', 'like', '%' . $farmerTerm . '%'))
                ->orderBy('farmers.name')
                ->get();

            if ($this->selectedFarmerId) {
                $selectedSupplier = $selectedProduct->suppliers()
                    ->where('farmers.is_active', true)
                    ->where('farmers.id', $this->selectedFarmerId)
                    ->first();
            }
        }

        $customers = Customer::where('is_active', true)->orderBy('name')->get();

        return view('livewire.pos.create-sale', compact(
            'categories',
            'products',
            'quickProducts',
            'productAvailability',
            'selectedProduct',
            'farmerOptions',
            'selectedSupplier',
            'customers'
        ))->layout('layouts.app');
    }
}

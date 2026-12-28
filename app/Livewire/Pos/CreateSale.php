<?php

namespace App\Livewire\Pos;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceivingItem;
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
    public ?int $selectedBatchId = null;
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

    public function addBatch(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);

        $batch = StockReceivingItem::with(['product.unit', 'farmer'])->findOrFail($batchId);
        $isUnweighed = $batch->isUnweighed();

        if ($isUnweighed && $batch->settlement_status !== 'open') {
            $this->addError('cart', "Unweighed batch #{$batch->id} is already settled.");
            return;
        }

        $available = $batch->remaining_quantity;
        if (!$isUnweighed && !Decimal::gt($available, '0.000', 3)) {
            $this->addError('cart', "Batch #{$batch->id} is out of stock.");
            return;
        }

        $key = (string) $batch->id;
        if (isset($this->cart[$key])) {
            $currentQty = Decimal::qty($this->cart[$key]['quantity']);
            $nextQty = Decimal::add($currentQty, '1.000', 3);
            if ($isUnweighed || Decimal::lte($nextQty, $available, 3)) {
                $this->cart[$key]['quantity'] = $nextQty;
            } else {
                $this->addError('cart', "Cannot add more. Available in batch #{$batch->id} is {$available}.");
            }
        } else {
            $this->cart[$key] = [
                'batch_id' => $batch->id,
                'product' => $batch->product->name,
                'unit' => $batch->product->unit->symbol ?? '',
                'farmer' => $batch->farmer->name,
                'is_unweighed' => $isUnweighed,
                'available' => $isUnweighed ? null : $available,
                'quantity' => $isUnweighed ? '1.000' : (Decimal::lte('1.000', $available, 3) ? '1.000' : $available),
                'unit_price' => Decimal::money($batch->selling_price),
            ];
        }

        $this->search = '';
        $this->updatePaidAmount();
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
        $this->selectedBatchId = null;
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

        $batches = StockReceivingItem::query()
            ->with(['product.unit', 'farmer', 'receiving'])
            ->where('product_id', $this->selectedProductId)
            ->where('farmer_id', $farmerId)
            ->orderBy('id')
            ->get()
            ->filter(fn (StockReceivingItem $b) => $b->isAvailableForPos())
            ->values();

        if ($batches->isEmpty()) {
            $this->addError('cart', 'තෝරාගත් වෙළෙන්දා සතුව මෙම භාණ්ඩයෙන් දැනට තොග නොමැත.');
            return;
        }

        $this->selectedFarmerId = $farmerId;
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
        $this->selectBatch($batches->first()->id);
        $this->dispatch('pos-focus-qty');
    }

    public function clearSelectedFarmer(): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->selectedFarmerId = null;
        $this->selectedBatchId = null;
        $this->entryQuantity = '1.000';
        $this->entryUnitPrice = '0.00';
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
        $this->dispatch('pos-focus-farmer');
    }

    public function selectBatch(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);

        $batch = StockReceivingItem::with(['product.unit', 'farmer'])->findOrFail($batchId);

        if ($batch->product_id !== $this->selectedProductId || $batch->farmer_id !== $this->selectedFarmerId) {
            $this->addError('cart', 'තෝරාගත් Batch එක අදාළ භාණ්ඩය හෝ වෙළෙන්දා සමඟ නොගැළපේ.');
            return;
        }

        if (!$batch->isAvailableForPos()) {
            $this->addError('cart', "Batch #{$batch->id} හි දැනට තොග නොමැත.");
            return;
        }

        $this->selectedBatchId = $batch->id;
        $this->entryUnitPrice = Decimal::money($batch->selling_price);
        $this->entryQuantity = $batch->isUnweighed()
            ? '1.000'
            : (Decimal::lte('1.000', $batch->remaining_quantity, 3) ? '1.000' : $batch->remaining_quantity);
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
        $this->dispatch('pos-focus-qty');
    }

    public function setQuickQuantity(string $qty): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->entryQuantity = Decimal::qty($qty);
        $this->updatedEntryQuantity();
        $this->dispatch('pos-focus-qty');
    }

    public function updatedEntryQuantity(): void
    {
        $this->resetErrorBag('entryQuantity');
        if (!$this->selectedBatchId) {
            return;
        }

        $qty = is_numeric($this->entryQuantity) ? Decimal::qty($this->entryQuantity) : '0.000';
        if (!Decimal::gt($qty, '0.000', 3)) {
            return;
        }

        $batch = StockReceivingItem::find($this->selectedBatchId);
        if (!$batch || $batch->isUnweighed()) {
            return;
        }

        $existingQty = isset($this->cart[(string) $batch->id])
            ? Decimal::qty($this->cart[(string) $batch->id]['quantity'])
            : '0.000';
        $available = $batch->remaining_quantity;
        if (Decimal::gt(Decimal::add($existingQty, $qty, 3), $available, 3)) {
            $this->addError('entryQuantity', "පවතින තොගය ({$available}) ඉක්මවයි.");
        }
    }

    public function setQuickCash(string $amount): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);
        $this->paidAmount = $amount === 'exact' ? $this->total : Decimal::money($amount);
    }

    public function addEntryToCart(): void
    {
        abort_unless(Auth::user()?->can('manage pos'), 403);

        if (!$this->selectedProductId || !$this->selectedFarmerId || !$this->selectedBatchId) {
            $this->addError('cart', 'කරුණාකර භාණ්ඩය, වෙළෙන්දා සහ Batch එක තෝරාගන්න.');
            return;
        }

        $batch = StockReceivingItem::with(['product.unit', 'farmer'])->findOrFail($this->selectedBatchId);

        if ($batch->product_id !== $this->selectedProductId || $batch->farmer_id !== $this->selectedFarmerId) {
            $this->addError('cart', 'තෝරාගත් Batch එක වලංගු නොවේ.');
            return;
        }

        $qty = is_numeric($this->entryQuantity) ? Decimal::qty($this->entryQuantity) : '0.000';
        if (!Decimal::gt($qty, '0.000', 3)) {
            $this->addError('entryQuantity', 'වලංගු විකුණුම් ප්‍රමාණයක් (0 ට වැඩි) ඇතුළත් කරන්න.');
            return;
        }

        $isUnweighed = $batch->isUnweighed();
        if ($isUnweighed) {
            if ($batch->settlement_status !== 'open') {
                $this->addError('cart', "Unweighed batch #{$batch->id} is already settled.");
                return;
            }
        } else {
            $available = $batch->remaining_quantity;
            $key = (string) $batch->id;
            $existingQty = isset($this->cart[$key])
                ? Decimal::qty($this->cart[$key]['quantity'])
                : '0.000';
            $totalRequested = Decimal::add($existingQty, $qty, 3);

            if (Decimal::gt($totalRequested, $available, 3)) {
                $this->addError('entryQuantity', "පවතින තොගය ({$available}) ඉක්මවා විකිණිය නොහැක.");
                return;
            }
        }

        $canEditPrice = $isUnweighed || Auth::user()?->can('override pos price');
        $unitPrice = ($canEditPrice && is_numeric($this->entryUnitPrice))
            ? Decimal::money($this->entryUnitPrice)
            : Decimal::money($batch->selling_price);

        if (!Decimal::gt($unitPrice, '0.00', 2)) {
            $this->addError('entryUnitPrice', 'වලංගු විකුණුම් මිලක් (Rs > 0) ඇතුළත් කරන්න.');
            return;
        }

        $key = (string) $batch->id;
        if (isset($this->cart[$key])) {
            $this->cart[$key]['quantity'] = Decimal::add($this->cart[$key]['quantity'], $qty, 3);
            if ($canEditPrice) {
                $this->cart[$key]['unit_price'] = $unitPrice;
            }
        } else {
            $this->cart[$key] = [
                'batch_id' => $batch->id,
                'product' => $batch->product->name,
                'unit' => $batch->product->unit->symbol ?? '',
                'farmer' => $batch->farmer->name,
                'is_unweighed' => $isUnweighed,
                'available' => $isUnweighed ? null : $batch->remaining_quantity,
                'quantity' => $qty,
                'unit_price' => $unitPrice,
            ];
        }

        $this->updatePaidAmount();
        $this->resetSelection();
        session()->flash('cart_added', "{$batch->product->name} ({$qty} {$batch->product->unit?->symbol}) බිල්පතට එක් කෙරිණි.");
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
        $this->selectedBatchId = null;
        $this->farmerSearch = '';
        $this->entryQuantity = '1.000';
        $this->entryUnitPrice = '0.00';
        $this->search = '';
        $this->resetErrorBag(['cart', 'entryQuantity', 'entryUnitPrice']);
    }

    public function removeBatch(string $key): void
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
        $canOverridePrice = Auth::user()->can('override pos price');
        $items = [];
        $serverSubtotal = Decimal::zero(2);

        foreach ($this->cart as $line) {
            $batch = StockReceivingItem::find($line['batch_id']);
            $qtyDec = Decimal::qty($line['quantity']);
            if (!$batch || !Decimal::gt($qtyDec, '0.000', 3)) {
                $this->addError('cart', "Batch #{$line['batch_id']} ({$line['product']}) invalid quantity.");
                return;
            }

            if ($batch->isUnweighed()) {
                if ($batch->settlement_status !== 'open') {
                    $this->addError('cart', "Batch #{$line['batch_id']} ({$line['product']}) is already settled and closed.");
                    return;
                }
            } elseif (Decimal::gt($qtyDec, $batch->remaining_quantity, 3)) {
                $this->addError('cart', "Batch #{$line['batch_id']} ({$line['product']}) does not have {$qtyDec} available.");
                return;
            }

            $effectivePrice = ($batch->isUnweighed() || $canOverridePrice)
                ? Decimal::money($line['unit_price'])
                : Decimal::money($batch->selling_price);

            if (!Decimal::gt($effectivePrice, '0.00', 2)) {
                $this->addError('cart', "Batch #{$line['batch_id']} ({$line['product']}) සඳහා වලංගු විකුණුම් මිලක් ඇතුළත් කරන්න.");
                return;
            }

            $serverSubtotal = Decimal::add($serverSubtotal, Decimal::mul($qtyDec, $effectivePrice, 2), 2);
            $items[] = [
                'batch_id' => $line['batch_id'],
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

        // Main product catalog query (NO farmer names loaded here for clean separation & fast SQL)
        $products = Product::query()
            ->where('is_active', true)
            ->when($term !== '', fn ($sub) => $sub->where(fn ($q) => $q->where('name', 'like', '%' . $term . '%')->orWhere('sku', 'like', '%' . $term . '%')))
            ->when($this->selectedCategoryId, fn ($q) => $q->where('category_id', $this->selectedCategoryId))
            ->with(['unit', 'category'])
            ->orderBy('name')
            ->limit(40)
            ->get();

        // Quick-access recent & frequent products (only when not filtering by search text)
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

        // Single aggregate availability query across visible + quick products (zero N+1)
        $allCatalogIds = $products->pluck('id')->merge($quickProducts->pluck('id'))->unique()->values()->all();
        $productAvailability = [];
        if (!empty($allCatalogIds)) {
            $aggRows = StockReceivingItem::query()
                ->whereIn('product_id', $allCatalogIds)
                ->selectRaw("
                    product_id,
                    SUM(CASE WHEN intake_mode != 'unweighed' THEN GREATEST(0, quantity_received - quantity_sold - quantity_damaged - quantity_returned) ELSE 0 END) as weighed_qty,
                    SUM(CASE WHEN intake_mode = 'unweighed' AND settlement_status = 'open' THEN 1 ELSE 0 END) as open_unweighed_count,
                    SUM(CASE WHEN intake_mode != 'unweighed' AND (quantity_received - quantity_sold - quantity_damaged - quantity_returned) > 0 THEN 1 ELSE 0 END) as active_weighed_count
                ")
                ->groupBy('product_id')
                ->get();

            foreach ($aggRows as $row) {
                $weighedQty = Decimal::qty($row->weighed_qty ?? '0');
                $openUnweighed = (int) ($row->open_unweighed_count ?? 0);
                $activeWeighed = (int) ($row->active_weighed_count ?? 0);
                $productAvailability[(int) $row->product_id] = [
                    'has_stock' => Decimal::gt($weighedQty, '0.000', 3) || $openUnweighed > 0,
                    'weighed_qty' => $weighedQty,
                    'open_unweighed' => $openUnweighed,
                    'batch_count' => $activeWeighed + $openUnweighed,
                ];
            }
        }

        $selectedProduct = $this->selectedProductId
            ? Product::with('unit')->find($this->selectedProductId)
            : null;

        $farmerOptions = collect();
        $selectedFarmerBatches = collect();
        $selectedBatch = null;

        if ($selectedProduct) {
            $farmerTerm = trim($this->farmerSearch);
            $productBatches = StockReceivingItem::query()
                ->with(['farmer', 'product.unit', 'receiving'])
                ->where('product_id', $selectedProduct->id)
                ->orderBy('id')
                ->get()
                ->filter(fn (StockReceivingItem $b) => $b->isAvailableForPos())
                ->values();

            $farmerOptions = $productBatches
                ->groupBy('farmer_id')
                ->map(function ($batches) {
                    $first = $batches->first();
                    $weighedBatches = $batches->filter(fn ($b) => !$b->isUnweighed());
                    $unweighedBatches = $batches->filter(fn ($b) => $b->isOpenUnweighed());

                    $prices = $batches
                        ->pluck('selling_price')
                        ->filter(fn ($p) => Decimal::gt($p, '0.00', 2))
                        ->map(fn ($p) => Decimal::money($p));

                    $minPrice = $prices->isNotEmpty()
                        ? $prices->reduce(fn ($carry, $p) => $carry === null || Decimal::lt($p, $carry, 2) ? $p : $carry)
                        : '0.00';
                    $maxPrice = $prices->isNotEmpty()
                        ? $prices->reduce(fn ($carry, $p) => $carry === null || Decimal::gt($p, $carry, 2) ? $p : $carry)
                        : '0.00';

                    return [
                        'farmer' => $first->farmer,
                        'batches' => $batches->values(),
                        'batch_count' => $batches->count(),
                        'has_weighed' => $weighedBatches->isNotEmpty(),
                        'has_unweighed' => $unweighedBatches->isNotEmpty(),
                        'total_available' => Decimal::sum($weighedBatches->pluck('remaining_quantity'), 3),
                        'total_unweighed_sold' => Decimal::sum($unweighedBatches->pluck('quantity_sold'), 3),
                        'min_price' => $minPrice,
                        'max_price' => $maxPrice,
                    ];
                })
                ->when($farmerTerm !== '', fn ($c) => $c->filter(fn ($opt) => str_contains(mb_strtolower($opt['farmer']->name), mb_strtolower($farmerTerm))))
                ->sortBy(fn ($opt) => $opt['farmer']->name)
                ->values();

            if ($this->selectedFarmerId) {
                $farmerOption = $farmerOptions->first(fn ($opt) => (int) $opt['farmer']->id === (int) $this->selectedFarmerId);
                if (!$farmerOption && $farmerTerm !== '') {
                    // Keep selected farmer batch accessible even if farmer search filter changes
                    $selectedFarmerBatches = $productBatches->where('farmer_id', $this->selectedFarmerId)->values();
                } else {
                    $selectedFarmerBatches = $farmerOption ? $farmerOption['batches'] : collect();
                }
                if ($this->selectedBatchId) {
                    $selectedBatch = $selectedFarmerBatches->firstWhere('id', $this->selectedBatchId);
                }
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
            'selectedFarmerBatches',
            'selectedBatch',
            'customers'
        ))->layout('layouts.app');
    }
}

<?php

namespace App\Livewire\Pos;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockReceivingItem;
use App\Services\SalesService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;

class CreateSale extends Component
{
    public string $search = '';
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
        $products = $term !== ''
            ? Product::query()
                ->where('is_active', true)
                ->where(fn ($sub) => $sub->where('name', 'like', '%' . $term . '%')->orWhere('sku', 'like', '%' . $term . '%'))
                ->with(['unit', 'batches' => fn ($q) => $q->with('farmer')->latest()->limit(30)])
                ->limit(15)
                ->get()
            : collect();

        $customers = Customer::where('is_active', true)->orderBy('name')->get();

        return view('livewire.pos.create-sale', compact('products', 'customers'))->layout('layouts.app');
    }
}

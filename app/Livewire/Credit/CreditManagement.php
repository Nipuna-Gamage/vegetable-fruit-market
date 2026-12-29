<?php

namespace App\Livewire\Credit;

use App\Models\Customer;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Services\CustomerPaymentService;
use App\Services\FarmerPaymentService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class CreditManagement extends Component
{
    public string $activeTab = 'receivables';
    public string $search = '';

    // Collect Customer Credit Modal
    public bool $showCollectModal = false;
    public ?int $collectCustomerId = null;
    public ?int $collectSaleId = null;
    public string $collectAmount = '0.00';
    public string $collectMethod = 'cash';
    public string $collectReference = '';
    public string $collectNotes = '';

    // Pay Farmer Credit Modal
    public bool $showPayFarmerModal = false;
    public ?int $payFarmerId = null;
    public string $payFarmerAmount = '0.00';
    public string $payFarmerMethod = 'cash';
    public bool $payFarmerIsAdvance = false;
    public string $payFarmerReference = '';
    public string $payFarmerNotes = '';

    public function mount(): void
    {
        abort_unless(
            Auth::user()?->canAny(['view customers', 'manage customers', 'manage farmers', 'manage farmer payments', 'manage pos']),
            403
        );

        $requestedTab = request()->query('tab');
        if (in_array($requestedTab, ['receivables', 'payables'], true)) {
            $this->activeTab = $requestedTab;
        }
    }

    public function setTab(string $tab): void
    {
        if (in_array($tab, ['receivables', 'payables'], true)) {
            $this->activeTab = $tab;
            $this->search = '';
        }
    }

    public function openCollectModal(int $customerId, ?int $saleId = null): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);
        $customer = Customer::with('ledgerEntries')->findOrFail($customerId);

        $defaultAmt = Decimal::max('0.00', $customer->balance, 2);
        if ($saleId) {
            $sale = Sale::where('customer_id', $customerId)->find($saleId);
            if ($sale && Decimal::gt($sale->balance_amount, '0.00', 2)) {
                $defaultAmt = Decimal::money($sale->balance_amount);
            }
        }

        $this->collectCustomerId = $customerId;
        $this->collectSaleId = $saleId;
        $this->collectAmount = $defaultAmt;
        $this->collectMethod = 'cash';
        $this->collectReference = '';
        $this->collectNotes = '';
        $this->resetValidation();
        $this->showCollectModal = true;
    }

    public function closeCollectModal(): void
    {
        $this->showCollectModal = false;
        $this->collectCustomerId = null;
        $this->collectSaleId = null;
    }

    public function submitCustomerPayment(CustomerPaymentService $service): void
    {
        abort_unless(Auth::user()?->can('manage customers'), 403);

        $this->validate([
            'collectCustomerId' => 'required|exists:customers,id',
            'collectAmount' => 'required|numeric|min:0.01',
            'collectMethod' => 'required|in:cash,bank,card,cheque',
            'collectReference' => 'nullable|string|max:100',
            'collectNotes' => 'nullable|string|max:500',
        ]);

        try {
            $service->recordPayment([
                'customer_id' => $this->collectCustomerId,
                'sale_id' => $this->collectSaleId,
                'amount' => $this->collectAmount,
                'method' => $this->collectMethod,
                'reference' => $this->collectReference ?: null,
                'notes' => $this->collectNotes ?: null,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'ගැනුම්කරුගේ ණය ගෙවීම සාර්ථකව සටහන් කරන ලදී.');
            $this->closeCollectModal();
        } catch (\Throwable $e) {
            $this->addError('collectAmount', $e->getMessage());
        }
    }

    public function openPayFarmerModal(int $farmerId): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);
        $farmer = Farmer::with('ledgerEntries')->findOrFail($farmerId);

        $this->payFarmerId = $farmerId;
        $this->payFarmerAmount = Decimal::max('0.00', $farmer->balance, 2);
        $this->payFarmerMethod = 'cash';
        $this->payFarmerIsAdvance = false;
        $this->payFarmerReference = '';
        $this->payFarmerNotes = '';
        $this->resetValidation();
        $this->showPayFarmerModal = true;
    }

    public function closePayFarmerModal(): void
    {
        $this->showPayFarmerModal = false;
        $this->payFarmerId = null;
    }

    public function submitFarmerPayment(FarmerPaymentService $service): void
    {
        abort_unless(Auth::user()?->can('manage farmer payments'), 403);

        $this->validate([
            'payFarmerId' => 'required|exists:farmers,id',
            'payFarmerAmount' => 'required|numeric|min:0.01',
            'payFarmerMethod' => 'required|in:cash,bank,cheque',
            'payFarmerIsAdvance' => 'boolean',
            'payFarmerReference' => 'nullable|string|max:100',
            'payFarmerNotes' => 'nullable|string|max:500',
        ]);

        try {
            $service->recordPayment([
                'farmer_id' => $this->payFarmerId,
                'amount' => $this->payFarmerAmount,
                'method' => $this->payFarmerMethod,
                'is_advance' => $this->payFarmerIsAdvance,
                'reference' => $this->payFarmerReference ?: null,
                'notes' => $this->payFarmerNotes ?: null,
                'paid_at' => now(),
            ], Auth::id());

            session()->flash('success', 'ගොවියාට ණය ගෙවීම සාර්ථකව සටහන් කරන ලදී.');
            $this->closePayFarmerModal();
        } catch (\Throwable $e) {
            $this->addError('payFarmerAmount', $e->getMessage());
        }
    }

    public function render()
    {
        $term = trim($this->search);

        // Receivables (ණයට දුන්)
        $customersWithBalance = Customer::with('ledgerEntries')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))
            ->orderBy('name')
            ->get()
            ->filter(fn ($c) => Decimal::gt($c->balance, '0.00', 2))
            ->values();

        $totalReceivable = Decimal::sum(
            Customer::with('ledgerEntries')->get()->map(fn ($c) => Decimal::max('0.00', $c->balance, 2)),
            2
        );

        $openCreditSales = Sale::with('customer')
            ->where('status', 'completed')
            ->where('balance_amount', '>', 0)
            ->when($term !== '', function ($q) use ($term) {
                $q->where(function ($sub) use ($term) {
                    $sub->where('invoice_no', 'like', "%{$term}%")
                        ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', "%{$term}%"));
                });
            })
            ->latest('sold_at')
            ->get();

        // Payables (ණයට ගත්)
        $farmersWithBalance = Farmer::with('ledgerEntries')
            ->when($term !== '', fn ($q) => $q->where('name', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%"))
            ->orderBy('name')
            ->get()
            ->filter(fn ($f) => Decimal::gt($f->balance, '0.00', 2))
            ->values();

        $totalPayable = Decimal::sum(
            Farmer::with('ledgerEntries')->get()->map(fn ($f) => Decimal::max('0.00', $f->balance, 2)),
            2
        );

        $openUnweighedSales = SaleItem::with(['farmer', 'product.unit', 'sale'])
            ->where('settlement_status', 'open')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->when($term !== '', fn ($q) => $q->where(fn ($sub) => $sub
                ->whereHas('farmer', fn ($f) => $f->where('name', 'like', "%{$term}%"))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%{$term}%"))
                ->orWhereHas('sale', fn ($s) => $s->where('invoice_no', 'like', "%{$term}%"))))
            ->get()
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id)
            ->map(function ($rows) {
                $first = $rows->first();
                return [
                    'farmer_id' => $first->farmer_id,
                    'farmer_name' => $first->farmer?->name ?? 'N/A',
                    'product_name' => $first->product?->name ?? 'N/A',
                    'unit' => $first->product?->unit?->symbol ?? '',
                    'sold_qty' => Decimal::sum($rows->pluck('quantity'), 3),
                    'gross_sales' => Decimal::sum($rows->pluck('line_total'), 2),
                    'invoices_count' => $rows->pluck('sale_id')->unique()->count(),
                ];
            })
            ->values();

        return view('livewire.credit.credit-management', compact(
            'customersWithBalance',
            'totalReceivable',
            'openCreditSales',
            'farmersWithBalance',
            'totalPayable',
            'openUnweighedSales'
        ))->layout('layouts.app');
    }
}

<?php

namespace App\Livewire\Stock;

use App\Models\Farmer;
use App\Models\Product;
use App\Models\SaleItem;
use App\Services\StockService;
use App\Support\Decimal;
use Carbon\Carbon;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class UnweighedBatches extends Component
{
    public string $tab = 'open';
    public string $search = '';

    public bool $showSettleModal = false;
    public ?int $settlingFarmerId = null;
    public ?int $settlingProductId = null;

    public string $settlementMode = 'commission';
    public string $buyingRate = '0.00';
    public string $commissionRate = '10.00';
    public bool $payNow = false;
    public string $paymentMethod = 'cash';
    public string $payAmount = '0.00';
    public string $paymentReference = '';
    public string $settlementNotes = '';

    public bool $showSlipModal = false;
    public ?int $slipDirectFarmerId = null;
    public ?int $slipDirectProductId = null;
    public ?string $slipDirectSettledAt = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
    }

    public function setTab(string $tab): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->tab = in_array($tab, ['open', 'settled'], true) ? $tab : 'open';
    }

    public function openDirectSettleModal(int $farmerId, int $productId): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);

        $farmer = Farmer::findOrFail($farmerId);
        $product = Product::with('unit')->findOrFail($productId);

        $this->settlingFarmerId = $farmer->id;
        $this->settlingProductId = $product->id;
        $this->settlementMode = 'commission';
        $this->commissionRate = '10.00';

        $stats = $this->settlingSalesStats;
        $avgPrice = Decimal::gt($stats['sold_qty'], '0.000', 3)
            ? Decimal::div($stats['gross_sales'], $stats['sold_qty'], 2)
            : '0.00';
        $this->buyingRate = Decimal::gt($avgPrice, '0.00', 2) ? $avgPrice : '0.00';

        $this->payNow = false;
        $this->paymentMethod = 'cash';
        $this->paymentReference = '';
        $this->settlementNotes = '';
        $this->resetErrorBag();
        $this->recalculatePayAmount();
        $this->showSettleModal = true;
    }

    public function closeSettleModal(): void
    {
        $this->showSettleModal = false;
        $this->settlingFarmerId = null;
        $this->settlingProductId = null;
        $this->resetErrorBag();
    }

    public function updatedSettlementMode(): void
    {
        $this->recalculatePayAmount();
    }

    public function updatedBuyingRate(): void
    {
        $this->recalculatePayAmount();
    }

    public function updatedCommissionRate(): void
    {
        $this->recalculatePayAmount();
    }

    public function updatedPayNow(bool $value): void
    {
        if ($value) {
            $this->payAmount = $this->previewPayable;
        }
    }

    protected function recalculatePayAmount(): void
    {
        if ($this->payNow) {
            $this->payAmount = $this->previewPayable;
        }
    }

    public function getSettlingHeaderProperty(): ?array
    {
        if ($this->settlingFarmerId && $this->settlingProductId) {
            $farmer = Farmer::find($this->settlingFarmerId);
            $product = Product::with('unit')->find($this->settlingProductId);
            return [
                'farmer' => $farmer?->name ?? 'N/A',
                'product' => $product?->name ?? 'N/A',
                'unit' => $product?->unit?->symbol ?? '',
                'ref' => 'නොමැන්න සැපයුම් විකුණුම්',
            ];
        }

        return null;
    }

    public function getSettlingSalesStatsProperty(): array
    {
        if ($this->settlingFarmerId && $this->settlingProductId) {
            $completedItems = SaleItem::query()
                ->with(['sale'])
                ->where('farmer_id', $this->settlingFarmerId)
                ->where('product_id', $this->settlingProductId)
                ->where('settlement_status', 'open')
                ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
                ->orderBy('id')
                ->get();

            return [
                'sold_qty' => Decimal::sum($completedItems->pluck('quantity'), 3),
                'gross_sales' => Decimal::sum($completedItems->pluck('line_total'), 2),
                'items' => $completedItems,
            ];
        }

        return ['sold_qty' => '0.000', 'gross_sales' => '0.00', 'items' => collect()];
    }

    public function getPreviewCommissionAmountProperty(): string
    {
        $stats = $this->settlingSalesStats;
        $soldQty = $stats['sold_qty'];
        $gross = $stats['gross_sales'];

        if (!Decimal::gt($soldQty, '0.000', 3)) {
            return '0.00';
        }

        if ($this->settlementMode === 'rate') {
            return Decimal::max('0.00', Decimal::sub($gross, $this->previewPayable, 2), 2);
        }

        $comm = is_numeric($this->commissionRate) ? Decimal::money($this->commissionRate) : '0.00';
        if (Decimal::lt($comm, '0.00', 2) || Decimal::gte($comm, '100.00', 2)) {
            return '0.00';
        }

        return Decimal::div(Decimal::mul($gross, $comm, 4), '100', 2);
    }

    public function getPreviewPayableProperty(): string
    {
        $stats = $this->settlingSalesStats;
        $soldQty = $stats['sold_qty'];
        $gross = $stats['gross_sales'];

        if (!Decimal::gt($soldQty, '0.000', 3)) {
            return '0.00';
        }

        if ($this->settlementMode === 'rate') {
            $rate = is_numeric($this->buyingRate) ? Decimal::money($this->buyingRate) : '0.00';
            return Decimal::gt($rate, '0.00', 2) ? Decimal::mul($soldQty, $rate, 2) : '0.00';
        }

        $comm = is_numeric($this->commissionRate) ? Decimal::money($this->commissionRate) : '0.00';
        if (Decimal::lt($comm, '0.00', 2) || Decimal::gte($comm, '100.00', 2)) {
            return '0.00';
        }
        $fee = Decimal::div(Decimal::mul($gross, $comm, 4), '100', 2);
        return Decimal::max('0.00', Decimal::sub($gross, $fee, 2), 2);
    }

    public function settleAndNotify(StockService $stockService): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);

        if (!$this->settlingFarmerId || !$this->settlingProductId) {
            return;
        }

        $stats = $this->settlingSalesStats;
        $hasSales = Decimal::gt($stats['sold_qty'], '0.000', 3);

        $rules = [
            'settlementMode' => 'required|in:rate,commission',
            'settlementNotes' => 'nullable|string|max:500',
        ];

        if ($hasSales) {
            if ($this->settlementMode === 'rate') {
                $rules['buyingRate'] = 'required|numeric|min:0.01';
            } else {
                $rules['commissionRate'] = 'required|numeric|min:0|max:99.99';
            }
        }

        if ($this->payNow && $hasSales) {
            abort_unless(Auth::user()?->can('manage farmer payments'), 403);
            $rules['paymentMethod'] = 'required|in:cash,bank,cheque';
            $rules['payAmount'] = 'required|numeric|min:0.01';
            $rules['paymentReference'] = 'nullable|string|max:100';
        }

        $this->validate($rules);

        try {
            $summary = $stockService->settleUnweighedSupplierSales(
                $this->settlingFarmerId,
                $this->settlingProductId,
                [
                    'settlement_mode' => $this->settlementMode,
                    'buying_price' => $this->buyingRate,
                    'commission_rate' => $this->commissionRate,
                    'pay_now' => $this->payNow && $hasSales,
                    'payment_method' => $this->paymentMethod,
                    'pay_amount' => $this->payAmount,
                    'payment_reference' => $this->paymentReference ?: null,
                    'notes' => $this->settlementNotes ?: null,
                    'settled_at' => now(),
                ],
                Auth::id()
            );

            $this->closeSettleModal();
            $this->slipDirectFarmerId = $summary['farmer']->id;
            $this->slipDirectProductId = $summary['product']->id;
            $this->slipDirectSettledAt = $summary['settled_at']->toIso8601String();
            $this->showSlipModal = true;
            session()->flash('success', "{$summary['farmer']->name} - {$summary['product']->name} විකුණුම් සාර්ථකව පියවා ප්‍රකාශය සකසන ලදි.");
        } catch (\Exception $e) {
            $this->addError('settlement', $e->getMessage());
        }
    }

    public function getSlipSummaryProperty(): ?array
    {
        if (!$this->slipDirectFarmerId || !$this->slipDirectProductId || !$this->slipDirectSettledAt) {
            return null;
        }

        $farmer = Farmer::find($this->slipDirectFarmerId);
        $product = Product::with('unit')->find($this->slipDirectProductId);
        if (!$farmer || !$product) {
            return null;
        }

        $settledAt = Carbon::parse($this->slipDirectSettledAt);
        $items = SaleItem::query()
            ->with(['sale', 'settledBy'])
            ->where('farmer_id', $farmer->id)
            ->where('product_id', $product->id)
            ->where('settlement_status', 'settled')
            ->whereBetween('settled_at', [$settledAt->copy()->subSecond(), $settledAt->copy()->addSecond()])
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->orderBy('id')
            ->get();

        $soldQty = Decimal::sum($items->pluck('quantity'), 3);
        $gross = Decimal::sum($items->pluck('line_total'), 2);
        $payable = Decimal::sum($items->pluck('payable_amount'), 2);
        $commAmt = Decimal::sum($items->pluck('commission_amount'), 2);
        $first = $items->first();

        return [
            'farmer' => $farmer,
            'product' => $product,
            'sold_qty' => $soldQty,
            'gross_sales' => $gross,
            'commission_rate' => $first?->commission_rate ?? '0.00',
            'commission_amount' => $commAmt,
            'payable_amount' => $payable,
            'unit_buying_price' => Decimal::gt($soldQty, '0.000', 3) ? Decimal::div($payable, $soldQty, 2) : '0.00',
            'settlement_mode' => $first?->settlement_mode ?? 'commission',
            'settled_at' => $first?->settled_at ?? $settledAt,
            'settled_by' => $first?->settledBy,
            'notes' => $first?->settlement_notes,
            'items' => $items,
        ];
    }

    public function openDirectSlipModal(int $farmerId, int $productId, string $settledAtIso): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        Farmer::findOrFail($farmerId);
        Product::findOrFail($productId);

        $this->slipDirectFarmerId = $farmerId;
        $this->slipDirectProductId = $productId;
        $this->slipDirectSettledAt = $settledAtIso;
        $this->showSlipModal = true;
    }

    public function closeSlipModal(): void
    {
        $this->showSlipModal = false;
        $this->slipDirectFarmerId = null;
        $this->slipDirectProductId = null;
        $this->slipDirectSettledAt = null;
    }

    protected function formatPriceRange($items): string
    {
        $prices = $items->pluck('unit_price')->filter(fn ($p) => Decimal::gt($p, '0.00', 2))->map(fn ($p) => Decimal::money($p))->unique()->values();
        if ($prices->isEmpty()) {
            return '-';
        }
        if ($prices->count() === 1) {
            return 'Rs ' . Decimal::format($prices->first(), 2);
        }
        $min = $prices->reduce(fn ($c, $p) => $c === null || Decimal::lt($p, $c, 2) ? $p : $c);
        $max = $prices->reduce(fn ($c, $p) => $c === null || Decimal::gt($p, $c, 2) ? $p : $c);
        return 'Rs ' . Decimal::format($min, 2) . ' - ' . Decimal::format($max, 2);
    }

    public function render()
    {
        $term = mb_strtolower(trim($this->search));

        $items = SaleItem::query()
            ->with(['farmer', 'product.unit', 'sale'])
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->latest('id')
            ->get();

        $allOpen = $items
            ->where('settlement_status', 'open')
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id)
            ->map(function ($rows) {
                $first = $rows->first();
                $qty = Decimal::sum($rows->pluck('quantity'), 3);
                $gross = Decimal::sum($rows->pluck('line_total'), 2);

                return [
                    'farmer_id' => $first->farmer_id,
                    'product_id' => $first->product_id,
                    'farmer' => $first->farmer,
                    'product' => $first->product,
                    'ref' => 'බිල්පත් ' . $rows->pluck('sale_id')->unique()->count(),
                    'sold_qty' => $qty,
                    'selling_price_display' => $this->formatPriceRange($rows),
                    'gross_sales' => $gross,
                    'commission_rate' => null,
                    'commission_amount' => null,
                    'payable_amount' => null,
                    'settlement_status' => 'open',
                    'settled_at_iso' => null,
                ];
            })
            ->values();

        $allSettled = $items
            ->where('settlement_status', 'settled')
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id . '-' . ($si->settled_at?->format('YmdHis') ?? '0'))
            ->map(function ($rows) {
                $first = $rows->first();
                $qty = Decimal::sum($rows->pluck('quantity'), 3);
                $gross = Decimal::sum($rows->pluck('line_total'), 2);
                $commAmt = Decimal::sum($rows->pluck('commission_amount'), 2);
                $payable = Decimal::sum($rows->pluck('payable_amount'), 2);

                return [
                    'farmer_id' => $first->farmer_id,
                    'product_id' => $first->product_id,
                    'farmer' => $first->farmer,
                    'product' => $first->product,
                    'ref' => 'පියවූ බිල්පත් ' . $rows->pluck('sale_id')->unique()->count(),
                    'sold_qty' => $qty,
                    'selling_price_display' => $this->formatPriceRange($rows),
                    'gross_sales' => $gross,
                    'commission_rate' => $first->commission_rate ?? '0.00',
                    'commission_amount' => $commAmt,
                    'payable_amount' => $payable,
                    'settlement_status' => 'settled',
                    'settled_at_iso' => ($first->settled_at ?? now())->toIso8601String(),
                ];
            })
            ->values();

        $openCount = $allOpen->count();
        $settledCount = $allSettled->count();

        $rows = ($this->tab === 'open' ? $allOpen : $allSettled)
            ->when($term !== '', function ($col) use ($term) {
                return $col->filter(function ($r) use ($term) {
                    $fName = mb_strtolower($r['farmer']?->name ?? '');
                    $pName = mb_strtolower($r['product']?->name ?? '');
                    return str_contains($fName, $term) || str_contains($pName, $term);
                });
            })
            ->values();

        return view('livewire.stock.unweighed-batches', compact('rows', 'openCount', 'settledCount'))
            ->layout('layouts.app');
    }
}

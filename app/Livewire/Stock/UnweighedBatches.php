<?php

namespace App\Livewire\Stock;

use App\Models\StockReceivingItem;
use App\Services\StockService;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class UnweighedBatches extends Component
{
    use WithPagination;

    public string $tab = 'open';
    public string $search = '';

    public bool $showSettleModal = false;
    public ?int $settlingBatchId = null;
    public string $settlementMode = 'commission';
    public string $buyingRate = '0.00';
    public string $commissionRate = '10.00';
    public bool $payNow = false;
    public string $paymentMethod = 'cash';
    public string $payAmount = '0.00';
    public string $paymentReference = '';
    public string $settlementNotes = '';

    public bool $showSlipModal = false;
    public ?StockReceivingItem $slipBatch = null;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
    }

    public function setTab(string $tab): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->tab = in_array($tab, ['open', 'settled'], true) ? $tab : 'open';
        $this->resetPage();
    }

    public function updatingSearch(): void
    {
        $this->resetPage();
    }

    public function openSettleModal(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);

        $batch = StockReceivingItem::with(['farmer', 'product.unit', 'receiving', 'saleItems.sale'])
            ->where('intake_mode', 'unweighed')
            ->findOrFail($batchId);

        if ($batch->settlement_status !== 'open') {
            $this->openSlipModal($batch->id);
            return;
        }

        $this->settlingBatchId = $batch->id;
        $this->settlementMode = 'commission';
        $this->commissionRate = '10.00';
        $this->buyingRate = Decimal::gt($batch->selling_price, '0.00', 2) ? Decimal::money($batch->selling_price) : '0.00';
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
        $this->settlingBatchId = null;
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

    public function getSettlingBatchProperty(): ?StockReceivingItem
    {
        if (!$this->settlingBatchId) {
            return null;
        }

        return StockReceivingItem::with(['farmer', 'product.unit', 'receiving', 'saleItems.sale'])
            ->find($this->settlingBatchId);
    }

    public function getSettlingSalesStatsProperty(): array
    {
        $batch = $this->settlingBatch;
        if (!$batch) {
            return ['sold_qty' => '0.000', 'gross_sales' => '0.00', 'items' => collect()];
        }

        $completedItems = $batch->saleItems
            ->filter(fn ($si) => $si->sale && $si->sale->status === 'completed')
            ->sortBy('id')
            ->values();

        return [
            'sold_qty' => Decimal::sum($completedItems->pluck('quantity'), 3),
            'gross_sales' => Decimal::sum($completedItems->pluck('line_total'), 2),
            'items' => $completedItems,
        ];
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

        if (!$this->settlingBatchId) {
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
            $settled = $stockService->settleUnweighedBatch($this->settlingBatchId, [
                'settlement_mode' => $this->settlementMode,
                'buying_price' => $this->buyingRate,
                'commission_rate' => $this->commissionRate,
                'pay_now' => $this->payNow && $hasSales,
                'payment_method' => $this->paymentMethod,
                'pay_amount' => $this->payAmount,
                'payment_reference' => $this->paymentReference ?: null,
                'notes' => $this->settlementNotes ?: null,
                'settled_at' => now(),
            ], Auth::id());

            $this->closeSettleModal();
            $this->slipBatch = $settled;
            $this->showSlipModal = true;
            session()->flash('success', "තොගය #{$settled->id} සාර්ථකව අවසන් කර වෙළෙන්දාට හිමි මුදල ගණනය කරන ලදි.");
        } catch (\Exception $e) {
            $this->addError('settlement', $e->getMessage());
        }
    }

    public function openSlipModal(int $batchId): void
    {
        abort_unless(Auth::user()?->can('manage stock'), 403);
        $this->slipBatch = StockReceivingItem::with(['farmer', 'product.unit', 'receiving', 'settledBy', 'saleItems.sale'])
            ->where('intake_mode', 'unweighed')
            ->findOrFail($batchId);
        $this->showSlipModal = true;
    }

    public function closeSlipModal(): void
    {
        $this->showSlipModal = false;
        $this->slipBatch = null;
    }

    public function render()
    {
        $query = StockReceivingItem::query()
            ->with(['farmer', 'product.unit', 'receiving', 'saleItems.sale'])
            ->where('intake_mode', 'unweighed')
            ->where('settlement_status', $this->tab)
            ->latest('id');

        if (trim($this->search) !== '') {
            $term = '%' . trim($this->search) . '%';
            $query->where(fn ($q) => $q
                ->whereHas('farmer', fn ($f) => $f->where('name', 'like', $term))
                ->orWhereHas('product', fn ($p) => $p->where('name', 'like', $term))
                ->orWhereHas('receiving', fn ($r) => $r->where('reference_no', 'like', $term)));
        }

        $batches = $query->paginate(15);

        $openCount = StockReceivingItem::where('intake_mode', 'unweighed')->where('settlement_status', 'open')->count();
        $settledCount = StockReceivingItem::where('intake_mode', 'unweighed')->where('settlement_status', 'settled')->count();

        return view('livewire.stock.unweighed-batches', compact('batches', 'openCount', 'settledCount'))
            ->layout('layouts.app');
    }
}

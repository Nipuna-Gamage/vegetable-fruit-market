<?php

namespace App\Livewire\Sales;

use App\Models\Sale;
use App\Services\SalesService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class SalesList extends Component
{
    use WithPagination;

    public string $search = '';
    public string $status = 'all';
    public string $paymentFilter = 'all';
    public string $fromDate = '';
    public string $toDate = '';

    public ?int $selectedSaleId = null;
    public ?Sale $selectedSale = null;
    public bool $showDetailsModal = false;

    public bool $showVoidModal = false;
    public int $voidSaleId = 0;
    public string $voidReason = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->canAny(['manage pos', 'void sales']), 403);
        $this->fromDate = now()->subDays(7)->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function viewSale(int $saleId): void
    {
        abort_unless(Auth::user()?->canAny(['manage pos', 'void sales']), 403);
        $this->selectedSaleId = $saleId;
        $this->selectedSale = Sale::with(['items.batch.farmer', 'items.product.unit', 'payments', 'creator', 'voidedBy', 'customer'])->find($saleId);
        $this->showDetailsModal = true;
    }

    public function closeDetailsModal(): void
    {
        $this->showDetailsModal = false;
        $this->selectedSale = null;
    }

    public function openVoidModal(int $saleId): void
    {
        abort_unless(Auth::user()?->can('void sales'), 403, 'Unauthorized to void sales.');
        $this->voidSaleId = $saleId;
        $this->voidReason = '';
        $this->showVoidModal = true;
    }

    public function closeVoidModal(): void
    {
        $this->showVoidModal = false;
        $this->voidSaleId = 0;
        $this->voidReason = '';
    }

    public function confirmVoid(SalesService $salesService): void
    {
        abort_unless(Auth::user()?->can('void sales'), 403, 'Unauthorized to void sales.');

        $this->validate([
            'voidReason' => 'required|min:4|string|max:500',
        ]);

        try {
            $salesService->void($this->voidSaleId, Auth::id(), $this->voidReason);
            session()->flash('success', 'Sale successfully voided. Stock and payments have been reversed.');
            $this->closeVoidModal();
            if ($this->selectedSale && $this->selectedSale->id === $this->voidSaleId) {
                $this->selectedSale = Sale::with(['items.batch.farmer', 'items.product.unit', 'payments', 'creator', 'voidedBy', 'customer'])->find($this->voidSaleId);
            }
        } catch (\Exception $e) {
            $this->addError('voidReason', $e->getMessage());
        }
    }

    public function render()
    {
        $query = Sale::with(['items', 'payments', 'creator', 'customer'])
            ->latest('sold_at');

        if ($this->search) {
            $term = '%' . trim($this->search) . '%';
            $query->where(fn ($q) => $q->where('invoice_no', 'like', $term)
                ->orWhereHas('customer', fn ($c) => $c->where('name', 'like', $term)));
        }

        if ($this->status !== 'all') {
            $query->where('status', $this->status);
        }

        if ($this->paymentFilter === 'credit') {
            $query->where('status', 'completed')->where('balance_amount', '>', 0);
        } elseif ($this->paymentFilter === 'paid') {
            $query->where('balance_amount', '<=', 0);
        }

        if ($this->fromDate) {
            $query->whereDate('sold_at', '>=', $this->fromDate);
        }

        if ($this->toDate) {
            $query->whereDate('sold_at', '<=', $this->toDate);
        }

        $sales = $query->paginate(15);

        return view('livewire.sales.sales-list', compact('sales'))->layout('layouts.app');
    }
}

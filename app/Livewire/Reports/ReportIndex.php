<?php

namespace App\Livewire\Reports;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceivingItem;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class ReportIndex extends Component
{
    public string $activeTab = 'sales';

    public string $fromDate = '';
    public string $toDate = '';

    public string $auditSearch = '';
    public string $auditAction = '';

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('view reports'), 403);
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        abort_unless(Auth::user()?->can('view reports'), 403);
        $this->activeTab = $tab;
    }

    public function render()
    {
        $salesQuery = Sale::whereDate('sold_at', '>=', $this->fromDate)
            ->whereDate('sold_at', '<=', $this->toDate);

        $completedSales = (clone $salesQuery)->where('status', 'completed')->get();
        $voidedSales = (clone $salesQuery)->where('status', 'voided')->get();

        $totalRevenue = Decimal::sum($completedSales->pluck('total'), 2);
        $totalSubtotal = Decimal::sum($completedSales->pluck('subtotal'), 2);
        $totalDiscounts = Decimal::sum($completedSales->pluck('discount'), 2);
        $invoiceCount = $completedSales->count();

        $completedSaleIds = $completedSales->pluck('id');
        $cogs = Decimal::money(SaleItem::whereIn('sale_id', $completedSaleIds)->sum('line_cost'));
        $grossProfit = Decimal::sub($totalRevenue, $cogs, 2);
        $profitMargin = Decimal::gt($totalRevenue, '0.00', 2)
            ? Decimal::mul(Decimal::div($grossProfit, $totalRevenue, 4), '100', 1)
            : '0.0';
        $pendingConsignmentSales = Decimal::money(
            SaleItem::whereIn('sale_id', $completedSaleIds)
                ->where(function ($q) {
                    $q->where(fn ($sub) => $sub->where('sale_type', 'unweighed')->where('settlement_status', 'open'))
                      ->orWhereHas('batch', fn ($sub) => $sub->where('intake_mode', 'unweighed')->where('settlement_status', 'open'));
                })
                ->sum('line_total')
        );

        $allBatches = StockReceivingItem::with(['product.unit', 'farmer'])->get();
        $totalStockUnits = Decimal::sum($allBatches->pluck('remaining_quantity'), 3);

        $stockCostValuation = Decimal::zero(2);
        $stockRetailValuation = Decimal::zero(2);
        foreach ($allBatches as $batch) {
            $rem = $batch->remaining_quantity;
            $stockCostValuation = Decimal::add($stockCostValuation, Decimal::mul($rem, $batch->buying_price, 2), 2);
            $stockRetailValuation = Decimal::add($stockRetailValuation, Decimal::mul($rem, $batch->selling_price, 2), 2);
        }

        $lowStockBatches = $allBatches->filter(fn ($b) => !$b->isUnweighed() && Decimal::gt($b->remaining_quantity, '0.000', 3) && Decimal::lte($b->remaining_quantity, '5.000', 3));

        $farmers = Farmer::with(['ledgerEntries', 'batches', 'payments'])->get();
        $totalFarmerDelivered = Decimal::sum($farmers->map(fn ($f) => $f->total_received), 2);
        $totalFarmerPaid = Decimal::sum($farmers->map(fn ($f) => $f->total_paid), 2);
        $totalFarmerPayable = Decimal::sum($farmers->map(fn ($f) => $f->balance), 2);

        $periodExpenses = Decimal::money(Expense::whereDate('expense_date', '>=', $this->fromDate)
            ->whereDate('expense_date', '<=', $this->toDate)
            ->sum('amount'));
        $netOperatingProfit = Decimal::sub($grossProfit, $periodExpenses, 2);

        $auditLogs = AuditLog::with('user')
            ->when($this->auditSearch, function ($q) {
                $term = '%' . trim($this->auditSearch) . '%';
                $q->where(fn ($sub) => $sub->where('description', 'like', $term)->orWhere('action', 'like', $term));
            })
            ->when($this->auditAction, fn ($q) => $q->where('action', $this->auditAction))
            ->latest('created_at')
            ->take(50)
            ->get();

        return view('livewire.reports.report-index', compact(
            'totalRevenue', 'totalSubtotal', 'totalDiscounts', 'invoiceCount', 'cogs', 'grossProfit', 'profitMargin',
            'pendingConsignmentSales', 'completedSales', 'voidedSales',
            'allBatches', 'totalStockUnits', 'stockCostValuation', 'stockRetailValuation', 'lowStockBatches',
            'farmers', 'totalFarmerDelivered', 'totalFarmerPaid', 'totalFarmerPayable',
            'periodExpenses', 'netOperatingProfit',
            'auditLogs'
        ))->layout('layouts.app');
    }
}

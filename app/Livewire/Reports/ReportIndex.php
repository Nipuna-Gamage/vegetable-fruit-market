<?php

namespace App\Livewire\Reports;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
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
                ->where('settlement_status', 'open')
                ->sum('line_total')
        );

        $periodItems = SaleItem::query()
            ->with(['farmer', 'product.unit', 'sale'])
            ->whereIn('sale_id', $completedSaleIds)
            ->get();

        $productSalesSummary = $periodItems
            ->groupBy('product_id')
            ->map(function ($rows) {
                $first = $rows->first();
                $qty = Decimal::sum($rows->pluck('quantity'), 3);
                $salesVal = Decimal::sum($rows->pluck('line_total'), 2);
                $avgPrice = Decimal::gt($qty, '0.000', 3) ? Decimal::div($salesVal, $qty, 2) : '0.00';

                return [
                    'product_name' => $first->product?->name ?? 'N/A',
                    'unit' => $first->product?->unit?->symbol ?? '',
                    'suppliers_count' => $rows->pluck('farmer_id')->unique()->count(),
                    'sold_qty' => $qty,
                    'avg_price' => $avgPrice,
                    'sales_total' => $salesVal,
                    'commission_total' => Decimal::sum($rows->pluck('commission_amount'), 2),
                ];
            })
            ->values();

        $supplierProductSummary = $periodItems
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id . '-' . $si->settlement_status)
            ->map(function ($rows) {
                $first = $rows->first();
                return [
                    'farmer_id' => $first->farmer_id,
                    'farmer_name' => $first->farmer?->name ?? 'N/A',
                    'product_name' => $first->product?->name ?? 'N/A',
                    'unit' => $first->product?->unit?->symbol ?? '',
                    'sold_qty' => Decimal::sum($rows->pluck('quantity'), 3),
                    'sales_total' => Decimal::sum($rows->pluck('line_total'), 2),
                    'commission_rate' => $first->settlement_status === 'settled' ? ($first->commission_rate ?? '0.00') : null,
                    'commission_amount' => Decimal::sum($rows->pluck('commission_amount'), 2),
                    'payable_amount' => Decimal::sum($rows->pluck('payable_amount'), 2),
                    'settlement_status' => $first->settlement_status,
                ];
            })
            ->values();

        $totalSoldQty = Decimal::sum($periodItems->pluck('quantity'), 3);
        $totalSettledCommission = Decimal::sum($periodItems->pluck('commission_amount'), 2);
        $totalSettledPayable = Decimal::sum($periodItems->pluck('payable_amount'), 2);

        $farmers = Farmer::with(['ledgerEntries', 'payments'])->get();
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
            'productSalesSummary', 'supplierProductSummary', 'totalSoldQty', 'totalSettledCommission', 'totalSettledPayable',
            'farmers', 'totalFarmerDelivered', 'totalFarmerPaid', 'totalFarmerPayable',
            'periodExpenses', 'netOperatingProfit', 'auditLogs'
        ))->layout('layouts.app');
    }
}

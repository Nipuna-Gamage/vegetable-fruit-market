<?php

namespace App\Livewire\Reports;

use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceivingItem;
use Livewire\Component;

class ReportIndex extends Component
{
    public string $activeTab = 'sales';

    // Date filters for sales and P&L
    public string $fromDate = '';
    public string $toDate = '';

    // Audit logs filter
    public string $auditSearch = '';
    public string $auditAction = '';

    public function mount(): void
    {
        $this->fromDate = now()->startOfMonth()->toDateString();
        $this->toDate = now()->toDateString();
    }

    public function setTab(string $tab): void
    {
        $this->activeTab = $tab;
    }

    public function render()
    {
        // 1. Sales Report Data
        $salesQuery = Sale::whereDate('sold_at', '>=', $this->fromDate)
            ->whereDate('sold_at', '<=', $this->toDate);

        $completedSales = (clone $salesQuery)->where('status', 'completed')->get();
        $voidedSales = (clone $salesQuery)->where('status', 'voided')->get();

        $totalRevenue = $completedSales->sum(fn($s) => (float)$s->total);
        $totalSubtotal = $completedSales->sum(fn($s) => (float)$s->subtotal);
        $totalDiscounts = $completedSales->sum(fn($s) => (float)$s->discount);
        $invoiceCount = $completedSales->count();

        // Calculate Cost of Goods Sold (COGS) for completed sales
        $completedSaleIds = $completedSales->pluck('id');
        $cogs = SaleItem::whereIn('sale_id', $completedSaleIds)->sum('line_cost');
        $grossProfit = max(0, $totalRevenue - (float)$cogs);
        $profitMargin = $totalRevenue > 0 ? round(($grossProfit / $totalRevenue) * 100, 1) : 0;

        // 2. Inventory & Stock Valuation Data
        $allBatches = StockReceivingItem::with(['product.unit', 'farmer'])->get();
        $totalStockUnits = $allBatches->sum(fn($b) => (float)$b->remaining_quantity);
        $stockCostValuation = $allBatches->sum(fn($b) => (float)$b->remaining_quantity * (float)$b->buying_price);
        $stockRetailValuation = $allBatches->sum(fn($b) => (float)$b->remaining_quantity * (float)$b->selling_price);
        $lowStockBatches = $allBatches->filter(fn($b) => (float)$b->remaining_quantity > 0 && (float)$b->remaining_quantity <= 5);

        // 3. Farmer Payables Data
        $farmers = Farmer::with(['ledgerEntries', 'batches', 'payments'])->get();
        $totalFarmerDelivered = $farmers->sum('total_received');
        $totalFarmerPaid = $farmers->sum('total_paid');
        $totalFarmerPayable = $farmers->sum('balance');

        // 4. P&L Data
        $periodExpenses = Expense::whereDate('expense_date', '>=', $this->fromDate)
            ->whereDate('expense_date', '<=', $this->toDate)
            ->sum('amount');
        $netOperatingProfit = $grossProfit - (float)$periodExpenses;

        // 5. Audit Logs
        $auditLogs = AuditLog::with('user')
            ->when($this->auditSearch, function ($q) {
                $q->where('description', 'like', '%' . $this->auditSearch . '%')
                  ->orWhere('action', 'like', '%' . $this->auditSearch . '%');
            })
            ->when($this->auditAction, fn($q) => $q->where('action', $this->auditAction))
            ->latest('created_at')
            ->take(50)
            ->get();

        return view('livewire.reports.report-index', compact(
            'totalRevenue', 'totalSubtotal', 'totalDiscounts', 'invoiceCount', 'cogs', 'grossProfit', 'profitMargin',
            'completedSales', 'voidedSales',
            'allBatches', 'totalStockUnits', 'stockCostValuation', 'stockRetailValuation', 'lowStockBatches',
            'farmers', 'totalFarmerDelivered', 'totalFarmerPaid', 'totalFarmerPayable',
            'periodExpenses', 'netOperatingProfit',
            'auditLogs'
        ))->layout('layouts.app');
    }
}

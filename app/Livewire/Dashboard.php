<?php

namespace App\Livewire;

use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceivingItem;
use Livewire\Component;

class Dashboard extends Component
{
    public function render()
    {
        $todaySales = Sale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->sum('total');

        $todayInvoices = Sale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->count();

        $todayExpenses = Expense::whereDate('expense_date', today())
            ->sum('amount');

        // Today's COGS to calculate estimated gross profit
        $todayCompletedIds = Sale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->pluck('id');

        $todayCogs = SaleItem::whereIn('sale_id', $todayCompletedIds)->sum('line_cost');
        $todayGrossProfit = max(0, (float)$todaySales - (float)$todayCogs);

        $lowStockBatches = StockReceivingItem::with(['product.unit', 'farmer'])
            ->whereRaw('(quantity_received - quantity_sold - quantity_damaged - quantity_returned) > 0')
            ->get()
            ->filter(fn($b) => (float)$b->remaining_quantity <= 10)
            ->take(8);

        $recentSales = Sale::with(['creator', 'items'])
            ->latest('sold_at')
            ->take(6)
            ->get();

        $activeFarmersCount = Farmer::where('is_active', true)->count();
        $totalFarmerBalance = Farmer::with('ledgerEntries')->get()->sum('balance');

        return view('livewire.dashboard', [
            'todaySales' => $todaySales,
            'todayInvoices' => $todayInvoices,
            'todayExpenses' => $todayExpenses,
            'todayGrossProfit' => $todayGrossProfit,
            'lowStockBatches' => $lowStockBatches,
            'recentSales' => $recentSales,
            'activeFarmersCount' => $activeFarmersCount,
            'totalFarmerBalance' => $totalFarmerBalance,
        ])->layout('layouts.app');
    }
}

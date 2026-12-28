<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceivingItem;
use App\Support\Decimal;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Dashboard extends Component
{
    public function mount(): void
    {
        abort_unless(Auth::user()?->can('view dashboard'), 403);
    }

    public function render()
    {
        $todaySales = Decimal::money(Sale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->sum('total'));

        $todayInvoices = Sale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->count();

        $todayExpenses = Decimal::money(Expense::whereDate('expense_date', today())
            ->sum('amount'));

        $todayCompletedIds = Sale::whereDate('sold_at', today())
            ->where('status', 'completed')
            ->pluck('id');

        $todayCogs = Decimal::money(SaleItem::whereIn('sale_id', $todayCompletedIds)->sum('line_cost'));
        $todayGrossProfit = Decimal::max('0.00', Decimal::sub($todaySales, $todayCogs, 2), 2);
        $todayPendingConsignmentRevenue = Decimal::money(
            SaleItem::whereIn('sale_id', $todayCompletedIds)
                ->where(function ($q) {
                    $q->where(fn ($sub) => $sub->where('sale_type', 'unweighed')->where('settlement_status', 'open'))
                      ->orWhereHas('batch', fn ($sub) => $sub->where('intake_mode', 'unweighed')->where('settlement_status', 'open'));
                })
                ->sum('line_total')
        );

        $lowStockBatches = StockReceivingItem::with(['product.unit', 'farmer'])
            ->where('intake_mode', '!=', 'unweighed')
            ->whereRaw('(quantity_received - quantity_sold - quantity_damaged - quantity_returned) > 0')
            ->get()
            ->filter(fn ($b) => Decimal::lte($b->remaining_quantity, '10.000', 3))
            ->take(8);

        $openUnweighedSales = SaleItem::with(['farmer', 'product.unit', 'sale'])
            ->where('sale_type', 'unweighed')
            ->whereNull('stock_receiving_item_id')
            ->where('settlement_status', 'open')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->get();

        $openConsignmentBatches = StockReceivingItem::with(['farmer', 'product.unit', 'saleItems.sale'])
            ->where('intake_mode', 'unweighed')
            ->where('settlement_status', 'open')
            ->latest('id')
            ->get();

        $openUnweighedGroups = $openUnweighedSales
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id)
            ->map(function ($rows) {
                $first = $rows->first();
                return [
                    'type' => 'direct',
                    'ref' => 'සැපයුම් විකුණුම',
                    'farmer' => $first->farmer?->name ?? 'N/A',
                    'product' => $first->product?->name ?? 'N/A',
                    'unit' => $first->product?->unit?->symbol ?? '',
                    'qty' => Decimal::sum($rows->pluck('quantity'), 3),
                    'gross' => Decimal::sum($rows->pluck('line_total'), 2),
                ];
            })
            ->concat($openConsignmentBatches->map(function ($cb) {
                $cItems = $cb->saleItems->filter(fn ($si) => $si->sale && $si->sale->status === 'completed');
                return [
                    'type' => 'batch',
                    'ref' => 'Batch #' . $cb->id,
                    'farmer' => $cb->farmer?->name ?? 'N/A',
                    'product' => $cb->product?->name ?? 'N/A',
                    'unit' => $cb->product?->unit?->symbol ?? '',
                    'qty' => Decimal::sum($cItems->pluck('quantity'), 3),
                    'gross' => Decimal::sum($cItems->pluck('line_total'), 2),
                ];
            }))
            ->values();

        $openConsignmentsCount = $openUnweighedGroups->count();
        $openConsignments = $openUnweighedGroups->take(6);

        $recentSales = Sale::with(['creator', 'items'])
            ->latest('sold_at')
            ->take(6)
            ->get();

        $activeFarmersCount = Farmer::where('is_active', true)->count();
        $totalFarmerBalance = Decimal::sum(Farmer::with('ledgerEntries')->get()->map(fn ($f) => Decimal::max('0.00', $f->balance, 2)), 2);

        $creditCustomers = Customer::with('ledgerEntries')->get()
            ->filter(fn ($c) => Decimal::gt($c->balance, '0.00', 2));
        $creditCustomersCount = $creditCustomers->count();
        $totalCustomerReceivable = Decimal::sum($creditCustomers->map(fn ($c) => $c->balance), 2);

        return view('livewire.dashboard', [
            'todaySales' => $todaySales,
            'todayInvoices' => $todayInvoices,
            'todayExpenses' => $todayExpenses,
            'todayGrossProfit' => $todayGrossProfit,
            'todayPendingConsignmentRevenue' => $todayPendingConsignmentRevenue,
            'lowStockBatches' => $lowStockBatches,
            'openConsignments' => $openConsignments,
            'openConsignmentsCount' => $openConsignmentsCount,
            'recentSales' => $recentSales,
            'activeFarmersCount' => $activeFarmersCount,
            'totalFarmerBalance' => $totalFarmerBalance,
            'creditCustomersCount' => $creditCustomersCount,
            'totalCustomerReceivable' => $totalCustomerReceivable,
        ])->layout('layouts.app');
    }
}

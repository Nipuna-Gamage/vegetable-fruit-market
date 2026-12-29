<?php

namespace App\Livewire;

use App\Models\Customer;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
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
                ->where('settlement_status', 'open')
                ->sum('line_total')
        );

        $openUnweighedSales = SaleItem::with(['farmer', 'product.unit', 'sale'])
            ->where('settlement_status', 'open')
            ->whereHas('sale', fn ($q) => $q->where('status', 'completed'))
            ->get();

        $openUnweighedGroups = $openUnweighedSales
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id)
            ->map(function ($rows) {
                $first = $rows->first();
                return [
                    'farmer_id' => $first->farmer_id,
                    'farmer' => $first->farmer?->name ?? 'N/A',
                    'product' => $first->product?->name ?? 'N/A',
                    'unit' => $first->product?->unit?->symbol ?? '',
                    'qty' => Decimal::sum($rows->pluck('quantity'), 3),
                    'gross' => Decimal::sum($rows->pluck('line_total'), 2),
                    'invoices' => $rows->pluck('sale_id')->unique()->count(),
                ];
            })
            ->values();

        $openConsignmentsCount = $openUnweighedGroups->count();
        $openConsignments = $openUnweighedGroups->take(6);

        $recentSales = Sale::with(['creator', 'items'])
            ->latest('sold_at')
            ->take(6)
            ->get();

        $activeFarmersCount = Farmer::where('is_active', true)->count();
        $totalFarmerBalance = Decimal::sum(Farmer::with('ledgerEntries')->get()->map(fn ($f) => Decimal::max('0.00', $f->balance, 2)), 2);
        $totalPendingUnweighedSales = Decimal::sum($openUnweighedGroups->pluck('gross'), 2);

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
            'openConsignments' => $openConsignments,
            'openConsignmentsCount' => $openConsignmentsCount,
            'recentSales' => $recentSales,
            'activeFarmersCount' => $activeFarmersCount,
            'totalFarmerBalance' => $totalFarmerBalance,
            'totalPendingUnweighedSales' => $totalPendingUnweighedSales,
            'creditCustomersCount' => $creditCustomersCount,
            'totalCustomerReceivable' => $totalCustomerReceivable,
        ])->layout('layouts.app');
    }
}

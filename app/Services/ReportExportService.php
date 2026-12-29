<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CashTransaction;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\Decimal;
use App\Support\XlsxBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

class ReportExportService
{
    /**
     * @return array{title: string, subtitle: string, summary: array<string, string>, sheets: array<int, array{name: string, headers: array<int, string>, rows: array<int, array<int, string|int|float>>}>}
     */
    public function buildReportDataset(string $tab, string $fromDate, string $toDate, int $userId): array
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('export reports')) {
            throw new AuthorizationException('Unauthorized to export reports.');
        }

        return match ($tab) {
            'sales' => $this->buildSalesDataset($fromDate, $toDate),
            'products', 'suppliers_sales' => $this->buildProductAndSupplierDataset($fromDate, $toDate),
            'farmers' => $this->buildFarmersDataset(),
            'pnl' => $this->buildPnlDataset($fromDate, $toDate),
            'cashbook' => $this->buildCashBookDataset($fromDate, $toDate),
            'audit' => $this->buildAuditDataset(),
            default => throw ValidationException::withMessages(['tab' => 'Unsupported report type requested.']),
        };
    }

    public function generatePdf(string $tab, string $fromDate, string $toDate, int $userId): string
    {
        $dataset = $this->buildReportDataset($tab, $fromDate, $toDate, $userId);

        $pdf = Pdf::loadView('exports.report-pdf', [
            'dataset' => $dataset,
            'generatedAt' => now()->format('Y-m-d H:i:s'),
        ])->setPaper('a4', 'landscape');

        return $pdf->output();
    }

    public function generateXlsx(string $tab, string $fromDate, string $toDate, int $userId): string
    {
        $dataset = $this->buildReportDataset($tab, $fromDate, $toDate, $userId);
        $builder = new XlsxBuilder();

        $summaryRows = [];
        foreach ($dataset['summary'] as $label => $value) {
            $summaryRows[] = [$label, $value];
        }
        $builder->addSheet('Summary', ['Metric', 'Value'], $summaryRows);

        foreach ($dataset['sheets'] as $sheet) {
            $builder->addSheet($sheet['name'], $sheet['headers'], $sheet['rows']);
        }

        return $builder->buildToString();
    }

    protected function buildSalesDataset(string $fromDate, string $toDate): array
    {
        $sales = Sale::with('customer')
            ->whereDate('sold_at', '>=', $fromDate)
            ->whereDate('sold_at', '<=', $toDate)
            ->latest('sold_at')
            ->get();

        $completed = $sales->where('status', 'completed');
        $completedIds = $completed->pluck('id');
        $totalRevenue = Decimal::sum($completed->pluck('total'), 2);
        $totalDiscounts = Decimal::sum($completed->pluck('discount'), 2);
        $cogs = Decimal::money(SaleItem::whereIn('sale_id', $completedIds)->sum('line_cost'));
        $grossProfit = Decimal::sub($totalRevenue, $cogs, 2);
        $pendingConsignment = Decimal::money(
            SaleItem::whereIn('sale_id', $completedIds)
                ->where('settlement_status', 'open')
                ->sum('line_total')
        );

        $rows = [];
        foreach ($sales as $sale) {
            $rows[] = [
                $sale->invoice_no,
                $sale->sold_at->format('Y-m-d H:i'),
                $sale->customer?->name ?? 'Walk-in',
                strtoupper($sale->status),
                (float) Decimal::money($sale->subtotal),
                (float) Decimal::money($sale->discount),
                (float) Decimal::money($sale->total),
                (float) Decimal::money($sale->paid_amount),
                (float) Decimal::money($sale->balance_amount),
            ];
        }

        return [
            'title' => 'Sales & Revenue Report',
            'subtitle' => "Period: {$fromDate} to {$toDate}",
            'summary' => [
                'Completed Invoices' => (string) $completed->count(),
                'Voided Invoices' => (string) $sales->where('status', 'voided')->count(),
                'Total Revenue (Rs)' => Decimal::format($totalRevenue, 2),
                'Supplier Payable Cost (Rs)' => Decimal::format($cogs, 2),
                'Gross Profit / Commission Margin (Rs)' => Decimal::format($grossProfit, 2),
                'Open Unsettled Sales (Rs)' => Decimal::format($pendingConsignment, 2),
                'Discounts (Rs)' => Decimal::format($totalDiscounts, 2),
            ],
            'sheets' => [[
                'name' => 'Sales Invoices',
                'headers' => ['Invoice #', 'Sold At', 'Customer', 'Status', 'Subtotal (Rs)', 'Discount (Rs)', 'Total (Rs)', 'Paid (Rs)', 'Balance (Rs)'],
                'rows' => $rows,
            ]],
        ];
    }

    protected function buildProductAndSupplierDataset(string $fromDate, string $toDate): array
    {
        $items = SaleItem::query()
            ->with(['farmer', 'product.unit', 'sale'])
            ->whereHas('sale', fn ($q) => $q
                ->where('status', 'completed')
                ->whereDate('sold_at', '>=', $fromDate)
                ->whereDate('sold_at', '<=', $toDate))
            ->get();

        $totalQty = Decimal::sum($items->pluck('quantity'), 3);
        $totalGross = Decimal::sum($items->pluck('line_total'), 2);
        $totalComm = Decimal::sum($items->pluck('commission_amount'), 2);
        $totalPayable = Decimal::sum($items->pluck('payable_amount'), 2);

        $supplierProductRows = $items
            ->groupBy(fn ($si) => $si->farmer_id . '-' . $si->product_id . '-' . $si->settlement_status)
            ->map(function ($group) {
                $first = $group->first();
                return [
                    $first->farmer?->name ?? 'N/A',
                    $first->product?->name ?? 'N/A',
                    $first->product?->unit?->symbol ?? '',
                    (float) Decimal::sum($group->pluck('quantity'), 3),
                    (float) Decimal::sum($group->pluck('line_total'), 2),
                    $first->settlement_status === 'settled' ? (float) Decimal::money($first->commission_rate) : 0.0,
                    (float) Decimal::sum($group->pluck('commission_amount'), 2),
                    (float) Decimal::sum($group->pluck('payable_amount'), 2),
                    strtoupper($first->settlement_status),
                ];
            })
            ->values()
            ->all();

        $productRows = $items
            ->groupBy('product_id')
            ->map(function ($group) {
                $first = $group->first();
                $qty = Decimal::sum($group->pluck('quantity'), 3);
                $salesVal = Decimal::sum($group->pluck('line_total'), 2);
                $avgPrice = Decimal::gt($qty, '0.000', 3) ? Decimal::div($salesVal, $qty, 2) : '0.00';

                return [
                    $first->product?->name ?? 'N/A',
                    $first->product?->unit?->symbol ?? '',
                    $group->pluck('farmer_id')->unique()->count(),
                    (float) $qty,
                    (float) $avgPrice,
                    (float) $salesVal,
                    (float) Decimal::sum($group->pluck('commission_amount'), 2),
                ];
            })
            ->values()
            ->all();

        return [
            'title' => 'Product & Supplier Sales Report',
            'subtitle' => "Period: {$fromDate} to {$toDate}",
            'summary' => [
                'Total Quantity Sold' => Decimal::format($totalQty, 3),
                'Total Sales Value (Rs)' => Decimal::format($totalGross, 2),
                'Settled Commission (Rs)' => Decimal::format($totalComm, 2),
                'Settled Supplier Payable (Rs)' => Decimal::format($totalPayable, 2),
            ],
            'sheets' => [
                [
                    'name' => 'Supplier Sales & Commission',
                    'headers' => ['Supplier', 'Product', 'Unit', 'Sold Qty', 'Sales Value (Rs)', 'Comm Rate (%)', 'Comm Amount (Rs)', 'Payable (Rs)', 'Status'],
                    'rows' => $supplierProductRows,
                ],
                [
                    'name' => 'Product-wise Summary',
                    'headers' => ['Product', 'Unit', 'Suppliers Count', 'Total Sold Qty', 'Avg Price (Rs)', 'Total Sales (Rs)', 'Commission (Rs)'],
                    'rows' => $productRows,
                ],
            ],
        ];
    }

    protected function buildFarmersDataset(): array
    {
        $farmers = Farmer::with(['ledgerEntries', 'payments'])->orderBy('name')->get();
        $totalSupplied = Decimal::sum($farmers->map(fn ($f) => $f->total_received), 2);
        $totalPaid = Decimal::sum($farmers->map(fn ($f) => $f->total_paid), 2);
        $totalBalance = Decimal::sum($farmers->map(fn ($f) => $f->balance), 2);

        $rows = [];
        foreach ($farmers as $farmer) {
            $rows[] = [
                $farmer->name,
                $farmer->phone ?? '-',
                (float) $farmer->total_received,
                (float) $farmer->total_paid,
                (float) $farmer->balance,
            ];
        }

        return [
            'title' => 'Supplier Settlement & Balances Report',
            'subtitle' => 'As of ' . now()->format('Y-m-d H:i'),
            'summary' => [
                'Total Suppliers' => (string) $farmers->count(),
                'Total Settled Payable Value (Rs)' => Decimal::format($totalSupplied, 2),
                'Total Paid to Suppliers (Rs)' => Decimal::format($totalPaid, 2),
                'Outstanding Payable (Rs)' => Decimal::format($totalBalance, 2),
            ],
            'sheets' => [[
                'name' => 'Supplier Balances',
                'headers' => ['Supplier Name', 'Phone', 'Settled Payable (Rs)', 'Total Paid (Rs)', 'Balance Due (Rs)'],
                'rows' => $rows,
            ]],
        ];
    }

    protected function buildPnlDataset(string $fromDate, string $toDate): array
    {
        $completed = Sale::where('status', 'completed')
            ->whereDate('sold_at', '>=', $fromDate)
            ->whereDate('sold_at', '<=', $toDate)
            ->get();

        $totalRevenue = Decimal::sum($completed->pluck('total'), 2);
        $cogs = Decimal::money(SaleItem::whereIn('sale_id', $completed->pluck('id'))->sum('line_cost'));
        $grossProfit = Decimal::sub($totalRevenue, $cogs, 2);

        $expenses = Expense::whereDate('expense_date', '>=', $fromDate)
            ->whereDate('expense_date', '<=', $toDate)
            ->orderBy('expense_date')
            ->get();

        $totalExpenses = Decimal::sum($expenses->pluck('amount'), 2);
        $netProfit = Decimal::sub($grossProfit, $totalExpenses, 2);

        $expenseRows = [];
        foreach ($expenses as $expense) {
            $expenseRows[] = [
                $expense->expense_date->format('Y-m-d'),
                $expense->category,
                $expense->payment_method ?? 'cash',
                $expense->description ?? '-',
                (float) Decimal::money($expense->amount),
            ];
        }

        return [
            'title' => 'Profit & Loss Statement (P&L)',
            'subtitle' => "Period: {$fromDate} to {$toDate}",
            'summary' => [
                'Sales Revenue (Rs)' => Decimal::format($totalRevenue, 2),
                'Settled Supplier Payables (Rs)' => Decimal::format($cogs, 2),
                'Gross Profit / Commission (Rs)' => Decimal::format($grossProfit, 2),
                'Operating Expenses (Rs)' => Decimal::format($totalExpenses, 2),
                'Net Profit / Loss (Rs)' => Decimal::format($netProfit, 2),
            ],
            'sheets' => [[
                'name' => 'Operating Expenses',
                'headers' => ['Date', 'Category', 'Method', 'Description', 'Amount (Rs)'],
                'rows' => $expenseRows,
            ]],
        ];
    }

    protected function buildCashBookDataset(string $fromDate, string $toDate): array
    {
        $entries = CashTransaction::with('creator')
            ->whereDate('transaction_date', '>=', $fromDate)
            ->whereDate('transaction_date', '<=', $toDate)
            ->orderBy('transaction_date')
            ->orderBy('id')
            ->get();

        $cashIn = Decimal::sum($entries->where('type', 'in')->pluck('amount'), 2);
        $cashOut = Decimal::sum($entries->where('type', 'out')->pluck('amount'), 2);
        $net = Decimal::sub($cashIn, $cashOut, 2);

        $rows = [];
        foreach ($entries as $tx) {
            $rows[] = [
                $tx->transaction_date->format('Y-m-d H:i'),
                strtoupper($tx->type),
                $tx->category,
                $tx->description ?? '-',
                $tx->creator?->name ?? 'System',
                (float) Decimal::money($tx->amount),
            ];
        }

        return [
            'title' => 'Cash Book Ledger Report',
            'subtitle' => "Period: {$fromDate} to {$toDate}",
            'summary' => [
                'Entries Count' => (string) $entries->count(),
                'Total Cash In (Rs)' => Decimal::format($cashIn, 2),
                'Total Cash Out (Rs)' => Decimal::format($cashOut, 2),
                'Net Cash Movement (Rs)' => Decimal::format($net, 2),
            ],
            'sheets' => [[
                'name' => 'Cash Transactions',
                'headers' => ['Date', 'Direction', 'Category', 'Description', 'Recorded By', 'Amount (Rs)'],
                'rows' => $rows,
            ]],
        ];
    }

    protected function buildAuditDataset(): array
    {
        $logs = AuditLog::with('user')->latest('created_at')->take(200)->get();
        $rows = [];
        foreach ($logs as $log) {
            $rows[] = [
                optional($log->created_at)->format('Y-m-d H:i:s') ?? '-',
                $log->user?->name ?? 'System',
                $log->action,
                $log->description ?? '-',
            ];
        }

        return [
            'title' => 'System Audit Logs Report',
            'subtitle' => 'Latest ' . count($rows) . ' Events',
            'summary' => [
                'Total Events Exported' => (string) count($rows),
            ],
            'sheets' => [[
                'name' => 'Audit Logs',
                'headers' => ['Timestamp', 'User', 'Action', 'Description'],
                'rows' => $rows,
            ]],
        ];
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CashTransaction;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceivingItem;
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
            'inventory' => $this->buildInventoryDataset(),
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
                ->where(function ($q) {
                    $q->where(fn ($sub) => $sub->where('sale_type', 'unweighed')->where('settlement_status', 'open'))
                      ->orWhereHas('batch', fn ($sub) => $sub->where('intake_mode', 'unweighed')->where('settlement_status', 'open'));
                })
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
                'COGS (Rs)' => Decimal::format($cogs, 2),
                'Gross Profit (Rs)' => Decimal::format($grossProfit, 2),
                'Pending Unweighed Consignment Sales (Rs)' => Decimal::format($pendingConsignment, 2),
                'Discounts (Rs)' => Decimal::format($totalDiscounts, 2),
            ],
            'sheets' => [[
                'name' => 'Sales Invoices',
                'headers' => ['Invoice #', 'Sold At', 'Customer', 'Status', 'Subtotal (Rs)', 'Discount (Rs)', 'Total (Rs)', 'Paid (Rs)', 'Balance (Rs)'],
                'rows' => $rows,
            ]],
        ];
    }

    protected function buildInventoryDataset(): array
    {
        $batches = StockReceivingItem::with(['product.unit', 'farmer'])->orderBy('id')->get();
        $totalUnits = Decimal::sum($batches->pluck('remaining_quantity'), 3);
        $costVal = Decimal::zero(2);
        $retailVal = Decimal::zero(2);

        $rows = [];
        foreach ($batches as $batch) {
            $rem = $batch->remaining_quantity;
            $batchCost = Decimal::mul($rem, $batch->buying_price, 2);
            $batchRetail = Decimal::mul($rem, $batch->selling_price, 2);
            $costVal = Decimal::add($costVal, $batchCost, 2);
            $retailVal = Decimal::add($retailVal, $batchRetail, 2);

            $rows[] = [
                '#' . $batch->id . ($batch->isOpenUnweighed() ? ' (Open Consignment)' : ''),
                $batch->product?->name ?? 'N/A',
                $batch->farmer?->name ?? 'N/A',
                $batch->product?->unit?->symbol ?? '',
                (float) $batch->quantity_received,
                (float) $batch->quantity_sold,
                (float) $rem,
                (float) Decimal::money($batch->buying_price),
                (float) Decimal::money($batch->selling_price),
                (float) $batchCost,
                (float) $batchRetail,
            ];
        }

        return [
            'title' => 'Inventory & Valuation Report',
            'subtitle' => 'As of ' . now()->format('Y-m-d H:i'),
            'summary' => [
                'Total Batches' => (string) $batches->count(),
                'Remaining Units' => Decimal::format($totalUnits, 3),
                'Cost Valuation (Rs)' => Decimal::format($costVal, 2),
                'Retail Valuation (Rs)' => Decimal::format($retailVal, 2),
            ],
            'sheets' => [[
                'name' => 'Stock Batches',
                'headers' => ['Batch', 'Product', 'Farmer', 'Unit', 'Received', 'Sold', 'Remaining', 'Buying Price', 'Selling Price', 'Cost Value (Rs)', 'Retail Value (Rs)'],
                'rows' => $rows,
            ]],
        ];
    }

    protected function buildFarmersDataset(): array
    {
        $farmers = Farmer::with(['ledgerEntries', 'batches', 'payments'])->orderBy('name')->get();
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
            'title' => 'Farmer Settlement & Balances Report',
            'subtitle' => 'As of ' . now()->format('Y-m-d H:i'),
            'summary' => [
                'Total Farmers' => (string) $farmers->count(),
                'Total Delivered Value (Rs)' => Decimal::format($totalSupplied, 2),
                'Total Paid to Farmers (Rs)' => Decimal::format($totalPaid, 2),
                'Outstanding Payable (Rs)' => Decimal::format($totalBalance, 2),
            ],
            'sheets' => [[
                'name' => 'Farmer Balances',
                'headers' => ['Farmer Name', 'Phone', 'Supplied Value (Rs)', 'Total Paid (Rs)', 'Balance Due (Rs)'],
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
                'Cost of Goods Sold (Rs)' => Decimal::format($cogs, 2),
                'Gross Profit (Rs)' => Decimal::format($grossProfit, 2),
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

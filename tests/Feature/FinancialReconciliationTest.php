<?php

namespace Tests\Feature;

use App\Livewire\Expenses\ExpenseList;
use App\Livewire\Reports\ReportIndex;
use App\Models\BankTransaction;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPaymentService;
use App\Services\FarmerPaymentService;
use App\Services\ReportExportService;
use App\Services\SalesService;
use App\Services\StockService;
use App\Services\TreasuryService;
use App\Support\Decimal;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FinancialReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_end_to_end_reconciliation_across_pos_grn_payments_expenses_treasury_and_reports(): void
    {
        foreach ([
            'view dashboard', 'manage pos', 'void sales', 'manage farmers',
            'manage farmer payments', 'manage stock', 'manage expenses',
            'view customers', 'manage customers', 'manage cash book',
            'close daily cash', 'manage bank register', 'view reports', 'export reports',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $role = Role::firstOrCreate(['name' => 'manager']);
        $role->syncPermissions(Permission::all());

        $mgr = User::create([
            'name' => 'Recon Manager',
            'email' => 'recon_mgr@market.com',
            'password' => bcrypt('password'),
        ]);
        $mgr->assignRole($role);
        $this->actingAs($mgr);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Veg', 'is_active' => true]);
        $farmer = Farmer::create(['name' => 'Recon Farmer', 'is_active' => true]);
        $customer = Customer::create(['name' => 'Recon Customer', 'credit_limit' => '50000.00', 'is_active' => true]);
        $product = Product::create(['name' => 'Leeks', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $stock = app(StockService::class);
        $farmerPayments = app(FarmerPaymentService::class);
        $sales = app(SalesService::class);
        $custPayments = app(CustomerPaymentService::class);
        $treasury = app(TreasuryService::class);
        $exports = app(ReportExportService::class);

        $today = now()->toDateString();

        // 1. GRN-1 credit: 20 * 100 = 2000 payable
        $grn1 = $stock->receive([
            'reference_no' => 'GRN-R1',
            'purchase_type' => 'credit',
            'items' => [['farmer_id' => $farmer->id, 'product_id' => $product->id, 'quantity_received' => '20.000', 'buying_price' => '100.00', 'selling_price' => '150.00']],
        ], $mgr->id);

        // GRN-2 partial cash: 10 * 120 = 1200 total, 500 paid cash -> 700 payable
        $stock->receive([
            'reference_no' => 'GRN-R2',
            'purchase_type' => 'partial',
            'payment_method' => 'cash',
            'paid_amount' => '500.00',
            'items' => [['farmer_id' => $farmer->id, 'product_id' => $product->id, 'quantity_received' => '10.000', 'buying_price' => '120.00', 'selling_price' => '180.00']],
        ], $mgr->id);

        // GRN-3 paid bank: 5 * 80 = 400 paid via bank -> 0 payable
        $stock->receive([
            'reference_no' => 'GRN-R3',
            'purchase_type' => 'paid',
            'payment_method' => 'bank',
            'items' => [['farmer_id' => $farmer->id, 'product_id' => $product->id, 'quantity_received' => '5.000', 'buying_price' => '80.00', 'selling_price' => '120.00']],
        ], $mgr->id);

        // 2. Farmer cheque payment: 700.00
        $farmerPayments->recordPayment([
            'farmer_id' => $farmer->id,
            'amount' => '700.00',
            'method' => 'cheque',
            'reference' => 'FCHQ-1',
        ], $mgr->id);

        $farmer->refresh();
        $this->assertSame('3600.00', $farmer->total_received);
        $this->assertSame('1600.00', $farmer->total_paid);
        $this->assertSame('2000.00', $farmer->balance);

        $batch1 = $grn1->items->first();

        // 3. POS Cash Sale: 5 * 150 = 750 (COGS = 500)
        $sales->checkout([
            'items' => [['batch_id' => $batch1->id, 'quantity' => '5.000', 'unit_price' => '150.00']],
            'paid_amount' => '750.00',
            'payment_method' => 'cash',
        ], $mgr->id);

        // 4. POS Credit Sale 1: 6 * 150 = 900, 200 cash down, 700 balance (COGS = 600)
        $invCr1 = $sales->checkout([
            'customer_id' => $customer->id,
            'items' => [['batch_id' => $batch1->id, 'quantity' => '6.000', 'unit_price' => '150.00']],
            'paid_amount' => '200.00',
            'payment_method' => 'credit',
            'down_payment_method' => 'cash',
        ], $mgr->id);

        // POS Credit Sale 2: 4 * 150 = 600 credit (COGS = 400)
        $invCr2 = $sales->checkout([
            'customer_id' => $customer->id,
            'items' => [['batch_id' => $batch1->id, 'quantity' => '4.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $mgr->id);

        // 5. Customer repays 1000 via bank FIFO (700 closes CR1, 300 goes to CR2)
        $custPayments->recordPayment([
            'customer_id' => $customer->id,
            'amount' => '1000.00',
            'method' => 'bank',
            'reference' => 'CR-BNK-1',
        ], $mgr->id);

        // 6. Void CR1 (reverses 200 cash + 700 bank allocation; leaves CR2 with 300 balance)
        $sales->void($invCr1->id, $mgr->id, 'Cancelled batch order');
        $this->assertSame('300.00', $customer->fresh()->balance);
        $this->assertSame('300.00', (string) $invCr2->fresh()->balance_amount);

        // 7. Expense 150 cash + Manual opening float 2000 + Bank deposit 1000
        Livewire::test(ExpenseList::class)
            ->call('openModal')
            ->set('expense_date', $today)
            ->set('category', 'Transport')
            ->set('amount', '150.00')
            ->set('payment_method', 'cash')
            ->call('saveExpense')
            ->assertHasNoErrors();

        $treasury->recordManualCashEntry([
            'transaction_date' => $today . ' 07:00:00',
            'type' => 'in',
            'category' => 'opening_float',
            'amount' => '2000.00',
        ], $mgr->id);

        $treasury->recordManualCashEntry([
            'transaction_date' => $today . ' 16:00:00',
            'type' => 'out',
            'category' => 'deposit_to_bank',
            'amount' => '1000.00',
            'bank_name' => 'BOC',
            'reference' => 'DEP-99',
        ], $mgr->id);

        // 8. Reconcile Cash Book & Closing
        $cashIn = Decimal::sum(CashTransaction::where('type', 'in')->pluck('amount'), 2);
        $cashOut = Decimal::sum(CashTransaction::where('type', 'out')->pluck('amount'), 2);
        $cashNet = Decimal::sub($cashIn, $cashOut, 2);

        $this->assertSame('2950.00', $cashIn);  // 750 + 200 + 2000
        $this->assertSame('1850.00', $cashOut); // 500 + 200 + 150 + 1000
        $this->assertSame('1100.00', $cashNet);

        $closing = $treasury->closeDay($today, '1100.00', 'Balanced', $mgr->id);
        $this->assertSame('1100.00', (string) $closing->expected_cash);
        $this->assertSame('0.00', (string) $closing->variance);

        // 9. Reconcile Bank Register
        $bankIn = Decimal::sum(BankTransaction::where('type', 'in')->pluck('amount'), 2);
        $bankOut = Decimal::sum(BankTransaction::where('type', 'out')->pluck('amount'), 2);
        $this->assertSame('2000.00', $bankIn);  // 1000 customer + 1000 cash deposit
        $this->assertSame('1800.00', $bankOut); // 400 GRN-3 + 700 farmer chq + 700 CR1 void

        // 10. Reconcile Financial Reports & Exports against Ledgers
        $salesReport = $exports->buildReportDataset('sales', $today, $today, $mgr->id);
        $this->assertSame('2', $salesReport['summary']['Completed Invoices']);
        $this->assertSame('1', $salesReport['summary']['Voided Invoices']);
        $this->assertSame('1,350.00', $salesReport['summary']['Total Revenue (Rs)']);
        $this->assertSame('900.00', $salesReport['summary']['COGS (Rs)']);
        $this->assertSame('450.00', $salesReport['summary']['Gross Profit (Rs)']);

        $pnlReport = $exports->buildReportDataset('pnl', $today, $today, $mgr->id);
        $this->assertSame('1,350.00', $pnlReport['summary']['Sales Revenue (Rs)']);
        $this->assertSame('900.00', $pnlReport['summary']['Cost of Goods Sold (Rs)']);
        $this->assertSame('450.00', $pnlReport['summary']['Gross Profit (Rs)']);
        $this->assertSame('150.00', $pnlReport['summary']['Operating Expenses (Rs)']);
        $this->assertSame('300.00', $pnlReport['summary']['Net Profit / Loss (Rs)']);

        $farmerReport = $exports->buildReportDataset('farmers', $today, $today, $mgr->id);
        $this->assertSame('3,600.00', $farmerReport['summary']['Total Delivered Value (Rs)']);
        $this->assertSame('1,600.00', $farmerReport['summary']['Total Paid to Farmers (Rs)']);
        $this->assertSame('2,000.00', $farmerReport['summary']['Outstanding Payable (Rs)']);

        $cashReport = $exports->buildReportDataset('cashbook', $today, $today, $mgr->id);
        $this->assertSame('2,950.00', $cashReport['summary']['Total Cash In (Rs)']);
        $this->assertSame('1,850.00', $cashReport['summary']['Total Cash Out (Rs)']);
        $this->assertSame('1,100.00', $cashReport['summary']['Net Cash Movement (Rs)']);

        // Livewire ReportIndex UI matches exported values identically
        Livewire::test(ReportIndex::class)
            ->set('fromDate', $today)
            ->set('toDate', $today)
            ->assertViewHas('totalRevenue', '1350.00')
            ->assertViewHas('cogs', '900.00')
            ->assertViewHas('grossProfit', '450.00')
            ->assertViewHas('periodExpenses', '150.00')
            ->assertViewHas('netOperatingProfit', '300.00')
            ->assertViewHas('totalFarmerDelivered', '3600.00')
            ->assertViewHas('totalFarmerPaid', '1600.00')
            ->assertViewHas('totalFarmerPayable', '2000.00');
    }
}

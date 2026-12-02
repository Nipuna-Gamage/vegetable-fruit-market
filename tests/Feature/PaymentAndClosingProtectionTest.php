<?php

namespace Tests\Feature;

use App\Livewire\Expenses\ExpenseList;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DailyCashClosing;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPaymentService;
use App\Services\FarmerPaymentService;
use App\Services\SalesService;
use App\Services\StockService;
use App\Services\TreasuryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PaymentAndClosingProtectionTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected Farmer $farmer;
    protected Customer $customer;
    protected Product $product;
    protected StockReceivingItem $batch;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'view dashboard',
            'manage pos',
            'void sales',
            'manage farmers',
            'manage farmer payments',
            'manage stock',
            'manage expenses',
            'view customers',
            'manage customers',
            'manage cash book',
            'close daily cash',
            'manage bank register',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $role = Role::firstOrCreate(['name' => 'manager']);
        $role->syncPermissions([
            'view dashboard', 'manage pos', 'void sales', 'manage farmers',
            'manage farmer payments', 'manage stock', 'manage expenses',
            'view customers', 'manage customers', 'manage cash book',
            'close daily cash', 'manage bank register',
        ]);

        $this->manager = User::create([
            'name' => 'Protection Manager',
            'email' => 'prot_mgr@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($role);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Produce', 'is_active' => true]);
        $this->farmer = Farmer::create(['name' => 'Protected Farmer', 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Protected Buyer', 'credit_limit' => '25000.00', 'is_active' => true]);
        $this->product = Product::create(['name' => 'Cabbage', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-PROT-01',
            'received_at' => now()->subDays(2),
            'purchase_type' => 'credit',
            'total_cost' => '10000.00',
            'paid_amount' => '0.00',
            'balance_amount' => '10000.00',
            'created_by' => $this->manager->id,
        ]);

        $this->batch = $grn->items()->create([
            'farmer_id' => $this->farmer->id,
            'product_id' => $this->product->id,
            'quantity_received' => '100.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '100.00',
            'selling_price' => '150.00',
        ]);

        FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'source_type' => StockReceivingItem::class,
            'source_id' => $this->batch->id,
            'debit' => '0.00',
            'credit' => '10000.00',
            'entry_date' => now()->subDays(2)->toDateString(),
            'description' => 'Prior credit stock',
            'created_by' => $this->manager->id,
        ]);
    }

    public function test_unsupported_payment_method_other_is_rejected_everywhere(): void
    {
        $sales = app(SalesService::class);
        $farmerPayments = app(FarmerPaymentService::class);
        $customerPayments = app(CustomerPaymentService::class);
        $stock = app(StockService::class);
        $treasury = app(TreasuryService::class);

        try {
            $sales->checkout([
                'items' => [['batch_id' => $this->batch->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
                'paid_amount' => '300.00',
                'payment_method' => 'other',
            ], $this->manager->id);
            $this->fail('SalesService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertSame('0.000', $this->batch->fresh()->quantity_sold);
        }

        try {
            $farmerPayments->recordPayment([
                'farmer_id' => $this->farmer->id,
                'amount' => '100.00',
                'method' => 'other',
            ], $this->manager->id);
            $this->fail('FarmerPaymentService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertSame(0, \App\Models\FarmerPayment::count());
        }

        // Give customer debt for payment attempt
        $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        try {
            $customerPayments->recordPayment([
                'customer_id' => $this->customer->id,
                'amount' => '100.00',
                'method' => 'other',
            ], $this->manager->id);
            $this->fail('CustomerPaymentService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertSame(0, \App\Models\CustomerPayment::count());
        }

        try {
            $stock->receive([
                'reference_no' => 'GRN-BAD-METHOD',
                'purchase_type' => 'paid',
                'payment_method' => 'other',
                'items' => [[
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '2.000',
                    'buying_price' => '100.00',
                    'selling_price' => '150.00',
                ]],
            ], $this->manager->id);
            $this->fail('StockService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertDatabaseMissing('stock_receivings', ['reference_no' => 'GRN-BAD-METHOD']);
        }

        try {
            $treasury->postPaymentMovement('other', 'in', 'sale', '50.00', now(), 'Bad', null, null, null, $this->manager->id);
            $this->fail('TreasuryService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertTrue(true);
        }

        $this->actingAs($this->manager);
        Livewire::test(ExpenseList::class)
            ->call('openModal')
            ->set('amount', '50.00')
            ->set('payment_method', 'other')
            ->call('saveExpense')
            ->assertHasErrors('payment_method');
    }

    public function test_pos_credit_with_partial_down_payment_reconciles_to_treasury(): void
    {
        $sales = app(SalesService::class);
        $sale = $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
            'paid_amount' => '400.00',
            'payment_method' => 'credit',
            'down_payment_method' => 'bank',
            'reference' => 'DP-01',
        ], $this->manager->id);

        $this->assertSame('400.00', (string) $sale->paid_amount);
        $this->assertSame('1100.00', (string) $sale->balance_amount);
        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'in',
            'channel' => 'bank',
            'category' => 'sale',
            'amount' => 400.00,
            'reference' => 'DP-01',
        ]);
    }

    public function test_closed_daily_cash_blocks_all_cash_operations_and_rolls_back_atomically(): void
    {
        $sales = app(SalesService::class);
        $treasury = app(TreasuryService::class);
        $farmerPayments = app(FarmerPaymentService::class);
        $customerPayments = app(CustomerPaymentService::class);
        $stock = app(StockService::class);

        $today = now()->toDateString();

        // Record an open cash sale and a credit sale earlier today BEFORE closing
        $openCashSale = $sales->checkout([
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '4.000', 'unit_price' => '150.00']],
            'paid_amount' => '600.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $openCreditSale = $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '6.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $closing = $treasury->closeDay($today, '600.00', 'Drawer closed', $this->manager->id);
        $this->assertSame('600.00', (string) $closing->expected_cash);

        $qtySoldBefore = $this->batch->fresh()->quantity_sold;

        // 1) POS cash sale on closed date blocked & rolled back
        try {
            $sales->checkout([
                'items' => [['batch_id' => $this->batch->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
                'paid_amount' => '300.00',
                'payment_method' => 'cash',
            ], $this->manager->id);
            $this->fail('Expected cash POS checkout after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame($qtySoldBefore, $this->batch->fresh()->quantity_sold);
        }

        // 2) Voiding earlier cash sale (cash refund today) blocked & rolled back
        try {
            $sales->void($openCashSale->id, $this->manager->id, 'Late void attempt');
            $this->fail('Expected cash void refund after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame('completed', $openCashSale->fresh()->status);
            $this->assertSame($qtySoldBefore, $this->batch->fresh()->quantity_sold);
        }

        // 3) Farmer cash payout blocked & rolled back
        try {
            $farmerPayments->recordPayment([
                'farmer_id' => $this->farmer->id,
                'amount' => '500.00',
                'method' => 'cash',
            ], $this->manager->id);
            $this->fail('Expected farmer cash payment after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame('10000.00', $this->farmer->fresh()->balance);
        }

        // 4) Customer cash collection blocked & rolled back
        try {
            $customerPayments->recordPayment([
                'customer_id' => $this->customer->id,
                'amount' => '500.00',
                'method' => 'cash',
            ], $this->manager->id);
            $this->fail('Expected customer cash payment after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame('900.00', $this->customer->fresh()->balance);
        }

        // 5) GRN paid in cash blocked & rolled back
        try {
            $stock->receive([
                'reference_no' => 'GRN-CLOSED-CASH',
                'purchase_type' => 'paid',
                'payment_method' => 'cash',
                'items' => [[
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '3.000',
                    'buying_price' => '100.00',
                    'selling_price' => '150.00',
                ]],
            ], $this->manager->id);
            $this->fail('Expected cash GRN after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertDatabaseMissing('stock_receivings', ['reference_no' => 'GRN-CLOSED-CASH']);
        }

        // 6) Cash expense via Livewire blocked & rolled back
        $this->actingAs($this->manager);
        Livewire::test(ExpenseList::class)
            ->call('openModal')
            ->set('expense_date', $today)
            ->set('category', 'Transport')
            ->set('amount', '120.00')
            ->set('payment_method', 'cash')
            ->call('saveExpense')
            ->assertHasErrors('amount');
        $this->assertSame(0, Expense::count());

        // 7) Bank / card / cheque operations on today STILL succeed even though cash drawer is closed
        $cardSale = $sales->checkout([
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
            'paid_amount' => '300.00',
            'payment_method' => 'card',
        ], $this->manager->id);
        $this->assertSame('completed', $cardSale->status);

        $customerPayments->recordPayment([
            'customer_id' => $this->customer->id,
            'sale_id' => $openCreditSale->id,
            'amount' => '400.00',
            'method' => 'bank',
            'reference' => 'EFT-99',
        ], $this->manager->id);
        $this->assertSame('500.00', $this->customer->fresh()->balance);

        // 8) Historical closed record remains unchanged and duplicate closing is prevented
        $this->assertSame('600.00', (string) DailyCashClosing::whereDate('closing_date', $today)->firstOrFail()->expected_cash);

        $this->expectException(ValidationException::class);
        $treasury->closeDay($today, '600.00', 'Duplicate', $this->manager->id);
    }
}

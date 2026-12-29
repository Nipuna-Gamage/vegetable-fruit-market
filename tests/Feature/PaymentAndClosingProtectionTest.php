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
use App\Models\Sale;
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
        $this->farmer->suppliedProducts()->sync([$this->product->id]);

        FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'debit' => '0.00',
            'credit' => '10000.00',
            'entry_date' => now()->subDays(2)->toDateString(),
            'description' => 'Prior supplier credit balance',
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
                'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
                'paid_amount' => '300.00',
                'payment_method' => 'other',
            ], $this->manager->id);
            $this->fail('SalesService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertSame(0, Sale::count());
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

        $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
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
            $stock->settleUnweighedSupplierSales($this->farmer->id, $this->product->id, [
                'settlement_mode' => 'commission',
                'commission_rate' => '10.00',
                'pay_now' => true,
                'payment_method' => 'other',
                'pay_amount' => '100.00',
            ], $this->manager->id);
            $this->fail('StockService must reject unsupported method other');
        } catch (ValidationException $e) {
            $this->assertSame(0, \App\Models\FarmerPayment::count());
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
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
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

        $openCashSale = $sales->checkout([
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '4.000', 'unit_price' => '150.00']],
            'paid_amount' => '600.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $openCreditSale = $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '6.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $closing = $treasury->closeDay($today, '600.00', 'Drawer closed', $this->manager->id);
        $this->assertSame('600.00', (string) $closing->expected_cash);

        $salesCountBefore = Sale::count();

        try {
            $sales->checkout([
                'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
                'paid_amount' => '300.00',
                'payment_method' => 'cash',
            ], $this->manager->id);
            $this->fail('Expected cash POS checkout after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame($salesCountBefore, Sale::count());
        }

        try {
            $sales->void($openCashSale->id, $this->manager->id, 'Late void attempt');
            $this->fail('Expected cash void refund after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame('completed', $openCashSale->fresh()->status);
        }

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

        try {
            $stock->settleUnweighedSupplierSales($this->farmer->id, $this->product->id, [
                'settlement_mode' => 'commission',
                'commission_rate' => '10.00',
                'pay_now' => true,
                'payment_method' => 'cash',
                'pay_amount' => '500.00',
            ], $this->manager->id);
            $this->fail('Expected cash supplier settlement payout after day close to be blocked');
        } catch (ValidationException $e) {
            $this->assertSame('10000.00', $this->farmer->fresh()->balance);
        }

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

        $cardSale = $sales->checkout([
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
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

        $this->assertSame('600.00', (string) DailyCashClosing::whereDate('closing_date', $today)->firstOrFail()->expected_cash);

        $this->expectException(ValidationException::class);
        $treasury->closeDay($today, '600.00', 'Duplicate', $this->manager->id);
    }
}

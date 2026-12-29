<?php

namespace Tests\Feature;

use App\Livewire\Credit\CreditManagement;
use App\Livewire\Pos\CreateSale;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPaymentService;
use App\Services\SalesService;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CreditManagementTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected User $stockOnlyUser;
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
            'view customers',
            'manage customers',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions([
            'view dashboard', 'manage pos', 'void sales', 'manage farmers',
            'manage farmer payments', 'manage stock', 'view customers', 'manage customers',
        ]);

        $stockRole = Role::firstOrCreate(['name' => 'stock_clerk']);
        $stockRole->syncPermissions(['manage stock']);

        $this->manager = User::create([
            'name' => 'Credit Manager',
            'email' => 'credit_mgr@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($managerRole);

        $this->stockOnlyUser = User::create([
            'name' => 'Stock Only',
            'email' => 'stock_only@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->stockOnlyUser->assignRole($stockRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Veg', 'is_active' => true]);
        $this->farmer = Farmer::create(['name' => 'Credit Farmer', 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Credit Buyer', 'credit_limit' => '25000.00', 'is_active' => true]);
        $this->product = Product::create(['name' => 'Beans', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $this->farmer->suppliedProducts()->sync([$this->product->id]);

        FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'debit' => '0.00',
            'credit' => '5000.00',
            'entry_date' => now()->toDateString(),
            'description' => 'Prior supplier settlement balance',
            'created_by' => $this->manager->id,
        ]);
    }

    public function test_walk_in_credit_sale_without_customer_is_rejected(): void
    {
        $salesService = app(SalesService::class);

        $this->expectException(ValidationException::class);
        $salesService->checkout([
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);
    }

    public function test_pos_credit_sale_and_fifo_invoice_settlement(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(CreateSale::class)
            ->call('selectProduct', $this->product->id)
            ->call('selectFarmer', $this->farmer->id)
            ->set('entryQuantity', '10.000')
            ->set('entryUnitPrice', '150.00')
            ->call('addEntryToCart')
            ->set('customerId', $this->customer->id)
            ->set('paymentMethod', 'credit')
            ->set('paidAmount', '0.00')
            ->call('checkout')
            ->assertHasNoErrors();

        $sale1 = Sale::orderBy('id')->firstOrFail();
        $this->assertSame('1500.00', (string) $sale1->balance_amount);
        $this->assertSame('1500.00', $this->customer->fresh()->balance);

        $sale2 = app(SalesService::class)->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '4.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $this->assertSame('2100.00', $this->customer->fresh()->balance);

        app(CustomerPaymentService::class)->recordPayment([
            'customer_id' => $this->customer->id,
            'amount' => '1700.00',
            'method' => 'cash',
        ], $this->manager->id);

        $this->assertSame('0.00', (string) $sale1->fresh()->balance_amount);
        $this->assertSame('1500.00', (string) $sale1->fresh()->paid_amount);
        $this->assertSame('400.00', (string) $sale2->fresh()->balance_amount);
        $this->assertSame('200.00', (string) $sale2->fresh()->paid_amount);
        $this->assertSame('400.00', $this->customer->fresh()->balance);

        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'in',
            'category' => 'customer_payment',
            'amount' => 1700.00,
        ]);
    }

    public function test_stock_only_user_cannot_pay_supplier_during_settlement_without_payment_permission(): void
    {
        app(SalesService::class)->checkout([
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
            'paid_amount' => '1500.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $this->expectException(AuthorizationException::class);
        app(StockService::class)->settleUnweighedSupplierSales($this->farmer->id, $this->product->id, [
            'settlement_mode' => 'commission',
            'commission_rate' => '10.00',
            'pay_now' => true,
            'payment_method' => 'cash',
            'pay_amount' => '1350.00',
        ], $this->stockOnlyUser->id);
    }

    public function test_credit_management_hub_collects_receivables_and_pays_payables(): void
    {
        $this->actingAs($this->manager);

        $sale = app(SalesService::class)->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $this->get('/credits')->assertStatus(200)->assertSee('Credit Buyer');

        Livewire::test(CreditManagement::class)
            ->call('openCollectModal', $this->customer->id, $sale->id)
            ->set('collectAmount', '1000.00')
            ->set('collectMethod', 'cash')
            ->call('submitCustomerPayment')
            ->assertHasNoErrors();

        $this->assertSame('500.00', (string) $sale->fresh()->balance_amount);
        $this->assertSame('500.00', $this->customer->fresh()->balance);

        Livewire::test(CreditManagement::class)
            ->call('setTab', 'payables')
            ->assertSee('Credit Farmer')
            ->assertSee('Beans')
            ->call('openPayFarmerModal', $this->farmer->id)
            ->set('payFarmerAmount', '2000.00')
            ->set('payFarmerMethod', 'cash')
            ->call('submitFarmerPayment')
            ->assertHasNoErrors();

        $this->assertSame('3000.00', $this->farmer->fresh()->balance);

        $this->actingAs($this->stockOnlyUser);
        $this->get('/credits')->assertStatus(403);
    }
}

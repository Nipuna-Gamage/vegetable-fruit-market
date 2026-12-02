<?php

namespace Tests\Feature;

use App\Livewire\Credit\CreditManagement;
use App\Livewire\Pos\CreateSale;
use App\Livewire\Stock\CreateReceiving;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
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

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-CR-001',
            'received_at' => now(),
            'purchase_type' => 'credit',
            'total_cost' => '5000.00',
            'paid_amount' => '0.00',
            'balance_amount' => '5000.00',
            'created_by' => $this->manager->id,
        ]);

        $this->batch = $grn->items()->create([
            'farmer_id' => $this->farmer->id,
            'product_id' => $this->product->id,
            'quantity_received' => '50.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '100.00',
            'selling_price' => '150.00',
        ]);

        \App\Models\FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'source_type' => StockReceivingItem::class,
            'source_id' => $this->batch->id,
            'debit' => '0.00',
            'credit' => '5000.00',
            'entry_date' => now()->toDateString(),
            'description' => 'Initial credit GRN',
            'created_by' => $this->manager->id,
        ]);
    }

    public function test_walk_in_credit_sale_without_customer_is_rejected(): void
    {
        $salesService = app(SalesService::class);

        $this->expectException(ValidationException::class);
        $salesService->checkout([
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '2.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);
    }

    public function test_pos_credit_sale_and_fifo_invoice_settlement(): void
    {
        $this->actingAs($this->manager);

        // Create credit sale #1 via Livewire POS (10 * 150 = 1500 credit)
        Livewire::test(CreateSale::class)
            ->call('addBatch', $this->batch->id)
            ->set('cart.' . $this->batch->id . '.quantity', '10.000')
            ->set('customerId', $this->customer->id)
            ->set('paymentMethod', 'credit')
            ->set('paidAmount', '0.00')
            ->call('checkout')
            ->assertHasNoErrors();

        $sale1 = Sale::orderBy('id')->firstOrFail();
        $this->assertSame('1500.00', (string) $sale1->balance_amount);
        $this->assertSame('1500.00', $this->customer->fresh()->balance);

        // Create credit sale #2 via service (4 * 150 = 600 credit)
        $sale2 = app(SalesService::class)->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '4.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $this->assertSame('2100.00', $this->customer->fresh()->balance);

        // Collect 1700 FIFO: should close sale1 (1500) and reduce sale2 balance to 400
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

    public function test_grn_credit_partial_and_paid_purchase_modes(): void
    {
        $this->actingAs($this->manager);

        // 1) Partial payment GRN via Livewire: 10 kg * 100 = 1000 cost, 300 paid now, 700 payable
        Livewire::test(CreateReceiving::class)
            ->set('reference_no', 'GRN-PART-01')
            ->set('purchase_type', 'partial')
            ->set('payment_method', 'cash')
            ->set('paid_amount', '300.00')
            ->set('items', [[
                'farmer_id' => $this->farmer->id,
                'product_id' => $this->product->id,
                'quantity_received' => '10.000',
                'buying_price' => '100.00',
                'selling_price' => '140.00',
            ]])
            ->call('saveReceiving')
            ->assertHasNoErrors();

        $partialGrn = StockReceiving::where('reference_no', 'GRN-PART-01')->firstOrFail();
        $this->assertSame('partial', $partialGrn->purchase_type);
        $this->assertSame('1000.00', (string) $partialGrn->total_cost);
        $this->assertSame('300.00', (string) $partialGrn->paid_amount);
        $this->assertSame('700.00', (string) $partialGrn->balance_amount);

        // Farmer balance started at 5000 + 700 unpaid = 5700
        $this->assertSame('5700.00', $this->farmer->fresh()->balance);
        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'out',
            'category' => 'farmer_payment',
            'amount' => 300.00,
        ]);

        // 2) Full paid GRN: 5 kg * 100 = 500 cost, 500 paid immediately via bank -> farmer balance unchanged at 5700
        app(StockService::class)->receive([
            'reference_no' => 'GRN-PAID-01',
            'purchase_type' => 'paid',
            'payment_method' => 'bank',
            'items' => [[
                'farmer_id' => $this->farmer->id,
                'product_id' => $this->product->id,
                'quantity_received' => '5.000',
                'buying_price' => '100.00',
                'selling_price' => '140.00',
            ]],
        ], $this->manager->id);

        $paidGrn = StockReceiving::where('reference_no', 'GRN-PAID-01')->firstOrFail();
        $this->assertSame('paid', $paidGrn->purchase_type);
        $this->assertSame('500.00', (string) $paidGrn->paid_amount);
        $this->assertSame('0.00', (string) $paidGrn->balance_amount);
        $this->assertSame('5700.00', $this->farmer->fresh()->balance);
        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'out',
            'channel' => 'bank',
            'category' => 'farmer_payment',
            'amount' => 500.00,
        ]);
    }

    public function test_stock_only_user_cannot_issue_paid_grn_without_payment_permission(): void
    {
        $this->expectException(AuthorizationException::class);
        app(StockService::class)->receive([
            'reference_no' => 'GRN-UNAUTH-01',
            'purchase_type' => 'paid',
            'payment_method' => 'cash',
            'items' => [[
                'farmer_id' => $this->farmer->id,
                'product_id' => $this->product->id,
                'quantity_received' => '2.000',
                'buying_price' => '100.00',
                'selling_price' => '140.00',
            ]],
        ], $this->stockOnlyUser->id);
    }

    public function test_credit_management_hub_collects_receivables_and_pays_payables(): void
    {
        $this->actingAs($this->manager);

        $sale = app(SalesService::class)->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $this->get('/credits')->assertStatus(200)->assertSee('Credit Buyer');

        // Collect customer receivable via CreditManagement Livewire
        Livewire::test(CreditManagement::class)
            ->call('openCollectModal', $this->customer->id, $sale->id)
            ->set('collectAmount', '1000.00')
            ->set('collectMethod', 'cash')
            ->call('submitCustomerPayment')
            ->assertHasNoErrors();

        $this->assertSame('500.00', (string) $sale->fresh()->balance_amount);
        $this->assertSame('500.00', $this->customer->fresh()->balance);

        // Pay farmer payable via CreditManagement Livewire
        Livewire::test(CreditManagement::class)
            ->call('setTab', 'payables')
            ->call('openPayFarmerModal', $this->farmer->id)
            ->set('payFarmerAmount', '2000.00')
            ->set('payFarmerMethod', 'cash')
            ->call('submitFarmerPayment')
            ->assertHasNoErrors();

        $this->assertSame('3000.00', $this->farmer->fresh()->balance);

        // Unauthorized stock-only user blocked from /credits
        $this->actingAs($this->stockOnlyUser);
        $this->get('/credits')->assertStatus(403);
    }
}

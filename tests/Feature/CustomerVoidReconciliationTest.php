<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Customer;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPaymentService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerVoidReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected Customer $customer;
    protected Farmer $farmer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['view dashboard', 'manage pos', 'void sales', 'view customers', 'manage customers'] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $role = Role::firstOrCreate(['name' => 'manager']);
        $role->syncPermissions(['view dashboard', 'manage pos', 'void sales', 'view customers', 'manage customers']);

        $this->manager = User::create([
            'name' => 'Reconcile Manager',
            'email' => 'reconcile_mgr@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($role);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Veg', 'is_active' => true]);
        $this->farmer = Farmer::create(['name' => 'Farmer Rec', 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Retail Buyer', 'credit_limit' => '50000.00', 'is_active' => true]);
        $this->product = Product::create(['name' => 'Carrot', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $this->farmer->suppliedProducts()->sync([$this->product->id]);
    }

    public function test_voiding_one_invoice_after_multi_invoice_partial_payment_reconciles_accurately(): void
    {
        $sales = app(SalesService::class);
        $custPayments = app(CustomerPaymentService::class);

        $inv1 = $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '10.000', 'unit_price' => '200.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $inv2 = $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '15.000', 'unit_price' => '200.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);

        $this->assertSame('5000.00', $this->customer->fresh()->balance);

        $origPay = $custPayments->recordPayment([
            'customer_id' => $this->customer->id,
            'amount' => '3500.00',
            'method' => 'cash',
        ], $this->manager->id);

        $this->assertSame('1500.00', $this->customer->fresh()->balance);
        $this->assertSame('0.00', (string) $inv1->fresh()->balance_amount);
        $this->assertSame('1500.00', (string) $inv2->fresh()->balance_amount);

        $sales->void($inv1->id, $this->manager->id, 'Wrong weight on Invoice 1');

        $this->assertSame('voided', $inv1->fresh()->status);
        $this->assertSame('0.00', (string) $inv1->fresh()->paid_amount);
        $this->assertSame('0.00', (string) $inv1->fresh()->balance_amount);

        $this->assertSame('completed', $inv2->fresh()->status);
        $this->assertSame('1500.00', (string) $inv2->fresh()->paid_amount);
        $this->assertSame('1500.00', (string) $inv2->fresh()->balance_amount);

        $this->assertSame('1500.00', $this->customer->fresh()->balance);

        $this->assertNull($origPay->fresh()->voided_at);
        $this->assertDatabaseHas('customer_payments', [
            'id' => $origPay->id,
            'amount' => 3500.00,
            'entry_type' => 'payment',
        ]);
        $this->assertDatabaseHas('customer_payments', [
            'reversed_payment_id' => $origPay->id,
            'sale_id' => $inv1->id,
            'entry_type' => 'reversal',
            'amount' => -2000.00,
        ]);

        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'out',
            'category' => 'sale_void',
            'amount' => 2000.00,
        ]);

        $this->assertDatabaseHas('audit_logs', ['action' => 'customer.payment_reversed']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'sale.voided', 'subject_id' => $inv1->id]);

        $this->expectException(ValidationException::class);
        $sales->void($inv1->id, $this->manager->id, 'Duplicate void');
    }

    public function test_voiding_sale_with_checkout_cash_and_subsequent_bank_payment_reverses_both_registers(): void
    {
        $sales = app(SalesService::class);
        $custPayments = app(CustomerPaymentService::class);

        $inv = $sales->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['farmer_id' => $this->farmer->id, 'product_id' => $this->product->id, 'quantity' => '10.000', 'unit_price' => '200.00']],
            'paid_amount' => '500.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $p1 = $custPayments->recordPayment([
            'customer_id' => $this->customer->id,
            'sale_id' => $inv->id,
            'amount' => '700.00',
            'method' => 'bank',
            'reference' => 'TRX-10',
        ], $this->manager->id);

        $p2 = $custPayments->recordPayment([
            'customer_id' => $this->customer->id,
            'sale_id' => $inv->id,
            'amount' => '300.00',
            'method' => 'cheque',
            'reference' => 'CHQ-20',
        ], $this->manager->id);

        $this->assertSame('500.00', $this->customer->fresh()->balance);

        $sales->void($inv->id, $this->manager->id, 'Damaged crate returned');

        $this->assertSame('0.00', $this->customer->fresh()->balance);
        $this->assertNotNull($p1->fresh()->voided_at);
        $this->assertNotNull($p2->fresh()->voided_at);

        $this->assertDatabaseHas('cash_transactions', ['type' => 'out', 'category' => 'sale_void', 'amount' => 500.00]);
        $this->assertDatabaseHas('bank_transactions', ['type' => 'out', 'channel' => 'bank', 'category' => 'sale_void', 'amount' => 700.00]);
        $this->assertDatabaseHas('bank_transactions', ['type' => 'out', 'channel' => 'cheque', 'category' => 'sale_void', 'amount' => 300.00]);
    }
}

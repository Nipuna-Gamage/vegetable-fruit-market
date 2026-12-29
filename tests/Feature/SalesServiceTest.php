<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\Unit;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class SalesServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $manager;
    protected Farmer $farmer1;
    protected Farmer $farmer2;
    protected Product $carrot;
    protected Product $tomato;

    protected function setUp(): void
    {
        parent::setUp();

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage pos', 'void sales', 'manage stock']);

        $this->user = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier_test@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->user->assignRole($cashierRole);

        $this->manager = User::create([
            'name' => 'Manager User',
            'email' => 'manager_sales@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($managerRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Vegetables', 'is_active' => true]);

        $this->farmer1 = Farmer::create(['name' => 'Farmer Kamal', 'nic' => '123456789V', 'is_active' => true]);
        $this->farmer2 = Farmer::create(['name' => 'Farmer Nimal', 'nic' => '987654321V', 'is_active' => true]);

        $this->carrot = Product::create(['name' => 'Carrots', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $this->tomato = Product::create(['name' => 'Tomatoes', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $this->farmer1->suppliedProducts()->sync([$this->carrot->id]);
        $this->farmer2->suppliedProducts()->sync([$this->tomato->id]);
    }

    public function test_multi_supplier_checkout_records_exact_supplier_product_items(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->carrot->id, 'quantity' => '10.000', 'unit_price' => '150.00'],
                ['farmer_id' => $this->farmer2->id, 'product_id' => $this->tomato->id, 'quantity' => '5.000', 'unit_price' => '120.00'],
            ],
            'discount' => '50.00',
            'paid_amount' => '2050.00',
            'payment_method' => 'cash',
        ], $this->user->id);

        $this->assertInstanceOf(Sale::class, $sale);
        $this->assertSame('completed', $sale->status);
        $this->assertSame('2100.00', (string) $sale->subtotal);
        $this->assertSame('50.00', (string) $sale->discount);
        $this->assertSame('2050.00', (string) $sale->total);
        $this->assertSame('2050.00', (string) $sale->paid_amount);
        $this->assertSame('0.00', (string) $sale->balance_amount);
        $this->assertCount(2, $sale->items);

        $this->assertDatabaseHas('sale_items', [
            'sale_id' => $sale->id,
            'farmer_id' => $this->farmer1->id,
            'product_id' => $this->carrot->id,
            'quantity' => '10.000',
            'settlement_status' => 'open',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sale.created',
            'subject_type' => Sale::class,
            'subject_id' => $sale->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_unregistered_supplier_product_pair_is_rejected(): void
    {
        $salesService = app(SalesService::class);

        $this->expectException(ValidationException::class);
        $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->tomato->id, 'quantity' => '5.000', 'unit_price' => '120.00'],
            ],
            'paid_amount' => '600.00',
            'payment_method' => 'cash',
        ], $this->user->id);
    }

    public function test_inactive_supplier_is_rejected(): void
    {
        $this->farmer2->update(['is_active' => false]);
        $salesService = app(SalesService::class);

        $this->expectException(ValidationException::class);
        $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer2->id, 'product_id' => $this->tomato->id, 'quantity' => '5.000', 'unit_price' => '120.00'],
            ],
            'paid_amount' => '600.00',
            'payment_method' => 'cash',
        ], $this->user->id);
    }

    public function test_zero_price_or_invalid_discount_is_rejected(): void
    {
        $salesService = app(SalesService::class);

        $this->expectException(ValidationException::class);
        $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->carrot->id, 'quantity' => '1.000', 'unit_price' => '150.00'],
            ],
            'discount' => '200.00',
            'paid_amount' => '100.00',
            'payment_method' => 'cash',
        ], $this->user->id);
    }

    public function test_void_reversal_reverses_payments_and_creates_audit_log(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->carrot->id, 'quantity' => '15.000', 'unit_price' => '150.00'],
            ],
            'discount' => 0,
            'paid_amount' => '2250.00',
            'payment_method' => 'cash',
        ], $this->user->id);

        $reason = 'Customer order cancelled at cash counter';
        $voidedSale = $salesService->void($sale->id, $this->manager->id, $reason);

        $this->assertEquals('voided', $voidedSale->status);
        $this->assertEquals($reason, $voidedSale->void_reason);
        $this->assertEquals($this->manager->id, $voidedSale->voided_by);
        $this->assertEquals('0.00', $voidedSale->paid_amount);
        $this->assertEquals('0.00', $voidedSale->balance_amount);
        $this->assertNotNull($voidedSale->voided_at);

        $this->assertDatabaseHas('sale_payments', [
            'sale_id' => $sale->id,
            'entry_type' => 'reversal',
            'amount' => '-2250.00',
        ]);
        $netPayments = SalePayment::where('sale_id', $sale->id)->sum('amount');
        $this->assertEquals(0.0, (float) $netPayments);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sale.voided',
            'subject_type' => Sale::class,
            'subject_id' => $sale->id,
            'user_id' => $this->manager->id,
        ]);
    }

    public function test_cashier_cannot_void_sale(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->carrot->id, 'quantity' => '2.000', 'unit_price' => '150.00'],
            ],
            'discount' => 0,
            'paid_amount' => '300.00',
            'payment_method' => 'cash',
        ], $this->user->id);

        $this->expectException(AuthorizationException::class);
        $salesService->void($sale->id, $this->user->id, 'Unauthorized void attempt');
    }

    public function test_cannot_void_already_voided_sale(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->carrot->id, 'quantity' => '2.000', 'unit_price' => '150.00'],
            ],
            'discount' => 0,
            'paid_amount' => '300.00',
            'payment_method' => 'cash',
        ], $this->user->id);

        $salesService->void($sale->id, $this->manager->id, 'First void reason');

        $this->expectException(ValidationException::class);
        $salesService->void($sale->id, $this->manager->id, 'Attempting second void');
    }
}

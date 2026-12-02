<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SalePayment;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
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
    protected StockReceivingItem $batch1;
    protected StockReceivingItem $batch2;

    protected function setUp(): void
    {
        parent::setUp();

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage pos', 'override pos price', 'void sales']);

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

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-TEST-001',
            'received_at' => now(),
            'created_by' => $this->manager->id,
        ]);

        // Batch 1: 50kg carrots from Farmer 1, cost 100, sell 150
        $this->batch1 = $grn->items()->create([
            'farmer_id' => $this->farmer1->id,
            'product_id' => $this->carrot->id,
            'quantity_received' => '50.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '100.00',
            'selling_price' => '150.00',
        ]);

        // Batch 2: 30kg tomatoes from Farmer 2, cost 80, sell 120
        $this->batch2 = $grn->items()->create([
            'farmer_id' => $this->farmer2->id,
            'product_id' => $this->tomato->id,
            'quantity_received' => '30.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '80.00',
            'selling_price' => '120.00',
        ]);
    }

    public function test_multi_batch_checkout_deducts_stock_from_exact_batches(): void
    {
        $salesService = app(SalesService::class);

        $data = [
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => '10.000', 'unit_price' => '150.00'],
                ['batch_id' => $this->batch2->id, 'quantity' => '5.000', 'unit_price' => '120.00'],
            ],
            'discount' => '50.00',
            'paid_amount' => '2050.00',
            'payment_method' => 'cash',
        ];

        $sale = $salesService->checkout($data, $this->user->id);

        $this->assertInstanceOf(Sale::class, $sale);
        $this->assertEquals('completed', $sale->status);
        $this->assertEquals('2100.00', $sale->subtotal);
        $this->assertEquals('50.00', $sale->discount);
        $this->assertEquals('2050.00', $sale->total);
        $this->assertEquals('2050.00', $sale->paid_amount);
        $this->assertEquals('0.00', $sale->balance_amount);
        $this->assertCount(2, $sale->items);

        $this->batch1->refresh();
        $this->batch2->refresh();

        $this->assertEquals('10.000', $this->batch1->quantity_sold);
        $this->assertEquals('40.000', $this->batch1->remaining_quantity);
        $this->assertEquals('5.000', $this->batch2->quantity_sold);
        $this->assertEquals('25.000', $this->batch2->remaining_quantity);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sale.created',
            'subject_type' => Sale::class,
            'subject_id' => $sale->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_overselling_prevention_throws_validation_exception(): void
    {
        $salesService = app(SalesService::class);

        $data = [
            'items' => [
                ['batch_id' => $this->batch2->id, 'quantity' => '31.000', 'unit_price' => '120.00'],
            ],
            'discount' => 0,
            'paid_amount' => '3720.00',
            'payment_method' => 'cash',
        ];

        try {
            $salesService->checkout($data, $this->user->id);
            $this->fail('Expected ValidationException was not thrown.');
        } catch (ValidationException $e) {
            $this->batch2->refresh();
            $this->assertEquals('0.000', $this->batch2->quantity_sold);
            $this->assertEquals('30.000', $this->batch2->remaining_quantity);
        }
    }

    public function test_duplicate_batch_lines_in_same_checkout_cannot_oversell(): void
    {
        $salesService = app(SalesService::class);

        // Batch 2 has 30kg. Requesting 20kg + 15kg across two lines = 35kg (> 30kg)!
        $data = [
            'items' => [
                ['batch_id' => $this->batch2->id, 'quantity' => '20.000', 'unit_price' => '120.00'],
                ['batch_id' => $this->batch2->id, 'quantity' => '15.000', 'unit_price' => '120.00'],
            ],
            'discount' => 0,
            'paid_amount' => '4200.00',
            'payment_method' => 'cash',
        ];

        try {
            $salesService->checkout($data, $this->user->id);
            $this->fail('Expected ValidationException for duplicate batch oversell was not thrown.');
        } catch (ValidationException $e) {
            $this->batch2->refresh();
            $this->assertEquals('0.000', $this->batch2->quantity_sold);
            $this->assertEquals('30.000', $this->batch2->remaining_quantity);
        }
    }

    public function test_cashier_cannot_tamper_with_batch_selling_price(): void
    {
        $salesService = app(SalesService::class);

        // Batch 1 selling price is 150.00; cashier attempts to submit 50.00
        $data = [
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => '2.000', 'unit_price' => '50.00'],
            ],
            'discount' => 0,
            'paid_amount' => '100.00',
            'payment_method' => 'cash',
        ];

        $this->expectException(ValidationException::class);
        $salesService->checkout($data, $this->user->id);
    }

    public function test_manager_with_override_permission_can_override_selling_price(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => '2.000', 'unit_price' => '140.00'],
            ],
            'discount' => 0,
            'paid_amount' => '280.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $this->assertEquals('280.00', $sale->total);
    }

    public function test_invalid_discounts_or_negative_amounts_are_rejected(): void
    {
        $salesService = app(SalesService::class);

        $data = [
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => '1.000', 'unit_price' => '150.00'],
            ],
            'discount' => '200.00',
            'paid_amount' => '100.00',
            'payment_method' => 'cash',
        ];

        $this->expectException(ValidationException::class);
        $salesService->checkout($data, $this->user->id);
    }

    public function test_void_reversal_restores_batch_stock_reverses_payments_and_creates_audit_log(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => '15.000', 'unit_price' => '150.00'],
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

        // Batch stock restored
        $this->batch1->refresh();
        $this->assertEquals('0.000', $this->batch1->quantity_sold);
        $this->assertEquals('50.000', $this->batch1->remaining_quantity);

        // Payment reversal entry created and net payment sum = 0.00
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
                ['batch_id' => $this->batch1->id, 'quantity' => '2.000', 'unit_price' => '150.00'],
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
                ['batch_id' => $this->batch1->id, 'quantity' => '2.000', 'unit_price' => '150.00'],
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

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class SalesServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Farmer $farmer1;
    protected Farmer $farmer2;
    protected Product $carrot;
    protected Product $tomato;
    protected StockReceivingItem $batch1;
    protected StockReceivingItem $batch2;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier_test@market.com',
            'password' => bcrypt('password'),
        ]);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Vegetables', 'is_active' => true]);

        $this->farmer1 = Farmer::create(['name' => 'Farmer Kamal', 'nic' => '123456789V', 'is_active' => true]);
        $this->farmer2 = Farmer::create(['name' => 'Farmer Nimal', 'nic' => '987654321V', 'is_active' => true]);

        $this->carrot = Product::create(['name' => 'Carrots', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $this->tomato = Product::create(['name' => 'Tomatoes', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-TEST-001',
            'received_at' => now(),
            'created_by' => $this->user->id,
        ]);

        // Batch 1: 50kg carrots from Farmer 1, cost 100, sell 150
        $this->batch1 = $grn->items()->create([
            'farmer_id' => $this->farmer1->id,
            'product_id' => $this->carrot->id,
            'quantity_received' => 50.000,
            'quantity_sold' => 0,
            'quantity_damaged' => 0,
            'quantity_returned' => 0,
            'buying_price' => 100.00,
            'selling_price' => 150.00,
        ]);

        // Batch 2: 30kg tomatoes from Farmer 2, cost 80, sell 120
        $this->batch2 = $grn->items()->create([
            'farmer_id' => $this->farmer2->id,
            'product_id' => $this->tomato->id,
            'quantity_received' => 30.000,
            'quantity_sold' => 0,
            'quantity_damaged' => 0,
            'quantity_returned' => 0,
            'buying_price' => 80.00,
            'selling_price' => 120.00,
        ]);
    }

    public function test_multi_batch_checkout_deducts_stock_from_exact_batches(): void
    {
        $salesService = app(SalesService::class);

        $data = [
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => 10.000, 'unit_price' => 150.00],
                ['batch_id' => $this->batch2->id, 'quantity' => 5.000, 'unit_price' => 120.00],
            ],
            'discount' => 50.00,
            'paid_amount' => 2050.00,
            'payment_method' => 'cash',
        ];

        // Subtotal = (10 * 150) + (5 * 120) = 1500 + 600 = 2100.
        // Total = 2100 - 50 = 2050.
        $sale = $salesService->checkout($data, $this->user->id);

        $this->assertInstanceOf(Sale::class, $sale);
        $this->assertEquals('completed', $sale->status);
        $this->assertEquals(2100.00, (float) $sale->subtotal);
        $this->assertEquals(50.00, (float) $sale->discount);
        $this->assertEquals(2050.00, (float) $sale->total);
        $this->assertEquals(2050.00, (float) $sale->paid_amount);
        $this->assertEquals(0.00, (float) $sale->balance_amount);
        $this->assertCount(2, $sale->items);

        // Verify stock deducted specifically from batch 1 and batch 2
        $this->batch1->refresh();
        $this->batch2->refresh();

        $this->assertEquals(10.000, (float) $this->batch1->quantity_sold);
        $this->assertEquals(40.000, (float) $this->batch1->remaining_quantity);

        $this->assertEquals(5.000, (float) $this->batch2->quantity_sold);
        $this->assertEquals(25.000, (float) $this->batch2->remaining_quantity);

        // Verify AuditLog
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

        // Batch 2 only has 30kg available, requesting 31kg
        $data = [
            'items' => [
                ['batch_id' => $this->batch2->id, 'quantity' => 31.000, 'unit_price' => 120.00],
            ],
            'discount' => 0,
            'paid_amount' => 3720.00,
            'payment_method' => 'cash',
        ];

        $this->expectException(ValidationException::class);
        $salesService->checkout($data, $this->user->id);

        // Verify stock is untouched
        $this->batch2->refresh();
        $this->assertEquals(0, (float) $this->batch2->quantity_sold);
        $this->assertEquals(30.000, (float) $this->batch2->remaining_quantity);
    }

    public function test_invalid_discounts_or_negative_amounts_are_rejected(): void
    {
        $salesService = app(SalesService::class);

        // Discount exceeds subtotal (150)
        $data = [
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => 1.000, 'unit_price' => 150.00],
            ],
            'discount' => 200.00, // Invalid!
            'paid_amount' => 100.00,
            'payment_method' => 'cash',
        ];

        $this->expectException(ValidationException::class);
        $salesService->checkout($data, $this->user->id);
    }

    public function test_void_reversal_restores_batch_stock_and_creates_audit_log(): void
    {
        $salesService = app(SalesService::class);

        // 1. Make sale of 15kg from batch 1
        $sale = $salesService->checkout([
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => 15.000, 'unit_price' => 150.00],
            ],
            'discount' => 0,
            'paid_amount' => 2250.00,
            'payment_method' => 'cash',
        ], $this->user->id);

        $this->batch1->refresh();
        $this->assertEquals(15.000, (float) $this->batch1->quantity_sold);
        $this->assertEquals(35.000, (float) $this->batch1->remaining_quantity);

        // 2. Void the sale
        $reason = 'Customer order cancelled at cash counter';
        $voidedSale = $salesService->void($sale->id, $this->user->id, $reason);

        $this->assertEquals('voided', $voidedSale->status);
        $this->assertEquals($reason, $voidedSale->void_reason);
        $this->assertEquals($this->user->id, $voidedSale->voided_by);
        $this->assertNotNull($voidedSale->voided_at);

        // 3. Batch stock must be restored
        $this->batch1->refresh();
        $this->assertEquals(0.000, (float) $this->batch1->quantity_sold);
        $this->assertEquals(50.000, (float) $this->batch1->remaining_quantity);

        // 4. Audit trail must record void action
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'sale.voided',
            'subject_type' => Sale::class,
            'subject_id' => $sale->id,
            'user_id' => $this->user->id,
        ]);
    }

    public function test_cannot_void_already_voided_sale(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['batch_id' => $this->batch1->id, 'quantity' => 2.000, 'unit_price' => 150.00],
            ],
            'discount' => 0,
            'paid_amount' => 300.00,
            'payment_method' => 'cash',
        ], $this->user->id);

        // First void succeeds
        $salesService->void($sale->id, $this->user->id, 'First void reason');

        // Second void must throw ValidationException
        $this->expectException(ValidationException::class);
        $salesService->void($sale->id, $this->user->id, 'Attempting second void');
    }
}

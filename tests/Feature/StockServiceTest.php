<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockAdjustment;
use App\Models\StockReceiving;
use App\Models\Unit;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StockServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $cashier;
    protected Farmer $farmer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage stock']);

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $this->user = User::create([
            'name' => 'Manager User',
            'email' => 'manager_test@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->user->assignRole($managerRole);

        $this->cashier = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier_stock_test@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Vegetables', 'is_active' => true]);

        $this->farmer = Farmer::create(['name' => 'Farmer Sunil', 'nic' => '555666777V', 'is_active' => true]);
        $this->product = Product::create(['name' => 'Beans', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
    }

    public function test_receiving_stock_creates_grn_batches_and_credits_farmer_account(): void
    {
        $stockService = app(StockService::class);

        $data = [
            'reference_no' => 'GRN-TEST-100',
            'received_at' => now()->toDateTimeString(),
            'notes' => 'Direct farm delivery',
            'items' => [
                [
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '100.000',
                    'buying_price' => '120.00',
                    'selling_price' => '180.00',
                ],
            ],
        ];

        $grn = $stockService->receive($data, $this->user->id);

        $this->assertInstanceOf(StockReceiving::class, $grn);
        $this->assertEquals('GRN-TEST-100', $grn->reference_no);
        $this->assertCount(1, $grn->items);

        $batch = $grn->items->first();
        $this->assertEquals('100.000', $batch->quantity_received);
        $this->assertEquals('100.000', $batch->remaining_quantity);

        $this->assertDatabaseHas('farmer_account_entries', [
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'credit' => 12000.00,
            'debit' => 0.00,
        ]);

        $this->farmer->refresh();
        $this->assertEquals('12000.00', $this->farmer->balance);
    }

    public function test_unauthorized_user_cannot_receive_or_adjust_stock(): void
    {
        $stockService = app(StockService::class);

        $this->expectException(AuthorizationException::class);
        $stockService->receive([
            'reference_no' => 'GRN-UNAUTH',
            'items' => [
                [
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '10.000',
                    'buying_price' => '100.00',
                    'selling_price' => '150.00',
                ],
            ],
        ], $this->cashier->id);
    }

    public function test_adjusting_stock_for_damage_updates_batch(): void
    {
        $stockService = app(StockService::class);

        $grn = $stockService->receive([
            'reference_no' => 'GRN-TEST-200',
            'items' => [
                [
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '50.000',
                    'buying_price' => '100.00',
                    'selling_price' => '150.00',
                ],
            ],
        ], $this->user->id);

        $batch = $grn->items->first();

        $adj = $stockService->adjust($batch->id, 'damaged', '5.000', 'Spoiled due to rain', $this->user->id);

        $this->assertInstanceOf(StockAdjustment::class, $adj);
        $this->assertEquals('damaged', $adj->type);

        $batch->refresh();
        $this->assertEquals('5.000', $batch->quantity_damaged);
        $this->assertEquals('45.000', $batch->remaining_quantity);
    }

    public function test_adjusting_stock_for_return_updates_batch_and_debits_farmer_account(): void
    {
        $stockService = app(StockService::class);

        $grn = $stockService->receive([
            'reference_no' => 'GRN-TEST-300',
            'items' => [
                [
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '40.000',
                    'buying_price' => '150.00',
                    'selling_price' => '200.00',
                ],
            ],
        ], $this->user->id);

        $batch = $grn->items->first();

        $this->assertEquals('6000.00', $this->farmer->balance);

        $stockService->adjust($batch->id, 'returned', '10.000', 'Rejected for low grade', $this->user->id);

        $batch->refresh();
        $this->assertEquals('10.000', $batch->quantity_returned);
        $this->assertEquals('30.000', $batch->remaining_quantity);

        $this->assertDatabaseHas('farmer_account_entries', [
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'return',
            'debit' => 1500.00,
            'credit' => 0.00,
        ]);

        $this->farmer->refresh();
        $this->assertEquals('4500.00', $this->farmer->balance);
    }

    public function test_cannot_adjust_more_than_available_quantity(): void
    {
        $stockService = app(StockService::class);

        $grn = $stockService->receive([
            'reference_no' => 'GRN-TEST-400',
            'items' => [
                [
                    'farmer_id' => $this->farmer->id,
                    'product_id' => $this->product->id,
                    'quantity_received' => '10.000',
                    'buying_price' => '100.00',
                    'selling_price' => '150.00',
                ],
            ],
        ], $this->user->id);

        $batch = $grn->items->first();

        $this->expectException(ValidationException::class);
        $stockService->adjust($batch->id, 'damaged', '15.000', 'Over limit', $this->user->id);
    }
}

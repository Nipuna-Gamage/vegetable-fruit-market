<?php

namespace Tests\Feature;

use App\Livewire\Sales\SalesList;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReportingAndVoidTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $cashier;
    protected StockReceivingItem $batchA;
    protected StockReceivingItem $batchB;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions(\Spatie\Permission\Models\Permission::all());
        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $this->admin = User::create([
            'name' => 'Manager User',
            'email' => 'admin_void@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->cashier = User::create([
            'name' => 'Cashier User',
            'email' => 'cashier_void@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Vegetables', 'is_active' => true]);

        $farmer1 = Farmer::create(['name' => 'Farmer A', 'is_active' => true]);
        $farmer2 = Farmer::create(['name' => 'Farmer B', 'is_active' => true]);

        $carrot = Product::create(['name' => 'Carrot', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $onion = Product::create(['name' => 'Onion', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-VOID-01',
            'received_at' => now(),
            'created_by' => $this->admin->id,
        ]);

        $this->batchA = $grn->items()->create([
            'farmer_id' => $farmer1->id,
            'product_id' => $carrot->id,
            'quantity_received' => 100.000,
            'quantity_sold' => 0,
            'quantity_damaged' => 0,
            'quantity_returned' => 0,
            'buying_price' => 120.00,
            'selling_price' => 180.00,
        ]);

        $this->batchB = $grn->items()->create([
            'farmer_id' => $farmer2->id,
            'product_id' => $onion->id,
            'quantity_received' => 80.000,
            'quantity_sold' => 0,
            'quantity_damaged' => 0,
            'quantity_returned' => 0,
            'buying_price' => 200.00,
            'selling_price' => 260.00,
        ]);
    }

    public function test_livewire_sales_list_void_modal_restores_all_batches(): void
    {
        $salesService = app(SalesService::class);

        // Make multi-batch sale: 10kg from Batch A and 8kg from Batch B
        $sale = $salesService->checkout([
            'items' => [
                ['batch_id' => $this->batchA->id, 'quantity' => 10.000, 'unit_price' => 180.00],
                ['batch_id' => $this->batchB->id, 'quantity' => 8.000, 'unit_price' => 260.00],
            ],
            'discount' => 80.00,
            'paid_amount' => 3800.00,
            'payment_method' => 'card',
        ], $this->cashier->id);

        $this->batchA->refresh();
        $this->batchB->refresh();
        $this->assertEquals(10.000, (float)$this->batchA->quantity_sold);
        $this->assertEquals(8.000, (float)$this->batchB->quantity_sold);

        // Admin voids sale via Livewire SalesList
        $this->actingAs($this->admin);

        Livewire::test(SalesList::class)
            ->call('openVoidModal', $sale->id)
            ->assertSet('showVoidModal', true)
            ->set('voidReason', 'Customer billing dispute resolved by manager')
            ->call('confirmVoid')
            ->assertHasNoErrors()
            ->assertSet('showVoidModal', false);

        // Stock restored on both batches
        $this->batchA->refresh();
        $this->batchB->refresh();
        $this->assertEquals(0.000, (float)$this->batchA->quantity_sold);
        $this->assertEquals(100.000, (float)$this->batchA->remaining_quantity);
        $this->assertEquals(0.000, (float)$this->batchB->quantity_sold);
        $this->assertEquals(80.000, (float)$this->batchB->remaining_quantity);

        $sale->refresh();
        $this->assertEquals('voided', $sale->status);
        $this->assertEquals('Customer billing dispute resolved by manager', $sale->void_reason);
        $this->assertEquals($this->admin->id, $sale->voided_by);
    }

    public function test_expenses_recorded_and_visible_in_reports(): void
    {
        $this->actingAs($this->admin);

        Expense::create([
            'expense_date' => now()->toDateString(),
            'category' => 'Electricity & Water',
            'amount' => 4500.00,
            'description' => 'Cold room monthly electricity',
            'payment_method' => 'bank',
            'created_by' => $this->admin->id,
        ]);

        $this->assertDatabaseHas('expenses', [
            'category' => 'Electricity & Water',
            'amount' => 4500.00,
        ]);

        $response = $this->get('/expenses');
        $response->assertStatus(200);
        $response->assertSee('4,500.00');

        Livewire::test(\App\Livewire\Reports\ReportIndex::class)
            ->set('activeTab', 'pnl')
            ->assertSee('4,500.00');
    }
}

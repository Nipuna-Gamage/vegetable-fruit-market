<?php

namespace Tests\Feature;

use App\Livewire\Sales\SalesList;
use App\Models\Category;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Product;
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
    protected Farmer $farmer1;
    protected Farmer $farmer2;
    protected Product $carrot;
    protected Product $onion;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions(\Spatie\Permission\Models\Permission::all());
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

        $this->farmer1 = Farmer::create(['name' => 'Farmer A', 'is_active' => true]);
        $this->farmer2 = Farmer::create(['name' => 'Farmer B', 'is_active' => true]);

        $this->carrot = Product::create(['name' => 'Carrot', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $this->onion = Product::create(['name' => 'Onion', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $this->farmer1->suppliedProducts()->sync([$this->carrot->id]);
        $this->farmer2->suppliedProducts()->sync([$this->onion->id]);
    }

    public function test_livewire_sales_list_void_modal_voids_sale_safely(): void
    {
        $salesService = app(SalesService::class);

        $sale = $salesService->checkout([
            'items' => [
                ['farmer_id' => $this->farmer1->id, 'product_id' => $this->carrot->id, 'quantity' => 10.000, 'unit_price' => 180.00],
                ['farmer_id' => $this->farmer2->id, 'product_id' => $this->onion->id, 'quantity' => 8.000, 'unit_price' => 260.00],
            ],
            'discount' => 80.00,
            'paid_amount' => 3800.00,
            'payment_method' => 'card',
        ], $this->cashier->id);

        $this->actingAs($this->admin);

        Livewire::test(SalesList::class)
            ->call('openVoidModal', $sale->id)
            ->assertSet('showVoidModal', true)
            ->set('voidReason', 'Customer billing dispute resolved by manager')
            ->call('confirmVoid')
            ->assertHasNoErrors()
            ->assertSet('showVoidModal', false);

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
            'payment_method' => 'bank',
        ]);

        $this->get('/expenses')
            ->assertStatus(200)
            ->assertSee('Electricity & Water')
            ->assertSee('4,500.00');

        $this->get('/reports')
            ->assertStatus(200);
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\Pos\CreateSale;
use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PosLivewireTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $manager;
    protected Farmer $farmer;
    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage pos', 'void sales']);

        $this->user = User::create([
            'name' => 'Cashier POS',
            'email' => 'cashier_pos@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->user->assignRole($cashierRole);

        $this->manager = User::create([
            'name' => 'Manager POS',
            'email' => 'manager_pos@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($managerRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Fruits', 'is_active' => true]);
        $this->farmer = Farmer::create(['name' => 'Fruit Grower Sunil', 'supplier_type' => 'farmer', 'is_active' => true]);
        $this->product = Product::create(['name' => 'Papaya', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $this->farmer->suppliedProducts()->sync([$this->product->id]);
    }

    public function test_cashier_can_select_product_supplier_and_checkout_in_unified_pos(): void
    {
        $this->actingAs($this->user);

        $cartKey = $this->farmer->id . '_' . $this->product->id;

        Livewire::test(CreateSale::class)
            ->assertDontSee('Fruit Grower Sunil')
            ->call('selectProduct', $this->product->id)
            ->assertSee('Fruit Grower Sunil')
            ->call('selectFarmer', $this->farmer->id)
            ->set('entryUnitPrice', '160.00')
            ->set('entryQuantity', '5.000')
            ->call('addEntryToCart')
            ->assertSet('cart.' . $cartKey . '.quantity', '5.000')
            ->assertSet('cart.' . $cartKey . '.unit_price', '160.00')
            ->set('discount', '50.00')
            ->set('paidAmount', '750.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        $this->assertDatabaseHas('sales', [
            'subtotal' => 800.00,
            'discount' => 50.00,
            'total' => 750.00,
            'status' => 'completed',
        ]);

        $this->assertDatabaseHas('sale_items', [
            'farmer_id' => $this->farmer->id,
            'product_id' => $this->product->id,
            'quantity' => '5.000',
            'unit_price' => 160.00,
            'line_total' => 800.00,
            'settlement_status' => 'open',
        ]);
    }

    public function test_pos_receipt_and_sales_reprint_render_custom_bill_template(): void
    {
        $this->assertSame('Asia/Colombo', config('app.timezone'));
        $this->assertSame('Asia/Colombo', date_default_timezone_get());

        $this->actingAs($this->manager);

        Livewire::test(CreateSale::class)
            ->call('selectProduct', $this->product->id)
            ->call('selectFarmer', $this->farmer->id)
            ->set('entryQuantity', '1.000')
            ->set('entryUnitPrice', '150.00')
            ->call('addEntryToCart')
            ->set('paidAmount', '500.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true)
            ->assertSee('THARINDU SUPER MART')
            ->assertSee('041 228 6666')
            ->assertSee('tharindusupermart@gmail.com')
            ->assertSee('ප්‍රමාණය')
            ->assertSee('මිල')
            ->assertDontSee('අපේ මිල')
            ->assertSee('ලැබුණ ගණන')
            ->assertSee('ඉතිරි මුදල')
            ->assertDontSee('ඔබට ලැබුණ ලාභය')
            ->assertSee('500.00')
            ->assertSee('350.00')
            ->assertSee('150.00')
            ->assertSee('ස්තුතියි නැවත එන්න')
            ->assertSee('SOFTWARE BY');

        $sale = \App\Models\Sale::latest('id')->firstOrFail();

        Livewire::test(\App\Livewire\Sales\SalesList::class)
            ->call('viewSale', $sale->id)
            ->assertSet('showDetailsModal', true)
            ->assertSee('THARINDU SUPER MART')
            ->assertDontSee('අපේ මිල')
            ->assertDontSee('ඔබට ලැබුණ ලාභය');
    }

    public function test_pos_handles_multiple_suppliers_and_hides_unrelated_or_inactive_suppliers(): void
    {
        $unit = Unit::where('symbol', 'kg')->firstOrFail();
        $cat = Category::firstOrFail();
        $carrot = Product::create(['name' => 'Carrot', 'sku' => 'VEG-CRT', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $amal = Farmer::create(['name' => 'Amal', 'supplier_type' => 'farmer', 'is_active' => true]);
        $nimal = Farmer::create(['name' => 'Nimal', 'supplier_type' => 'trader', 'is_active' => true]);
        $inactive = Farmer::create(['name' => 'Inactive Sup', 'is_active' => false]);

        $amal->suppliedProducts()->sync([$carrot->id]);
        $nimal->suppliedProducts()->sync([$carrot->id]);
        $inactive->suppliedProducts()->sync([$carrot->id]);

        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->set('search', 'Carrot')
            ->assertSee('Carrot')
            ->assertDontSee('Amal')
            ->assertDontSee('Nimal')
            ->call('selectProduct', $carrot->id)
            ->assertDispatched('pos-focus-farmer')
            ->assertSee('Amal')
            ->assertSee('Nimal')
            ->assertDontSee('Inactive Sup')
            ->assertDontSee('Fruit Grower Sunil')
            ->call('selectFarmer', $amal->id)
            ->assertDispatched('pos-focus-qty')
            ->set('entryUnitPrice', '200.00')
            ->set('entryQuantity', '4.000')
            ->assertSet('entryLineTotal', '800.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors()
            ->call('selectProduct', $carrot->id)
            ->call('selectFarmer', $nimal->id)
            ->set('entryUnitPrice', '220.00')
            ->set('entryQuantity', '5.000')
            ->assertSet('entryLineTotal', '1100.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors()
            ->assertSet('paidAmount', '1900.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        $sale = \App\Models\Sale::latest('id')->firstOrFail();
        $receiptHtml = view('components.bill-receipt', ['sale' => $sale->load(['items.product.unit', 'creator', 'customer'])])->render();
        $this->assertStringContainsString('Carrot', $receiptHtml);
        $this->assertStringNotContainsString('Amal', $receiptHtml);
        $this->assertStringNotContainsString('Nimal', $receiptHtml);
    }

    public function test_smart_fast_pos_categories_recent_supplier_filter_quick_qty_cash_change_and_shortcuts(): void
    {
        $unit = Unit::where('symbol', 'kg')->firstOrFail();
        $catVeg = Category::create(['name' => 'Vegetables', 'is_active' => true]);
        $cabbage = Product::create(['name' => 'Cabbage', 'sku' => 'VEG-CAB', 'category_id' => $catVeg->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $noSupProd = Product::create(['name' => 'OrphanLeek', 'sku' => 'VEG-OLK', 'category_id' => $catVeg->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $farmerOne = Farmer::create(['name' => 'Sunil Rathnayake', 'is_active' => true]);
        $farmerTwo = Farmer::create(['name' => 'Bandara Silva', 'is_active' => true]);
        $farmerOne->suppliedProducts()->sync([$cabbage->id]);
        $farmerTwo->suppliedProducts()->sync([$cabbage->id]);

        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->assertSee('id="pos-product-search"', false)
            ->assertSee('id="pos-checkout-btn"', false)
            ->assertSee('F2')
            ->assertSee('F3')
            ->assertSee('F4')
            ->assertSee('F8')
            ->assertSee('F12')
            ->assertSee('සැපයුම්කරුවන් නැත')
            ->call('selectCategory', $catVeg->id)
            ->assertSee('Cabbage')
            ->assertSee('OrphanLeek')
            ->assertDontSee('Papaya')
            ->call('selectCategory', null)
            ->assertSee('Papaya')
            ->call('selectProduct', $cabbage->id)
            ->assertSet('recentProductIds', [$cabbage->id])
            ->set('farmerSearch', 'Sunil')
            ->assertSee('Sunil Rathnayake')
            ->assertDontSee('Bandara Silva')
            ->set('farmerSearch', '')
            ->assertSee('Bandara Silva')
            ->call('selectFarmer', $farmerOne->id)
            ->set('entryUnitPrice', '150.00')
            ->call('setQuickQuantity', '5.000')
            ->assertSet('entryLineTotal', '750.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors()
            ->assertSee('ඉක්මන් / මෑත භාණ්ඩ')
            ->call('selectProduct', $cabbage->id)
            ->call('selectFarmer', $farmerTwo->id)
            ->set('entryUnitPrice', '160.00')
            ->call('setQuickQuantity', '2.000')
            ->call('addEntryToCart')
            ->assertSet('subtotal', '1070.00')
            ->call('removeLine', $farmerTwo->id . '_' . $cabbage->id)
            ->set('cart.' . $farmerOne->id . '_' . $cabbage->id . '.quantity', '4.000')
            ->set('discount', '50.00')
            ->assertSet('total', '550.00')
            ->call('setQuickCash', '1000')
            ->assertSet('changeAmount', '450.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('lastChangeAmount', '450.00')
            ->assertSet('showReceiptModal', true);
    }
}

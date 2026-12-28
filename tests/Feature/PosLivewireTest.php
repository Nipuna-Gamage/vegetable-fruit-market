<?php

namespace Tests\Feature;

use App\Livewire\Pos\CreateSale;
use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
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
    protected StockReceivingItem $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage pos', 'override pos price']);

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
        $farmer = Farmer::create(['name' => 'Fruit Grower Sunil', 'is_active' => true]);
        $product = Product::create(['name' => 'Papaya', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-POS-TEST',
            'received_at' => now(),
            'created_by' => $this->manager->id,
        ]);

        $this->batch = $grn->items()->create([
            'farmer_id' => $farmer->id,
            'product_id' => $product->id,
            'quantity_received' => '50.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '100.00',
            'selling_price' => '160.00',
        ]);
    }

    public function test_cashier_can_add_batch_and_checkout_in_pos(): void
    {
        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->call('addBatch', $this->batch->id)
            ->assertSet('cart.' . $this->batch->id . '.quantity', '1.000')
            ->assertSet('cart.' . $this->batch->id . '.unit_price', '160.00')
            ->set('cart.' . $this->batch->id . '.quantity', '5')
            ->set('discount', '50.00')
            ->set('paidAmount', '750.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        $this->batch->refresh();
        $this->assertEquals('5.000', $this->batch->quantity_sold);
        $this->assertEquals('45.000', $this->batch->remaining_quantity);

        $this->assertDatabaseHas('sales', [
            'subtotal' => 800.00,
            'discount' => 50.00,
            'total' => 750.00,
            'status' => 'completed',
        ]);
    }

    public function test_cashier_unit_price_tampering_is_enforced_to_batch_price(): void
    {
        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->call('addBatch', $this->batch->id)
            ->set('cart.' . $this->batch->id . '.quantity', '2')
            ->set('cart.' . $this->batch->id . '.unit_price', '10.00')
            ->set('paidAmount', '320.00')
            ->call('checkout')
            ->assertHasNoErrors();

        // Must charge batch price (2 * 160 = 320), not tampered 10.00
        $this->assertDatabaseHas('sales', [
            'subtotal' => 320.00,
            'total' => 320.00,
        ]);
    }

    public function test_pos_receipt_and_sales_reprint_render_custom_bill_template_with_savings(): void
    {
        $this->assertSame('Asia/Colombo', config('app.timezone'));
        $this->assertSame('Asia/Colombo', date_default_timezone_get());

        $this->actingAs($this->manager);

        // Regular batch selling price is 160.00; manager sells 1 kg at 150.00 (10.00 line saving)
        // Customer tenders 500.00 -> change 350.00, customer savings (ඔබට ලැබුණ ලාභය) = 10.00
        $component = Livewire::test(CreateSale::class)
            ->call('addBatch', $this->batch->id)
            ->set('cart.' . $this->batch->id . '.quantity', '1.000')
            ->set('cart.' . $this->batch->id . '.unit_price', '150.00')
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

    public function test_pos_search_only_shows_product_first_then_farmer_then_quantity(): void
    {
        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->assertDontSee('Fruit Grower Sunil')
            ->assertSee('Papaya')
            ->assertSee('තොග ඇත')
            ->set('search', 'Papaya')
            ->assertSee('Papaya')
            ->assertDontSee('Fruit Grower Sunil')
            ->call('selectProduct', $this->batch->product_id)
            ->assertDispatched('pos-focus-farmer')
            ->assertSet('search', '')
            ->assertSee('Fruit Grower Sunil')
            ->assertSee('50.000 kg')
            ->assertSee('160.00')
            ->call('selectFarmer', $this->batch->farmer_id)
            ->assertDispatched('pos-focus-qty')
            ->assertSet('selectedBatchId', $this->batch->id)
            ->set('entryQuantity', '3')
            ->assertSet('entryLineTotal', '480.00')
            ->call('addEntryToCart')
            ->assertDispatched('pos-focus-search')
            ->assertSet('selectedProductId', null)
            ->assertSet('selectedFarmerId', null)
            ->assertSet('cart.' . $this->batch->id . '.quantity', '3.000')
            ->assertSee('බිල්පතට එක් කළ අයිතම')
            ->assertSee('Papaya')
            ->set('search', 'Papaya')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertSee('Papaya');
    }

    public function test_stepped_pos_handles_multiple_farmers_multiple_batches_zero_stock_filter_and_receipt(): void
    {
        $unit = Unit::where('symbol', 'kg')->firstOrFail();
        $cat = Category::firstOrFail();
        $carrot = Product::create(['name' => 'Carrot', 'sku' => 'VEG-CRT', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $amal = Farmer::create(['name' => 'Amal', 'is_active' => true]);
        $nimal = Farmer::create(['name' => 'Nimal', 'is_active' => true]);
        $kamalEmpty = Farmer::create(['name' => 'Kamal Zero', 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-STEP-01',
            'received_at' => now(),
            'created_by' => $this->manager->id,
        ]);

        // Amal has 2 available batches; Nimal has 1; Kamal has 0 remaining
        $amalBatch1 = $grn->items()->create([
            'farmer_id' => $amal->id,
            'product_id' => $carrot->id,
            'quantity_received' => '100.000',
            'buying_price' => '150.00',
            'selling_price' => '200.00',
        ]);
        $amalBatch2 = $grn->items()->create([
            'farmer_id' => $amal->id,
            'product_id' => $carrot->id,
            'quantity_received' => '30.000',
            'buying_price' => '160.00',
            'selling_price' => '210.00',
        ]);
        $nimalBatch = $grn->items()->create([
            'farmer_id' => $nimal->id,
            'product_id' => $carrot->id,
            'quantity_received' => '75.000',
            'buying_price' => '170.00',
            'selling_price' => '220.00',
        ]);
        $grn->items()->create([
            'farmer_id' => $kamalEmpty->id,
            'product_id' => $carrot->id,
            'quantity_received' => '20.000',
            'quantity_sold' => '20.000',
            'buying_price' => '140.00',
            'selling_price' => '190.00',
        ]);

        $this->actingAs($this->user);

        $component = Livewire::test(CreateSale::class)
            // Step 1: Search Carrot -> only main product, zero farmer names
            ->set('search', 'Carrot')
            ->assertSee('Carrot')
            ->assertDontSee('Amal')
            ->assertDontSee('Nimal')
            ->assertDontSee('Kamal Zero')
            // Step 2: Select Carrot -> Amal & Nimal visible, zero-stock Kamal hidden
            ->call('selectProduct', $carrot->id)
            ->assertSee('Amal')
            ->assertSee('Nimal')
            ->assertDontSee('Kamal Zero')
            // Step 3: Select Amal (2 batches) -> switch to batch 2, then back to farmer list and pick Nimal
            ->call('selectFarmer', $amal->id)
            ->assertSee('Batch #' . $amalBatch1->id)
            ->assertSee('Batch #' . $amalBatch2->id)
            ->call('selectBatch', $amalBatch2->id)
            ->assertSet('selectedBatchId', $amalBatch2->id)
            ->set('entryQuantity', '4')
            ->assertSet('entryLineTotal', '840.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors()
            // Search Carrot again -> select Nimal -> enter qty -> add both to same bill
            ->set('search', 'Carrot')
            ->call('selectProduct', $carrot->id)
            ->call('selectFarmer', $nimal->id)
            ->set('entryQuantity', '5')
            ->assertSet('entryLineTotal', '1100.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors()
            // Test navigation Back buttons cleanly
            ->call('selectProduct', $carrot->id)
            ->call('selectFarmer', $amal->id)
            ->call('clearSelectedFarmer')
            ->assertSet('selectedFarmerId', null)
            ->assertSet('selectedProductId', $carrot->id)
            ->call('clearSelectedProduct')
            ->assertSet('selectedProductId', null)
            // Complete sale (840 + 1100 = 1940)
            ->assertSet('paidAmount', '1940.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        // Receipt must show product name 'Carrot' and must NOT display farmer names
        $sale = \App\Models\Sale::latest('id')->firstOrFail();
        $receiptHtml = view('components.bill-receipt', ['sale' => $sale->load(['items.product.unit', 'creator', 'customer'])])->render();
        $this->assertStringContainsString('Carrot', $receiptHtml);
        $this->assertStringNotContainsString('Amal', $receiptHtml);
        $this->assertStringNotContainsString('Nimal', $receiptHtml);

        // Verify exact per-batch stock deductions
        $this->assertSame('100.000', $amalBatch1->fresh()->remaining_quantity);
        $this->assertSame('26.000', $amalBatch2->fresh()->remaining_quantity);
        $this->assertSame('70.000', $nimalBatch->fresh()->remaining_quantity);
    }

    public function test_smart_fast_pos_categories_recent_farmer_filter_quick_qty_cash_change_and_shortcuts(): void
    {
        $unit = Unit::where('symbol', 'kg')->firstOrFail();
        $catVeg = Category::create(['name' => 'Vegetables', 'is_active' => true]);
        $cabbage = Product::create(['name' => 'Cabbage', 'sku' => 'VEG-CAB', 'category_id' => $catVeg->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $emptyProd = Product::create(['name' => 'OutOfStockLeek', 'sku' => 'VEG-OOL', 'category_id' => $catVeg->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $farmerOne = Farmer::create(['name' => 'Sunil Rathnayake', 'is_active' => true]);
        $farmerTwo = Farmer::create(['name' => 'Bandara Silva', 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-FAST-01',
            'received_at' => now(),
            'created_by' => $this->manager->id,
        ]);

        $cabBatch1 = $grn->items()->create([
            'farmer_id' => $farmerOne->id,
            'product_id' => $cabbage->id,
            'quantity_received' => '8.000',
            'buying_price' => '120.00',
            'selling_price' => '150.00',
        ]);
        $cabBatch2 = $grn->items()->create([
            'farmer_id' => $farmerTwo->id,
            'product_id' => $cabbage->id,
            'quantity_received' => '25.000',
            'buying_price' => '130.00',
            'selling_price' => '160.00',
        ]);

        $this->actingAs($this->user);

        $component = Livewire::test(CreateSale::class)
            // Verify keyboard shortcut controller and availability badges exist
            ->assertSee('id="pos-product-search"', false)
            ->assertSee('id="pos-checkout-btn"', false)
            ->assertSee('F2')
            ->assertSee('F3')
            ->assertSee('F4')
            ->assertSee('F8')
            ->assertSee('F12')
            ->assertSee('තොග නැත')
            // Filter by Vegetables category -> shows Cabbage, hides Fruits Papaya
            ->call('selectCategory', $catVeg->id)
            ->assertSee('Cabbage')
            ->assertSee('OutOfStockLeek')
            ->assertDontSee('Papaya')
            ->call('selectCategory', null)
            ->assertSee('Papaya')
            // Select Cabbage -> records in recentProductIds
            ->call('selectProduct', $cabbage->id)
            ->assertSet('recentProductIds', [$cabbage->id])
            // Filter farmers in Center Section
            ->set('farmerSearch', 'Sunil')
            ->assertSee('Sunil Rathnayake')
            ->assertDontSee('Bandara Silva')
            ->set('farmerSearch', '')
            ->assertSee('Bandara Silva')
            // Oversell immediate quantity feedback
            ->call('selectFarmer', $farmerOne->id)
            ->set('entryQuantity', '15.000')
            ->assertHasErrors(['entryQuantity'])
            // Quick preset quantity (5.000 * 150.00 = 750.00) and add to cart
            ->call('setQuickQuantity', '5.000')
            ->assertHasNoErrors('entryQuantity')
            ->assertSet('entryLineTotal', '750.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors()
            // Recent quick chip visible after returning to Step 1
            ->assertSee('ඉක්මන් / මෑත භාණ්ඩ')
            // Add second item from farmerTwo ($cabBatch2) and edit/remove
            ->call('selectProduct', $cabbage->id)
            ->call('selectFarmer', $farmerTwo->id)
            ->call('setQuickQuantity', '2.000')
            ->call('addEntryToCart')
            ->assertSet('subtotal', '1070.00')
            // Remove second item, edit qty on first to 4.000 (600.00), apply discount 50 -> 550.00
            ->call('removeBatch', (string) $cabBatch2->id)
            ->set('cart.' . $cabBatch1->id . '.quantity', '4.000')
            ->set('discount', '50.00')
            ->assertSet('total', '550.00')
            // Quick cash 1000 -> change 450.00
            ->call('setQuickCash', '1000')
            ->assertSet('changeAmount', '450.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('lastChangeAmount', '450.00')
            ->assertSet('showReceiptModal', true);

        $this->assertSame('4.000', $cabBatch1->fresh()->remaining_quantity);
        $this->assertSame('25.000', $cabBatch2->fresh()->remaining_quantity);
    }
}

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

    public function test_pos_search_only_shows_dropdown_while_searching_and_clears_on_add(): void
    {
        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->assertDontSee('Fruit Grower Sunil')
            ->assertDontSee('Papaya')
            ->set('search', 'Papaya')
            ->assertSee('Batch 1 ක් ඇත')
            ->assertSee('Papaya')
            ->assertSee('Fruit Grower Sunil')
            ->assertSee('160.00')
            ->call('addBatch', $this->batch->id)
            ->assertSet('search', '')
            ->assertDontSee('Batch 1 ක් ඇත')
            ->assertSet('cart.' . $this->batch->id . '.quantity', '1.000')
            ->assertSee('බිල්පතට එක් කළ අයිතම')
            ->assertSee('Papaya')
            ->set('search', 'Papaya')
            ->assertSee('Batch 1 ක් ඇත')
            ->call('clearSearch')
            ->assertSet('search', '')
            ->assertDontSee('Batch 1 ක් ඇත')
            ->assertSee('Papaya');
    }
}

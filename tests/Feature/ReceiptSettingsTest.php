<?php

namespace Tests\Feature;

use App\Livewire\Admin\ReceiptSettings;
use App\Livewire\Pos\CreateSale;
use App\Livewire\Sales\SalesList;
use App\Models\Category;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ReceiptSettingsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['view dashboard', 'manage pos', 'manage settings', 'manage users'] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions(['view dashboard', 'manage pos', 'manage settings', 'manage users']);

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $this->admin = User::create([
            'name' => 'Settings Admin',
            'email' => 'settings_admin@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->cashier = User::create([
            'name' => 'Settings Cashier',
            'email' => 'settings_cashier@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);
    }

    public function test_cashier_cannot_access_receipt_settings(): void
    {
        $this->actingAs($this->cashier);
        $this->get('/settings/receipt')->assertStatus(403);
    }

    public function test_admin_can_customize_bill_header_and_pos_and_sales_reprint_use_updated_details(): void
    {
        $this->actingAs($this->admin);
        $this->get('/settings/receipt')
            ->assertStatus(200)
            ->assertDontSee('පහළ සටහන (Software By Credit)');

        Livewire::test(ReceiptSettings::class)
            ->set('store_name', 'GAMAGE VEGETABLE MARKET')
            ->set('phone', '041 999 1234')
            ->set('email', 'gamagemarket@gmail.com')
            ->set('address_line_1', 'No 25, Main Street,')
            ->set('address_line_2', 'Matara')
            ->set('thank_you', 'ස්තුතියි! නැවත පැමිණෙන්න')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('receipt_settings', [
            'store_name' => 'GAMAGE VEGETABLE MARKET',
            'phone' => '041 999 1234',
            'email' => 'gamagemarket@gmail.com',
            'address_line_1' => 'No 25, Main Street,',
            'address_line_2' => 'Matara',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'receipt.settings_updated',
        ]);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Veg', 'is_active' => true]);
        $farmer = Farmer::create(['name' => 'Farmer Saman', 'is_active' => true]);
        $product = Product::create(['name' => 'Beans', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create(['reference_no' => 'GRN-SET-01', 'received_at' => now(), 'created_by' => $this->admin->id]);
        $batch = $grn->items()->create([
            'farmer_id' => $farmer->id,
            'product_id' => $product->id,
            'quantity_received' => '20.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '100.00',
            'selling_price' => '150.00',
        ]);

        Livewire::test(CreateSale::class)
            ->call('addBatch', $batch->id)
            ->set('paidAmount', '150.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSee('GAMAGE VEGETABLE MARKET')
            ->assertSee('041 999 1234')
            ->assertSee('gamagemarket@gmail.com')
            ->assertSee('No 25, Main Street,')
            ->assertSee('Matara')
            ->assertSee('077 1642702')
            ->assertDontSee('THARINDU SUPER MART');

        $sale = \App\Models\Sale::latest('id')->firstOrFail();

        Livewire::test(SalesList::class)
            ->call('viewSale', $sale->id)
            ->assertSee('GAMAGE VEGETABLE MARKET')
            ->assertSee('041 999 1234')
            ->assertDontSee('THARINDU SUPER MART');
    }
}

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
use Tests\TestCase;

class PosLivewireTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected StockReceivingItem $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Cashier POS',
            'email' => 'cashier_pos@market.com',
            'password' => bcrypt('password'),
        ]);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Fruits', 'is_active' => true]);
        $farmer = Farmer::create(['name' => 'Fruit Grower Sunil', 'is_active' => true]);
        $product = Product::create(['name' => 'Papaya', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-POS-TEST',
            'received_at' => now(),
            'created_by' => $this->user->id,
        ]);

        $this->batch = $grn->items()->create([
            'farmer_id' => $farmer->id,
            'product_id' => $product->id,
            'quantity_received' => 50.000,
            'quantity_sold' => 0,
            'quantity_damaged' => 0,
            'quantity_returned' => 0,
            'buying_price' => 100.00,
            'selling_price' => 160.00,
        ]);
    }

    public function test_cashier_can_add_batch_and_checkout_in_pos(): void
    {
        $this->actingAs($this->user);

        Livewire::test(CreateSale::class)
            ->call('addBatch', $this->batch->id)
            ->assertSet('cart.' . $this->batch->id . '.quantity', 1)
            ->assertSet('cart.' . $this->batch->id . '.unit_price', 160.00)
            ->set('cart.' . $this->batch->id . '.quantity', 5)
            ->set('discount', 50.00)
            ->set('paidAmount', 750.00)
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        $this->batch->refresh();
        $this->assertEquals(5.000, (float) $this->batch->quantity_sold);
        $this->assertEquals(45.000, (float) $this->batch->remaining_quantity);

        $this->assertDatabaseHas('sales', [
            'subtotal' => 800.00,
            'discount' => 50.00,
            'total' => 750.00,
            'status' => 'completed',
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Livewire\Customers\CustomerList;
use App\Livewire\Pos\CreateSale;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPaymentService;
use App\Services\SalesService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected StockReceivingItem $batch;

    protected function setUp(): void
    {
        parent::setUp();

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage pos', 'void sales', 'view customers', 'manage customers']);

        $this->manager = User::create([
            'name' => 'Manager Buyer',
            'email' => 'manager_cust@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($managerRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Vegetables', 'is_active' => true]);
        $farmer = Farmer::create(['name' => 'Farmer BuyerTest', 'is_active' => true]);
        $product = Product::create(['name' => 'Potato', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-CUST-01',
            'received_at' => now(),
            'created_by' => $this->manager->id,
        ]);

        $this->batch = $grn->items()->create([
            'farmer_id' => $farmer->id,
            'product_id' => $product->id,
            'quantity_received' => '100.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '150.00',
            'selling_price' => '200.00',
        ]);
    }

    public function test_can_create_customer_via_livewire_and_view_page(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(CustomerList::class)
            ->call('openCreateModal')
            ->set('name', 'Lanka SuperMart')
            ->set('customer_type', 'wholesale')
            ->set('phone', '0779988776')
            ->set('credit_limit', '10000.00')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('customers', [
            'name' => 'Lanka SuperMart',
            'customer_type' => 'wholesale',
            'credit_limit' => 10000.00,
        ]);

        $this->get('/customers')->assertStatus(200)->assertSee('Lanka SuperMart')->assertSee('Wholesale');
    }

    public function test_can_quick_add_wholesale_buyer_directly_inside_pos(): void
    {
        $this->actingAs($this->manager);

        $component = Livewire::test(CreateSale::class)
            ->call('addBatch', $this->batch->id)
            ->call('openQuickCustomerModal')
            ->assertSet('newCustomerType', 'wholesale')
            ->set('newCustomerName', 'Matara Wholesale Trader')
            ->set('newCustomerPhone', '0712223344')
            ->set('newCustomerCreditLimit', '15000.00')
            ->call('saveQuickCustomer')
            ->assertHasNoErrors()
            ->assertSet('showQuickCustomerModal', false)
            ->assertSee('[තොග] Matara Wholesale Trader');

        $added = Customer::where('name', 'Matara Wholesale Trader')->firstOrFail();
        $this->assertSame('wholesale', $added->customer_type);
        $component->assertSet('customerId', $added->id);

        // Cart stays preserved and checkout completes for newly added wholesale buyer
        $component->set('paymentMethod', 'credit')
            ->set('paidAmount', '0.00')
            ->call('checkout')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sales', [
            'customer_id' => $added->id,
            'total' => 200.00,
            'balance_amount' => 200.00,
        ]);
    }

    public function test_credit_sale_and_repayment_and_credit_limit_enforcement(): void
    {
        $customer = Customer::create([
            'name' => 'Wholesale Buyer',
            'credit_limit' => '5000.00',
            'is_active' => true,
        ]);

        $salesService = app(SalesService::class);
        $paymentService = app(CustomerPaymentService::class);

        // Credit sale of 20kg * 200 = 4000, paid 1000 => 3000 balance
        $sale = $salesService->checkout([
            'customer_id' => $customer->id,
            'items' => [
                ['batch_id' => $this->batch->id, 'quantity' => '20.000', 'unit_price' => '200.00'],
            ],
            'discount' => '0.00',
            'paid_amount' => '1000.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $customer->refresh();
        $this->assertEquals('3000.00', $customer->balance);

        // Another credit sale of 15kg * 200 = 3000, paid 0 => total balance would be 6000 > 5000 credit limit!
        try {
            $salesService->checkout([
                'customer_id' => $customer->id,
                'items' => [
                    ['batch_id' => $this->batch->id, 'quantity' => '15.000', 'unit_price' => '200.00'],
                ],
                'discount' => '0.00',
                'paid_amount' => '0.00',
                'payment_method' => 'cash',
            ], $this->manager->id);
            $this->fail('Expected ValidationException for credit limit exceeded');
        } catch (ValidationException $e) {
            $customer->refresh();
            $this->assertEquals('3000.00', $customer->balance);
        }

        // Cannot overpay customer balance (trying 3500 > 3000)
        try {
            $paymentService->recordPayment([
                'customer_id' => $customer->id,
                'amount' => '3500.00',
                'method' => 'cash',
            ], $this->manager->id);
            $this->fail('Expected ValidationException for customer overpayment');
        } catch (ValidationException $e) {
            $this->assertEquals('3000.00', $customer->fresh()->balance);
        }

        // Valid repayment of 2000 => 1000 remaining
        $paymentService->recordPayment([
            'customer_id' => $customer->id,
            'amount' => '2000.00',
            'method' => 'bank',
            'reference' => 'BNK-01',
        ], $this->manager->id);

        $this->assertEquals('1000.00', $customer->fresh()->balance);

        // Voiding original sale reconciles both checkout SalePayment (1000) and allocated CustomerPayment (2000)
        $salesService->void($sale->id, $this->manager->id, 'Cancelled order');
        $this->assertEquals('0.00', $customer->fresh()->balance);
        $this->assertDatabaseHas('customer_payments', [
            'customer_id' => $customer->id,
            'entry_type' => 'reversal',
            'amount' => -2000.00,
        ]);
        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'out',
            'channel' => 'bank',
            'category' => 'sale_void',
            'amount' => 2000.00,
        ]);
    }
}

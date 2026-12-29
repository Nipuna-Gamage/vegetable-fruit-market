<?php

namespace Tests\Feature;

use App\Livewire\Dashboard;
use App\Livewire\Farmers\FarmerLedger;
use App\Livewire\Farmers\FarmerList;
use App\Livewire\Farmers\FarmerPayments;
use App\Livewire\Pos\CreateSale;
use App\Livewire\Products\ProductList;
use App\Livewire\Reports\ReportIndex;
use App\Livewire\Stock\UnweighedBatches;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\DailyCashClosing;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\SalesService;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class UnweighedConsignmentTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $cashier;
    protected Farmer $vendor;
    protected Product $product;
    protected Category $category;
    protected Unit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->syncPermissions([
            'view dashboard', 'manage stock', 'manage pos', 'void sales',
            'override pos price', 'manage farmers', 'manage farmer payments',
            'manage products', 'view reports', 'export reports',
            'close daily cash', 'manage cash book',
        ]);

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $this->admin = User::create([
            'name' => 'Market Admin',
            'email' => 'admin_consign@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->cashier = User::create([
            'name' => 'Floor Cashier',
            'email' => 'cashier_consign@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);

        $this->unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $this->category = Category::create(['name' => 'Vegetables', 'is_active' => true]);

        $this->vendor = Farmer::create([
            'name' => 'Vendor Nimal Perera',
            'supplier_type' => 'trader',
            'phone' => '0771122334',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Leeks',
            'sku' => 'VEG-LEEK',
            'category_id' => $this->category->id,
            'unit_id' => $this->unit->id,
            'is_active' => true,
        ]);
    }

    public function test_weighed_stock_tables_and_obsolete_routes_are_completely_removed(): void
    {
        $this->assertFalse(Schema::hasTable('stock_receivings'));
        $this->assertFalse(Schema::hasTable('stock_receiving_items'));
        $this->assertFalse(Schema::hasTable('stock_adjustments'));
        $this->assertFalse(Schema::hasColumn('sale_items', 'stock_receiving_item_id'));
        $this->assertFalse(Schema::hasColumn('sale_items', 'sale_type'));

        $this->actingAs($this->admin);
        $this->get('/stock/receivings')->assertStatus(404);
        $this->get('/stock/receivings/create')->assertStatus(404);
        $this->get('/stock/adjustments')->assertStatus(404);
        $this->get('/pos/unweighed')->assertStatus(404);
    }

    public function test_supplier_management_registers_suppliers_products_and_supports_filtering_and_deactivation(): void
    {
        $carrot = Product::create(['name' => 'Carrot', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $beans = Product::create(['name' => 'Beans', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $potato = Product::create(['name' => 'Potato', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);

        $this->actingAs($this->admin);

        Livewire::test(FarmerList::class)
            ->call('openCreateModal')
            ->set('name', 'Kamal Perera')
            ->set('supplier_type', 'trader')
            ->set('phone', '0771234567')
            ->set('address', 'Nuwara Eliya')
            ->set('selectedProductIds', [$carrot->id, $beans->id, $potato->id])
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        Livewire::test(FarmerList::class)
            ->call('openCreateModal')
            ->set('name', 'Amal')
            ->set('supplier_type', 'farmer')
            ->set('phone', '0777654321')
            ->set('selectedProductIds', [$carrot->id])
            ->set('is_active', true)
            ->call('save')
            ->assertHasNoErrors();

        $kamal = Farmer::where('name', 'Kamal Perera')->firstOrFail();
        $amal = Farmer::where('name', 'Amal')->firstOrFail();

        $this->assertSame('trader', $kamal->supplier_type);
        $this->assertSame([$carrot->id, $beans->id, $potato->id], $kamal->suppliedProducts()->pluck('products.id')->sort()->values()->all());
        $this->assertSame([$carrot->id], $amal->suppliedProducts()->pluck('products.id')->all());

        Livewire::test(FarmerList::class)
            ->set('supplierTypeFilter', 'trader')
            ->assertSee('Kamal Perera')
            ->assertDontSee('Amal')
            ->set('supplierTypeFilter', 'all')
            ->set('productFilter', (string) $beans->id)
            ->assertSee('Kamal Perera')
            ->assertDontSee('Amal')
            ->set('productFilter', '')
            ->call('toggleStatus', $amal->id);

        $this->assertFalse((bool) $amal->fresh()->is_active);
    }

    public function test_unified_pos_and_supplier_commission_report_and_settlement_end_to_end(): void
    {
        $carrot = Product::create(['name' => 'Carrot', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $beans = Product::create(['name' => 'Beans', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $tomato = Product::create(['name' => 'Tomato', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);

        $kamal = Farmer::create(['name' => 'Kamal', 'supplier_type' => 'trader', 'is_active' => true]);
        $kamal->suppliedProducts()->sync([$carrot->id, $beans->id]);

        $amal = Farmer::create(['name' => 'Amal', 'supplier_type' => 'farmer', 'is_active' => true]);
        $amal->suppliedProducts()->sync([$carrot->id]);

        $nimal = Farmer::create(['name' => 'Nimal', 'supplier_type' => 'farmer', 'is_active' => true]);
        $nimal->suppliedProducts()->sync([$beans->id, $tomato->id]);

        $inactiveSupplier = Farmer::create(['name' => 'Inactive Supplier', 'supplier_type' => 'trader', 'is_active' => false]);
        $inactiveSupplier->suppliedProducts()->sync([$carrot->id]);

        $this->actingAs($this->cashier);

        // Single unified POS workflow: Carrot -> Kamal & Amal appear -> Kamal 20kg @ 200 -> Amal 5kg @ 220
        $pos = Livewire::test(CreateSale::class)
            ->assertDontSee('මැන ගත් තොග')
            ->set('search', 'Carrot')
            ->assertSee('Carrot')
            ->assertDontSee('Kamal')
            ->call('selectProduct', $carrot->id)
            ->assertSee('Kamal')
            ->assertSee('Amal')
            ->assertDontSee('Nimal')
            ->assertDontSee('Inactive Supplier')
            ->call('selectFarmer', $kamal->id)
            ->set('entryQuantity', '20.000')
            ->set('entryUnitPrice', '200.00')
            ->call('addEntryToCart')
            ->assertHasNoErrors();

        $pos->call('selectProduct', $carrot->id)
            ->call('selectFarmer', $amal->id)
            ->set('entryQuantity', '5.000')
            ->set('entryUnitPrice', '220.00')
            ->call('addEntryToCart')
            ->set('paidAmount', '5100.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        // Customer receipt prints normal product name Carrot, NEVER supplier names
        $receiptHtml = view('components.bill-receipt', [
            'sale' => Sale::with(['items.product.unit', 'items.farmer', 'payments', 'creator', 'customer'])->latest('id')->firstOrFail(),
            'tenderedAmount' => '5100.00',
            'changeAmount' => '0.00',
        ])->render();
        $this->assertStringContainsString('Carrot', $receiptHtml);
        $this->assertStringContainsString('20 kg', $receiptHtml);
        $this->assertStringContainsString('4,000.00', $receiptHtml);
        $this->assertStringNotContainsString('Kamal', $receiptHtml);
        $this->assertStringNotContainsString('Amal', $receiptHtml);

        $kamalSaleItem = SaleItem::where('farmer_id', $kamal->id)->where('product_id', $carrot->id)->firstOrFail();
        $this->assertSame('20.000', $kamalSaleItem->quantity);
        $this->assertSame('200.00', $kamalSaleItem->unit_price);
        $this->assertSame('4000.00', $kamalSaleItem->line_total);
        $this->assertSame('open', $kamalSaleItem->settlement_status);

        $this->actingAs($this->admin);

        // Dashboard, FarmerList, FarmerLedger, ProductList show pending open unweighed sales before settlement
        Livewire::test(FarmerList::class)
            ->assertSee('Kamal')
            ->assertSee('4,000.00');

        Livewire::test(FarmerLedger::class, ['farmer' => $kamal])
            ->assertSee('4,000.00')
            ->assertSee('නොපියවූ විවෘත විකුණුම්');

        Livewire::test(Dashboard::class)
            ->assertDontSee('අඩු තොග ඇති Batch')
            ->assertSee('Kamal')
            ->assertSee('Carrot')
            ->assertSee('20.000 kg')
            ->assertSee('4,000.00');

        Livewire::test(ProductList::class)
            ->assertDontSee('මැන ගත් තොගය')
            ->assertSee('සක්‍රීය සැපයුම්කරුවන්:')
            ->assertSee('2 දෙනෙකු');

        Livewire::test(UnweighedBatches::class)
            ->assertSee('Kamal')
            ->assertSee('Carrot')
            ->assertSee('20.000 kg')
            ->assertSee('4,000.00')
            ->assertSee('විවෘත (Open)')
            ->call('openDirectSettleModal', $kamal->id, $carrot->id)
            ->assertSet('showSettleModal', true)
            ->set('settlementMode', 'commission')
            ->set('commissionRate', '10.00')
            ->assertSet('previewCommissionAmount', '400.00')
            ->assertSet('previewPayable', '3600.00')
            ->set('payNow', true)
            ->set('paymentMethod', 'cash')
            ->set('payAmount', '3600.00')
            ->call('settleAndNotify')
            ->assertHasNoErrors()
            ->assertSet('showSlipModal', true)
            ->assertSee('සැපයුම්කරුගේ විකුණුම් හා පියවීම් ප්‍රකාශය')
            ->assertSee('Kamal')
            ->assertSee('4,000.00')
            ->assertSee('3,600.00');

        $kamalSaleItem->refresh();
        $this->assertSame('settled', $kamalSaleItem->settlement_status);
        $this->assertSame('10.00', $kamalSaleItem->commission_rate);
        $this->assertSame('400.00', $kamalSaleItem->commission_amount);
        $this->assertSame('3600.00', $kamalSaleItem->payable_amount);
        $this->assertSame('3600.00', $kamalSaleItem->line_cost);

        $this->assertSame('3600.00', CashTransaction::where('category', 'farmer_payment')->firstOrFail()->amount);

        // Settled tab in Report & ReportIndex Product/Supplier tab & FarmerLedger reprint
        Livewire::test(UnweighedBatches::class)
            ->call('setTab', 'settled')
            ->assertSee('Kamal')
            ->assertSee('10.00%')
            ->assertSee('Rs 400.00')
            ->assertSee('පියවූ (Settled)');

        Livewire::test(ReportIndex::class)
            ->call('setTab', 'products')
            ->assertSee('Kamal')
            ->assertSee('Carrot')
            ->assertSee('10.00%')
            ->assertSee('Rs 400.00');

        Livewire::test(FarmerLedger::class, ['farmer' => $kamal])
            ->assertSee('Carrot')
            ->call('openSlipModal', $carrot->id, $kamalSaleItem->settled_at->toIso8601String())
            ->assertSet('showSlipModal', true)
            ->assertSee('3,600.00');

        // Settling remaining Amal sales by unit rate Rs 190.00 without immediate payout -> credits balance Rs 950.00
        $settledRate = app(StockService::class)->settleUnweighedSupplierSales($amal->id, $carrot->id, [
            'settlement_mode' => 'rate',
            'buying_price' => '190.00',
            'pay_now' => false,
        ], $this->admin->id);

        $this->assertSame('950.00', $settledRate['payable_amount']);
        $this->assertSame('950.00', $amal->fresh()->balance);

        // Partial Rs 0.50 payment works in FarmerPayments
        Livewire::test(FarmerPayments::class)
            ->call('openModal', $amal->id)
            ->set('amount', '0.50')
            ->call('savePayment')
            ->assertHasNoErrors();
        $this->assertSame('949.50', $amal->fresh()->balance);

        // Voiding a sale with settled unweighed item is blocked
        try {
            app(SalesService::class)->void($kamalSaleItem->sale_id, $this->admin->id, 'Cannot void after payout');
            $this->fail('Expected ValidationException when voiding settled unweighed sale.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sale', $e->errors());
        }
    }

    public function test_unweighed_settlement_respects_daily_cash_closing_and_authorization(): void
    {
        $stockService = app(StockService::class);
        $salesService = app(SalesService::class);

        $this->vendor->suppliedProducts()->sync([$this->product->id]);

        $sale = $salesService->checkout([
            'payment_method' => 'cash',
            'paid_amount' => '750.00',
            'items' => [[
                'farmer_id' => $this->vendor->id,
                'product_id' => $this->product->id,
                'quantity' => '5.000',
                'unit_price' => '150.00',
            ]],
        ], $this->cashier->id);

        try {
            $stockService->settleUnweighedSupplierSales($this->vendor->id, $this->product->id, [
                'settlement_mode' => 'commission',
                'commission_rate' => '10.00',
            ], $this->cashier->id);
            $this->fail('Expected AuthorizationException.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        DailyCashClosing::create([
            'closing_date' => now()->toDateString(),
            'opening_cash' => '0.00',
            'cash_in' => '750.00',
            'cash_out' => '0.00',
            'expected_cash' => '750.00',
            'counted_cash' => '750.00',
            'variance' => '0.00',
            'closed_by' => $this->admin->id,
            'closed_at' => now(),
        ]);

        try {
            $stockService->settleUnweighedSupplierSales($this->vendor->id, $this->product->id, [
                'settlement_mode' => 'commission',
                'commission_rate' => '10.00',
                'pay_now' => true,
                'payment_method' => 'cash',
                'pay_amount' => '675.00',
                'settled_at' => now(),
            ], $this->admin->id);
            $this->fail('Expected ValidationException on closed cash day.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('closing_date', $e->errors());
        }

        $saleItem = $sale->items()->firstOrFail();
        $this->assertSame('open', $saleItem->settlement_status);
        $this->assertSame('0.00', $this->vendor->fresh()->balance);
    }
}

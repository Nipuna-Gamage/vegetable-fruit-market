<?php

namespace Tests\Feature;

use App\Livewire\Credit\CreditManagement;
use App\Livewire\Dashboard;
use App\Livewire\Farmers\FarmerLedger;
use App\Livewire\Farmers\FarmerList;
use App\Livewire\Farmers\FarmerPayments;
use App\Livewire\Pos\CreateSale;
use App\Livewire\Products\ProductList;
use App\Livewire\Reports\ReportIndex;
use App\Livewire\Stock\CreateReceiving;
use App\Livewire\Stock\ReceivingList;
use App\Livewire\Stock\UnweighedBatches;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\DailyCashClosing;
use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\SalesService;
use App\Services\StockService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

    public function test_supplier_management_registers_suppliers_products_and_supports_filtering_and_deactivation(): void
    {
        $carrot = Product::create(['name' => 'Carrot', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $beans = Product::create(['name' => 'Beans', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $potato = Product::create(['name' => 'Potato', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);

        $this->actingAs($this->admin);

        // Register Kamal Perera with Carrot, Beans, Potato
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

        // Register Amal with Carrot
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

        // Filter by supplier type & product, search & deactivate Amal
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

    public function test_unweighed_goods_pos_and_supplier_commission_report_end_to_end_without_initial_stock_batches(): void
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

        // Open Unweighed Goods POS: select Carrot -> verify ONLY active associated suppliers (Kamal, Amal) appear
        $pos = Livewire::test(CreateSale::class)
            ->call('setPosMode', 'unweighed')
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

        // Also sell 5 kg of Carrot from Amal on the same bill to confirm multi-supplier separation
        $pos->call('selectProduct', $carrot->id)
            ->call('selectFarmer', $amal->id)
            ->set('entryQuantity', '5.000')
            ->set('entryUnitPrice', '220.00')
            ->call('addEntryToCart')
            ->set('paidAmount', '5100.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        // Customer receipt shows normal product name Carrot, NEVER supplier names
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

        // ZERO artificial StockReceiving / StockReceivingItem records were created!
        $this->assertSame(0, StockReceiving::count());
        $this->assertSame(0, StockReceivingItem::count());

        // Verify SaleItem persistence for Kamal | Carrot | 20.000 kg
        $kamalSaleItem = SaleItem::where('farmer_id', $kamal->id)->where('product_id', $carrot->id)->firstOrFail();
        $this->assertNull($kamalSaleItem->stock_receiving_item_id);
        $this->assertSame('unweighed', $kamalSaleItem->sale_type);
        $this->assertSame('20.000', $kamalSaleItem->quantity);
        $this->assertSame('200.00', $kamalSaleItem->unit_price);
        $this->assertSame('4000.00', $kamalSaleItem->line_total);
        $this->assertSame('open', $kamalSaleItem->settlement_status);

        // Dashboard shows open unweighed sales
        $this->actingAs($this->admin);
        Livewire::test(Dashboard::class)
            ->assertSee('Kamal')
            ->assertSee('Carrot')
            ->assertSee('20.000 kg')
            ->assertSee('4,000.00');

        // Supplier-wise Unweighed Goods Report shows Kamal | Carrot | 20.000 kg | Open, then Settle @ 10% commission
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

        // Settled tab shows 10.00% commission & Rs 400.00 commission amount
        Livewire::test(UnweighedBatches::class)
            ->call('setTab', 'settled')
            ->assertSee('Kamal')
            ->assertSee('10.00%')
            ->assertSee('Rs 400.00')
            ->assertSee('පියවූ (Settled)');

        // Voiding a sale with settled unweighed item is blocked
        try {
            app(SalesService::class)->void($kamalSaleItem->sale_id, $this->admin->id, 'Cannot void after payout');
            $this->fail('Expected ValidationException when voiding settled unweighed sale.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('sale', $e->errors());
        }
    }

    public function test_weighed_stock_and_unweighed_goods_workflows_remain_strictly_separate(): void
    {
        $carrot = Product::create(['name' => 'Carrot', 'category_id' => $this->category->id, 'unit_id' => $this->unit->id, 'is_active' => true]);
        $weighedFarmer = Farmer::create(['name' => 'Weighed Farmer', 'supplier_type' => 'farmer', 'is_active' => true]);
        $unweighedSupplier = Farmer::create(['name' => 'Unweighed Trader', 'supplier_type' => 'trader', 'is_active' => true]);
        $unweighedSupplier->suppliedProducts()->sync([$carrot->id]);

        // Create weighed batch via normal GRN
        $grn = app(StockService::class)->receive([
            'reference_no' => 'GRN-SEP-01',
            'intake_mode' => 'weighed',
            'purchase_type' => 'credit',
            'items' => [[
                'farmer_id' => $weighedFarmer->id,
                'product_id' => $carrot->id,
                'quantity_received' => '30.000',
                'buying_price' => '120.00',
                'selling_price' => '180.00',
            ]],
        ], $this->admin->id);
        $weighedBatch = $grn->items()->firstOrFail();

        $this->actingAs($this->cashier);

        // In weighed POS mode: Weighed Farmer shows with 30 kg, Unweighed Trader does NOT show
        Livewire::test(CreateSale::class)
            ->assertSet('posMode', 'weighed')
            ->call('selectProduct', $carrot->id)
            ->assertSee('Weighed Farmer')
            ->assertDontSee('Unweighed Trader')
            ->call('selectFarmer', $weighedFarmer->id)
            ->set('entryQuantity', '5.000')
            ->call('addEntryToCart')
            ->set('paidAmount', '900.00')
            ->call('checkout')
            ->assertHasNoErrors();

        $this->assertSame('25.000', $weighedBatch->fresh()->remaining_quantity);

        // In unweighed POS mode: Unweighed Trader shows, Weighed Farmer (not linked via farmer_product) does NOT show
        Livewire::test(CreateSale::class)
            ->call('setPosMode', 'unweighed')
            ->call('selectProduct', $carrot->id)
            ->assertSee('Unweighed Trader')
            ->assertDontSee('Weighed Farmer');

        // Old unweighed toggle is removed from CreateReceiving (strictly weighed GRN)
        $this->actingAs($this->admin);
        Livewire::test(CreateReceiving::class)
            ->assertDontSee('Open-Weight / Consignment');
    }

    public function test_settling_unweighed_batch_by_commission_computes_payout_updates_ledger_and_renders_print_slip(): void
    {
        $stockService = app(StockService::class);
        $salesService = app(SalesService::class);

        $grn = $stockService->receive([
            'reference_no' => 'CON-COMM-01',
            'intake_mode' => 'unweighed',
            'items' => [[
                'farmer_id' => $this->vendor->id,
                'product_id' => $this->product->id,
                'selling_price' => '250.00',
            ]],
        ], $this->admin->id);
        $batch = $grn->items()->firstOrFail();

        $sale1 = $salesService->checkout([
            'payment_method' => 'cash',
            'paid_amount' => '2500.00',
            'items' => [['batch_id' => $batch->id, 'quantity' => '10.000', 'unit_price' => '250.00']],
        ], $this->cashier->id);

        $sale2 = $salesService->checkout([
            'payment_method' => 'cash',
            'paid_amount' => '1500.00',
            'items' => [['batch_id' => $batch->id, 'quantity' => '5.000', 'unit_price' => '300.00']],
        ], $this->cashier->id);

        $this->actingAs($this->admin);

        Livewire::test(UnweighedBatches::class)
            ->assertSee('Vendor Nimal Perera')
            ->assertSee('15.000 kg')
            ->assertSee('4,000.00')
            ->call('openSettleModal', $batch->id)
            ->assertSet('showSettleModal', true)
            ->set('settlementMode', 'commission')
            ->set('commissionRate', '10.00')
            ->assertSet('previewPayable', '3600.00')
            ->set('payNow', true)
            ->set('paymentMethod', 'cash')
            ->set('payAmount', '3600.00')
            ->set('settlementNotes', 'Sold full lot cleanly')
            ->call('settleAndNotify')
            ->assertHasNoErrors()
            ->assertSet('showSlipModal', true)
            ->assertSee('සැපයුම්කරුගේ විකුණුම් හා පියවීම් ප්‍රකාශය')
            ->assertSee($sale1->invoice_no)
            ->assertSee($sale2->invoice_no)
            ->assertSee('4,000.00')
            ->assertSee('3,600.00');

        $batch->refresh();
        $this->assertSame('settled', $batch->settlement_status);
        $this->assertSame('15.000', $batch->quantity_received);
        $this->assertSame('15.000', $batch->quantity_sold);
        $this->assertSame('4000.00', $batch->settled_gross_sales);
        $this->assertSame('3600.00', $batch->settled_payable_amount);
        $this->assertSame('240.00', $batch->buying_price);

        $cogsTotal = $batch->saleItems()->sum('line_cost');
        $this->assertEquals(3600.00, (float) $cogsTotal);

        $vendor = $this->vendor->fresh();
        $this->assertSame('3600.00', $vendor->total_received);
        $this->assertSame('3600.00', $vendor->total_paid);
        $this->assertSame('0.00', $vendor->balance);

        $this->assertSame('3600.00', CashTransaction::where('category', 'farmer_payment')->firstOrFail()->amount);
    }

    public function test_settling_by_unit_rate_credits_balance_and_blocks_post_settlement_sale_or_void(): void
    {
        $stockService = app(StockService::class);
        $salesService = app(SalesService::class);

        $grn = $stockService->receive([
            'reference_no' => 'CON-RATE-01',
            'intake_mode' => 'unweighed',
            'items' => [[
                'farmer_id' => $this->vendor->id,
                'product_id' => $this->product->id,
                'selling_price' => '0.00',
            ]],
        ], $this->admin->id);
        $batch = $grn->items()->firstOrFail();

        $sale = $salesService->checkout([
            'payment_method' => 'cash',
            'paid_amount' => '2400.00',
            'items' => [['batch_id' => $batch->id, 'quantity' => '8.000', 'unit_price' => '300.00']],
        ], $this->cashier->id);

        $settled = $stockService->settleUnweighedBatch($batch->id, [
            'settlement_mode' => 'rate',
            'buying_price' => '210.00',
            'pay_now' => false,
        ], $this->admin->id);

        $this->assertSame('rate', $settled->settlement_mode);
        $this->assertSame('1680.00', $settled->settled_payable_amount);
        $this->assertSame('210.00', $settled->buying_price);
        $this->assertSame('1680.00', $this->vendor->fresh()->balance);
        $this->assertSame('1680.00', $grn->fresh()->balance_amount);

        try {
            $salesService->checkout([
                'payment_method' => 'cash',
                'paid_amount' => '300.00',
                'items' => [['batch_id' => $batch->id, 'quantity' => '1.000', 'unit_price' => '300.00']],
            ], $this->cashier->id);
            $this->fail('Expected ValidationException when selling from settled consignment batch.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('items', $e->errors());
        }

        try {
            $salesService->void($sale->id, $this->admin->id, 'Test void');
            $this->fail('Expected ValidationException when voiding settled consignment sale.');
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
                'sale_type' => 'unweighed',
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

    public function test_historical_consignment_integrations_dashboard_credit_products_reports_and_slips(): void
    {
        $this->actingAs($this->admin);

        // Quick-add vendor from CreateReceiving (weighed GRN page)
        Livewire::test(CreateReceiving::class)
            ->call('openQuickFarmerModal', 0)
            ->assertSet('showQuickFarmerModal', true)
            ->set('newFarmerName', 'Quick Vendor Saman')
            ->set('newFarmerPhone', '0779988776')
            ->call('saveQuickFarmer')
            ->assertSet('showQuickFarmerModal', false);

        $saman = Farmer::where('name', 'Quick Vendor Saman')->firstOrFail();

        $grn = app(StockService::class)->receive([
            'reference_no' => 'CON-INT-01',
            'intake_mode' => 'unweighed',
            'items' => [[
                'farmer_id' => $saman->id,
                'product_id' => $this->product->id,
                'selling_price' => '0.00',
            ]],
        ], $this->admin->id);
        $batch = $grn->items()->firstOrFail();

        Livewire::test(CreateSale::class)
            ->call('addBatch', $batch->id)
            ->set('cart.' . $batch->id . '.quantity', '4.000')
            ->set('cart.' . $batch->id . '.unit_price', '100.00')
            ->assertSet('paidAmount', '400.00')
            ->set('discount', '20.00')
            ->assertSet('paidAmount', '380.00')
            ->call('checkout')
            ->assertHasNoErrors();

        Livewire::test(Dashboard::class)
            ->assertSee('Open Consignments: 1')
            ->assertSee('Quick Vendor Saman')
            ->assertSee('380.00');

        Livewire::test(ProductList::class)
            ->assertSee('නොමැන්න විවෘත: 1');

        Livewire::test(ReportIndex::class)
            ->assertSee('නොපියවූ නොමැන්න විකුණුම්: Rs 400.00')
            ->call('setTab', 'inventory')
            ->assertSee('නොමැන්න (Open)')
            ->call('setTab', 'audit')
            ->assertSee('stock.consignment_settled');

        app(StockService::class)->settleUnweighedBatch($batch->id, [
            'settlement_mode' => 'rate',
            'buying_price' => '75.00',
            'pay_now' => false,
        ], $this->admin->id);

        Livewire::test(CreditManagement::class, ['activeTab' => 'payables'])
            ->call('setTab', 'payables')
            ->assertSee('CON-INT-01')
            ->assertSee('පියවූ නොමැන්න');

        Livewire::test(FarmerPayments::class)
            ->call('openModal', $saman->id)
            ->set('amount', '0.50')
            ->call('savePayment')
            ->assertHasNoErrors();

        Livewire::test(FarmerLedger::class, ['farmer' => $saman])
            ->call('openPaymentModal')
            ->set('paymentAmount', '0.50')
            ->call('submitPayment')
            ->assertHasNoErrors()
            ->call('openSlipModal', $batch->id)
            ->assertSet('showSlipModal', true)
            ->assertSee('සැපයුම්කරුගේ විකුණුම් හා පියවීම් ප්‍රකාශය')
            ->assertSee('Quick Vendor Saman');

        Livewire::test(ReceivingList::class)
            ->call('viewDetails', $grn->id)
            ->call('openSlipModal', $batch->id)
            ->assertSet('showSlipModal', true)
            ->assertSee('Quick Vendor Saman');
    }
}

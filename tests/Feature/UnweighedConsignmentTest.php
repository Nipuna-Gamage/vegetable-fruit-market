<?php

namespace Tests\Feature;

use App\Livewire\Credit\CreditManagement;
use App\Livewire\Dashboard;
use App\Livewire\Farmers\FarmerLedger;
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

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Vegetables', 'is_active' => true]);

        $this->vendor = Farmer::create([
            'name' => 'Vendor Nimal Perera',
            'phone' => '0771122334',
            'is_active' => true,
        ]);

        $this->product = Product::create([
            'name' => 'Leeks',
            'sku' => 'VEG-LEEK',
            'category_id' => $cat->id,
            'unit_id' => $unit->id,
            'is_active' => true,
        ]);
    }

    public function test_unweighed_intake_records_vendor_and_product_without_weighing_or_crediting_upfront(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateReceiving::class)
            ->set('intake_mode', 'unweighed')
            ->set('reference_no', 'CON-261219-01')
            ->set('items', [[
                'farmer_id' => $this->vendor->id,
                'product_id' => $this->product->id,
                'selling_price' => '250.00',
            ]])
            ->call('saveReceiving')
            ->assertHasNoErrors()
            ->assertRedirect(route('stock.consignments'));

        $grn = StockReceiving::where('reference_no', 'CON-261219-01')->firstOrFail();
        $this->assertSame('consignment', $grn->purchase_type);
        $this->assertSame('0.00', $grn->total_cost);

        $batch = $grn->items()->firstOrFail();
        $this->assertSame('unweighed', $batch->intake_mode);
        $this->assertSame('open', $batch->settlement_status);
        $this->assertSame('0.000', $batch->quantity_received);
        $this->assertSame('0.00', $batch->buying_price);
        $this->assertSame('250.00', $batch->selling_price);
        $this->assertTrue($batch->isOpenUnweighed());

        // Farmer account must NOT be credited before stock is sold & settled
        $this->assertSame(0, FarmerAccountEntry::where('farmer_id', $this->vendor->id)->count());
        $this->assertSame('0.00', $this->vendor->fresh()->balance);
    }

    public function test_unweighed_batch_appears_in_pos_and_cashier_can_sell_with_custom_price_and_link_vendor(): void
    {
        $stockService = app(StockService::class);
        $grn = $stockService->receive([
            'reference_no' => 'CON-POS-01',
            'intake_mode' => 'unweighed',
            'items' => [[
                'farmer_id' => $this->vendor->id,
                'product_id' => $this->product->id,
                'selling_price' => '200.00',
            ]],
        ], $this->admin->id);
        $batch = $grn->items()->firstOrFail();

        // Cashier WITHOUT 'override pos price' permission
        $this->actingAs($this->cashier);

        Livewire::test(CreateSale::class)
            ->set('search', 'Leeks')
            ->assertSee('Leeks')
            ->assertDontSee('Vendor Nimal Perera')
            ->call('selectProduct', $this->product->id)
            ->assertSee('Vendor Nimal Perera')
            ->assertSee('නොමැන්න')
            ->call('selectFarmer', $this->vendor->id)
            ->set('entryQuantity', '12.500')
            ->set('entryUnitPrice', '240.00')
            ->call('addEntryToCart')
            ->assertSet('cart.' . $batch->id . '.is_unweighed', true)
            ->set('paidAmount', '3000.00')
            ->call('checkout')
            ->assertHasNoErrors()
            ->assertSet('showReceiptModal', true);

        // Second sale from the same open unweighed batch at a different price
        Livewire::test(CreateSale::class)
            ->call('addBatch', $batch->id)
            ->set('cart.' . $batch->id . '.quantity', '7.500')
            ->set('cart.' . $batch->id . '.unit_price', '220.00')
            ->set('paidAmount', '1650.00')
            ->call('checkout')
            ->assertHasNoErrors();

        $batch->refresh();
        $this->assertSame('20.000', $batch->quantity_sold);
        $this->assertCount(2, $batch->saleItems);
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

        // Sell 10 kg @ 250 = 2500.00, then 5 kg @ 300 = 1500.00 -> Total 15.000 kg, Gross 4000.00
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
            ->assertSee('වෙළෙන්දාගේ විකුණුම් හා පියවීම් ප්‍රකාශය')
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

        // COGS backfilled across sale items equals exact payable Rs 3600.00
        $cogsTotal = $batch->saleItems()->sum('line_cost');
        $this->assertEquals(3600.00, (float) $cogsTotal);

        // Vendor ledger credited 3600 and paid 3600 -> net balance 0.00
        $vendor = $this->vendor->fresh();
        $this->assertSame('3600.00', $vendor->total_received);
        $this->assertSame('3600.00', $vendor->total_paid);
        $this->assertSame('0.00', $vendor->balance);

        // Cash Book recorded Rs 3600 outflow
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

        // Settle by agreed per-kg rate: Rs 210.00 * 8.000 kg = Rs 1,680.00 (without paying immediately)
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

        // Selling again from already settled unweighed batch is blocked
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

        // Voiding a sale tied to an already-settled unweighed batch is blocked to preserve payout integrity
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

        $grn = $stockService->receive([
            'reference_no' => 'CON-LOCK-01',
            'intake_mode' => 'unweighed',
            'items' => [[
                'farmer_id' => $this->vendor->id,
                'product_id' => $this->product->id,
                'selling_price' => '150.00',
            ]],
        ], $this->admin->id);
        $batch = $grn->items()->firstOrFail();

        $salesService->checkout([
            'payment_method' => 'cash',
            'paid_amount' => '750.00',
            'items' => [['batch_id' => $batch->id, 'quantity' => '5.000', 'unit_price' => '150.00']],
        ], $this->cashier->id);

        // Cashier without manage stock cannot settle
        try {
            $stockService->settleUnweighedBatch($batch->id, [
                'settlement_mode' => 'commission',
                'commission_rate' => '10.00',
            ], $this->cashier->id);
            $this->fail('Expected AuthorizationException.');
        } catch (AuthorizationException $e) {
            $this->assertTrue(true);
        }

        // Close today's cash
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

        // Settlement with pay_now = cash must fail and leave batch open atomically
        try {
            $stockService->settleUnweighedBatch($batch->id, [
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

        $this->assertSame('open', $batch->fresh()->settlement_status);
        $this->assertSame('0.00', $this->vendor->fresh()->balance);
    }

    public function test_all_consignment_integrations_quick_vendor_pos_sync_dashboard_credit_products_reports_and_slips(): void
    {
        $this->actingAs($this->admin);

        // 1. Quick-add a vendor directly inside GRN CreateReceiving and record open unweighed batch
        Livewire::test(CreateReceiving::class)
            ->set('intake_mode', 'unweighed')
            ->set('reference_no', 'CON-INT-01')
            ->call('openQuickFarmerModal', 0)
            ->assertSet('showQuickFarmerModal', true)
            ->set('newFarmerName', 'Quick Vendor Saman')
            ->set('newFarmerPhone', '0779988776')
            ->call('saveQuickFarmer')
            ->assertSet('showQuickFarmerModal', false)
            ->set('items.0.product_id', $this->product->id)
            ->set('items.0.selling_price', '0.00')
            ->call('saveReceiving')
            ->assertHasNoErrors();

        $saman = Farmer::where('name', 'Quick Vendor Saman')->firstOrFail();
        $batch = StockReceivingItem::where('farmer_id', $saman->id)->firstOrFail();

        // 2. POS auto-syncs paidAmount when quantity/unit_price/discount are updated (no manual paidAmount needed)
        Livewire::test(CreateSale::class)
            ->call('addBatch', $batch->id)
            ->set('cart.' . $batch->id . '.quantity', '4.000')
            ->set('cart.' . $batch->id . '.unit_price', '100.00')
            ->assertSet('paidAmount', '400.00')
            ->set('discount', '20.00')
            ->assertSet('paidAmount', '380.00')
            ->call('checkout')
            ->assertHasNoErrors();

        // 3. Dashboard, ProductList, and ReportIndex reflect open consignment awareness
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

        // 4. Settle with per-unit rate Rs 75.125? -> Rs 75.00 * 4 = 300.00, leave balance unpaid, pay Rs 0.50 fractional payment
        app(StockService::class)->settleUnweighedBatch($batch->id, [
            'settlement_mode' => 'rate',
            'buying_price' => '75.00',
            'pay_now' => false,
        ], $this->admin->id);

        // CreditManagement Payables includes settled consignment GRN with balance
        Livewire::test(CreditManagement::class, ['activeTab' => 'payables'])
            ->call('setTab', 'payables')
            ->assertSee('CON-INT-01')
            ->assertSee('පියවූ නොමැන්න');

        // Fractional payment Rs 0.50 allowed in FarmerPayments and FarmerLedger (min:0.01)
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
            ->assertSee('වෙළෙන්දාගේ විකුණුම් හා පියවීම් ප්‍රකාශය')
            ->assertSee('Quick Vendor Saman');

        // ReceivingList details modal can also open settled consignment slip directly
        $grn = StockReceiving::where('reference_no', 'CON-INT-01')->firstOrFail();
        Livewire::test(ReceivingList::class)
            ->call('viewDetails', $grn->id)
            ->call('openSlipModal', $batch->id)
            ->assertSet('showSlipModal', true)
            ->assertSee('Quick Vendor Saman');
    }
}

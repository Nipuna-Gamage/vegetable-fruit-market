<?php

namespace Tests\Feature;

use App\Livewire\Expenses\ExpenseList;
use App\Livewire\Treasury\BankRegister;
use App\Livewire\Treasury\CashBook;
use App\Livewire\Treasury\DailyCashClosingIndex;
use App\Models\BankTransaction;
use App\Models\CashTransaction;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DailyCashClosing;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\StockReceivingItem;
use App\Models\Unit;
use App\Models\User;
use App\Services\CustomerPaymentService;
use App\Services\FarmerPaymentService;
use App\Services\SalesService;
use App\Services\TreasuryService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TreasuryModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected User $cashier;
    protected Farmer $farmer;
    protected Customer $customer;
    protected StockReceivingItem $batch;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            'view dashboard',
            'manage pos',
            'void sales',
            'manage farmers',
            'manage farmer payments',
            'manage expenses',
            'view customers',
            'manage customers',
            'manage cash book',
            'close daily cash',
            'manage bank register',
        ] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions([
            'view dashboard', 'manage pos', 'void sales', 'manage farmers',
            'manage farmer payments', 'manage expenses', 'view customers', 'manage customers',
            'manage cash book', 'close daily cash', 'manage bank register',
        ]);

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $this->manager = User::create([
            'name' => 'Treasury Manager',
            'email' => 'treasury_mgr@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($managerRole);

        $this->cashier = User::create([
            'name' => 'Treasury Cashier',
            'email' => 'treasury_cashier@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Veg', 'is_active' => true]);
        $this->farmer = Farmer::create(['name' => 'Treasury Farmer', 'is_active' => true]);
        $this->customer = Customer::create(['name' => 'Treasury Buyer', 'credit_limit' => '50000.00', 'is_active' => true]);
        $product = Product::create(['name' => 'Tomato', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);

        $grn = StockReceiving::create([
            'reference_no' => 'GRN-TRS-01',
            'received_at' => now(),
            'created_by' => $this->manager->id,
        ]);

        $this->batch = $grn->items()->create([
            'farmer_id' => $this->farmer->id,
            'product_id' => $product->id,
            'quantity_received' => '100.000',
            'quantity_sold' => '0.000',
            'quantity_damaged' => '0.000',
            'quantity_returned' => '0.000',
            'buying_price' => '100.00',
            'selling_price' => '150.00',
        ]);
    }

    public function test_pos_sale_void_farmer_payment_customer_payment_and_expense_post_to_treasury(): void
    {
        $salesService = app(SalesService::class);

        // Cash POS sale: 10 kg * 150 = 1500
        $cashSale = $salesService->checkout([
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
            'paid_amount' => '1500.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        $cashPayment = $cashSale->payments()->firstOrFail();
        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'in',
            'category' => 'sale',
            'amount' => 1500.00,
            'source_type' => \App\Models\SalePayment::class,
            'source_id' => $cashPayment->id,
        ]);

        // Card POS sale + Void reversal: 4 kg * 150 = 600
        $cardSale = $salesService->checkout([
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '4.000', 'unit_price' => '150.00']],
            'paid_amount' => '600.00',
            'payment_method' => 'card',
            'reference' => 'CARD-991',
        ], $this->manager->id);

        $cardPayment = $cardSale->payments()->firstOrFail();
        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'in',
            'channel' => 'card',
            'category' => 'sale',
            'amount' => 600.00,
            'status' => 'cleared',
            'source_type' => \App\Models\SalePayment::class,
            'source_id' => $cardPayment->id,
        ]);

        $voided = $salesService->void($cardSale->id, $this->manager->id, 'Customer cancelled');
        $reversal = $voided->payments()->where('entry_type', 'reversal')->firstOrFail();

        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'out',
            'channel' => 'card',
            'category' => 'sale_void',
            'amount' => 600.00,
            'source_type' => \App\Models\SalePayment::class,
            'source_id' => $reversal->id,
        ]);

        // Credit sale + customer bank payment
        $creditSale = $salesService->checkout([
            'customer_id' => $this->customer->id,
            'items' => [['batch_id' => $this->batch->id, 'quantity' => '10.000', 'unit_price' => '150.00']],
            'paid_amount' => '0.00',
            'payment_method' => 'credit',
        ], $this->manager->id);
        $this->assertSame('1500.00', (string) $creditSale->balance_amount);

        app(CustomerPaymentService::class)->recordPayment([
            'customer_id' => $this->customer->id,
            'payment_date' => now()->toDateString(),
            'amount' => '500.00',
            'method' => 'bank',
            'reference' => 'SLIP-500',
        ], $this->manager->id);

        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'in',
            'channel' => 'bank',
            'category' => 'customer_payment',
            'amount' => 500.00,
        ]);

        // Farmer balance via GRN receiving ledger entry + cash payout
        \App\Models\FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_date' => now()->toDateString(),
            'entry_type' => 'receiving',
            'credit' => '10000.00',
            'debit' => '0.00',
            'description' => 'GRN Payable',
            'created_by' => $this->manager->id,
        ]);

        app(FarmerPaymentService::class)->recordPayment([
            'farmer_id' => $this->farmer->id,
            'payment_date' => now()->toDateString(),
            'amount' => '400.00',
            'method' => 'cash',
        ], $this->manager->id);

        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'out',
            'category' => 'farmer_payment',
            'amount' => 400.00,
        ]);

        // Expense via Livewire
        $this->actingAs($this->manager);
        Livewire::test(ExpenseList::class)
            ->call('openModal')
            ->set('expense_date', now()->toDateString())
            ->set('category', 'Transport')
            ->set('amount', '250.00')
            ->set('payment_method', 'cash')
            ->set('description', 'Ice & Transport')
            ->call('saveExpense')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'out',
            'category' => 'expense',
            'amount' => 250.00,
        ]);
    }

    public function test_manual_cash_deposit_to_bank_and_cheque_status_lifecycle(): void
    {
        $this->actingAs($this->manager);
        $treasury = app(TreasuryService::class);

        Livewire::test(CashBook::class)
            ->call('openModal')
            ->set('transaction_date', now()->format('Y-m-d\TH:i'))
            ->set('type', 'in')
            ->set('category', 'opening_float')
            ->set('amount', '5000.00')
            ->set('description', 'Morning float')
            ->call('saveEntry')
            ->assertHasNoErrors();

        Livewire::test(CashBook::class)
            ->call('openModal')
            ->set('transaction_date', now()->format('Y-m-d\TH:i'))
            ->set('type', 'out')
            ->set('category', 'deposit_to_bank')
            ->set('amount', '2000.00')
            ->set('bank_name', 'BOC')
            ->set('reference', 'DEP-101')
            ->set('description', 'Cash banked')
            ->call('saveEntry')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('cash_transactions', [
            'type' => 'out',
            'category' => 'deposit_to_bank',
            'amount' => 2000.00,
        ]);
        $this->assertDatabaseHas('bank_transactions', [
            'type' => 'in',
            'channel' => 'bank',
            'category' => 'cash_deposit',
            'bank_name' => 'BOC',
            'reference' => 'DEP-101',
            'amount' => 2000.00,
        ]);

        Livewire::test(BankRegister::class)
            ->call('openModal')
            ->set('transaction_date', now()->format('Y-m-d\TH:i'))
            ->set('type', 'in')
            ->set('channel', 'cheque')
            ->set('bank_name', 'Commercial Bank')
            ->set('reference', 'CHQ-7788')
            ->set('amount', '3500.00')
            ->set('status', 'pending')
            ->call('saveEntry')
            ->assertHasNoErrors();

        $cheque = BankTransaction::where('reference', 'CHQ-7788')->firstOrFail();
        $this->assertSame('pending', $cheque->status);

        $treasury->updateBankStatus($cheque->id, 'cleared', $this->manager->id);
        $this->assertSame('cleared', $cheque->fresh()->status);

        $treasury->updateBankStatus($cheque->id, 'bounced', $this->manager->id);
        $this->assertSame('bounced', $cheque->fresh()->status);
    }

    public function test_daily_cash_closing_computes_variance_and_locks_date(): void
    {
        $this->actingAs($this->manager);
        $treasury = app(TreasuryService::class);
        $today = now()->toDateString();

        $treasury->recordManualCashEntry([
            'transaction_date' => $today . ' 08:00:00',
            'type' => 'in',
            'category' => 'opening_float',
            'amount' => '1000.00',
        ], $this->manager->id);

        $treasury->recordManualCashEntry([
            'transaction_date' => $today . ' 11:00:00',
            'type' => 'out',
            'category' => 'manual_out',
            'amount' => '250.00',
        ], $this->manager->id);

        Livewire::test(DailyCashClosingIndex::class)
            ->set('closingDate', $today)
            ->set('countedCash', '740.00')
            ->set('notes', 'Short by Rs 10')
            ->call('closeDay')
            ->assertHasNoErrors();

        $closing = DailyCashClosing::whereDate('closing_date', $today)->firstOrFail();
        $this->assertSame('0.00', (string) $closing->opening_cash);
        $this->assertSame('1000.00', (string) $closing->cash_in);
        $this->assertSame('250.00', (string) $closing->cash_out);
        $this->assertSame('750.00', (string) $closing->expected_cash);
        $this->assertSame('740.00', (string) $closing->counted_cash);
        $this->assertSame('-10.00', (string) $closing->variance);

        // Duplicate close same date blocked
        $this->expectException(ValidationException::class);
        $treasury->closeDay($today, '740.00', null, $this->manager->id);
    }

    public function test_manual_cash_entry_blocked_after_day_is_closed(): void
    {
        $treasury = app(TreasuryService::class);
        $today = now()->toDateString();
        $treasury->closeDay($today, '0.00', null, $this->manager->id);

        $this->expectException(ValidationException::class);
        $treasury->recordManualCashEntry([
            'transaction_date' => $today . ' 17:00:00',
            'type' => 'in',
            'category' => 'manual_in',
            'amount' => '100.00',
        ], $this->manager->id);
    }

    public function test_treasury_routes_and_services_enforce_permissions(): void
    {
        $this->actingAs($this->cashier);
        $this->get('/cash-book')->assertStatus(403);
        $this->get('/cash-closing')->assertStatus(403);
        $this->get('/bank-register')->assertStatus(403);

        $this->actingAs($this->manager);
        $this->get('/cash-book')->assertStatus(200);
        $this->get('/cash-closing')->assertStatus(200);
        $this->get('/bank-register')->assertStatus(200);

        $this->expectException(AuthorizationException::class);
        app(TreasuryService::class)->closeDay(now()->toDateString(), '0.00', null, $this->cashier->id);
    }
}

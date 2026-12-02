<?php

namespace Tests\Feature;

use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\FarmerPayment;
use App\Models\User;
use App\Services\FarmerPaymentService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class FarmerPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected User $clerkWithoutAdvance;
    protected Farmer $farmer;

    protected function setUp(): void
    {
        parent::setUp();

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['manage farmer payments', 'allow farmer advance']);

        $clerkRole = Role::firstOrCreate(['name' => 'payment_clerk']);
        $clerkRole->syncPermissions(['manage farmer payments']);

        $this->user = User::create([
            'name' => 'Admin Officer',
            'email' => 'admin_pay@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->user->assignRole($managerRole);

        $this->clerkWithoutAdvance = User::create([
            'name' => 'Payment Clerk',
            'email' => 'clerk_pay@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->clerkWithoutAdvance->assignRole($clerkRole);

        $this->farmer = Farmer::create([
            'name' => 'Farmer Anura',
            'phone' => '0711122334',
            'is_active' => true,
        ]);

        FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'credit' => '25000.00',
            'debit' => '0.00',
            'entry_date' => now()->toDateString(),
            'description' => 'Delivered 250kg Potatoes',
            'created_by' => $this->user->id,
        ]);
    }

    public function test_payment_records_transaction_debits_ledger_and_updates_balance(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $this->assertEquals('25000.00', $this->farmer->balance);

        $payment = $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => '15000.00',
            'method' => 'bank',
            'reference' => 'TXN-998877',
            'notes' => 'Partial harvest payment',
        ], $this->user->id);

        $this->assertInstanceOf(FarmerPayment::class, $payment);
        $this->assertEquals('15000.00', $payment->amount);
        $this->assertFalse($payment->is_advance);
        $this->assertEquals('bank', $payment->method);
        $this->assertEquals('TXN-998877', $payment->reference);

        $this->assertDatabaseHas('farmer_account_entries', [
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'payment',
            'source_id' => $payment->id,
            'debit' => 15000.00,
            'credit' => 0.00,
        ]);

        $this->farmer->refresh();
        $this->assertEquals('10000.00', $this->farmer->balance);
        $this->assertEquals('15000.00', $this->farmer->total_paid);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'farmer.payment',
            'subject_type' => FarmerPayment::class,
            'subject_id' => $payment->id,
        ]);
    }

    public function test_cannot_make_payment_exceeding_outstanding_balance_without_advance_flag(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $this->expectException(ValidationException::class);
        $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => '30000.00',
            'method' => 'cash',
            'is_advance' => false,
        ], $this->user->id);
    }

    public function test_authorized_user_can_issue_explicit_advance_payment(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $payment = $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => '30000.00',
            'method' => 'cash',
            'is_advance' => true,
            'notes' => 'Authorized seasonal advance',
        ], $this->user->id);

        $this->assertTrue($payment->is_advance);
        $this->farmer->refresh();
        $this->assertEquals('-5000.00', $this->farmer->balance);
    }

    public function test_user_without_advance_permission_cannot_issue_advance_payment(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $this->expectException(AuthorizationException::class);
        $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => '30000.00',
            'method' => 'cash',
            'is_advance' => true,
        ], $this->clerkWithoutAdvance->id);
    }

    public function test_cannot_make_zero_or_negative_payment(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $this->expectException(ValidationException::class);
        $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => '-500.00',
            'method' => 'cash',
        ], $this->user->id);
    }
}

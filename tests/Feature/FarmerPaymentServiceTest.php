<?php

namespace Tests\Feature;

use App\Models\Farmer;
use App\Models\FarmerAccountEntry;
use App\Models\FarmerPayment;
use App\Models\User;
use App\Services\FarmerPaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class FarmerPaymentServiceTest extends TestCase
{
    use RefreshDatabase;

    protected User $user;
    protected Farmer $farmer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Admin Officer',
            'email' => 'admin_pay@market.com',
            'password' => bcrypt('password'),
        ]);

        $this->farmer = Farmer::create([
            'name' => 'Farmer Anura',
            'phone' => '0711122334',
            'is_active' => true,
        ]);

        // Record initial credit (e.g. goods supplied worth Rs 25,000)
        FarmerAccountEntry::create([
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'receiving',
            'credit' => 25000.00,
            'debit' => 0.00,
            'entry_date' => now()->toDateString(),
            'description' => 'Delivered 250kg Potatoes',
            'created_by' => $this->user->id,
        ]);
    }

    public function test_payment_records_transaction_debits_ledger_and_updates_balance(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $this->assertEquals(25000.00, $this->farmer->balance);

        $payment = $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => 15000.00,
            'method' => 'bank',
            'reference' => 'TXN-998877',
            'notes' => 'Partial harvest payment',
        ], $this->user->id);

        $this->assertInstanceOf(FarmerPayment::class, $payment);
        $this->assertEquals(15000.00, (float) $payment->amount);
        $this->assertEquals('bank', $payment->method);
        $this->assertEquals('TXN-998877', $payment->reference);

        // Verify debit recorded in ledger
        $this->assertDatabaseHas('farmer_account_entries', [
            'farmer_id' => $this->farmer->id,
            'entry_type' => 'payment',
            'source_id' => $payment->id,
            'debit' => 15000.00,
            'credit' => 0.00,
        ]);

        // Net balance: 25000 - 15000 = 10000
        $this->farmer->refresh();
        $this->assertEquals(10000.00, $this->farmer->balance);
        $this->assertEquals(15000.00, $this->farmer->total_paid);

        // Verify Audit Log
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'farmer.payment',
            'subject_type' => FarmerPayment::class,
            'subject_id' => $payment->id,
        ]);
    }

    public function test_cannot_make_zero_or_negative_payment(): void
    {
        $paymentService = app(FarmerPaymentService::class);

        $this->expectException(ValidationException::class);
        $paymentService->recordPayment([
            'farmer_id' => $this->farmer->id,
            'amount' => -500.00,
            'method' => 'cash',
        ], $this->user->id);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Expense;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\Unit;
use App\Models\User;
use App\Services\SalesService;
use App\Services\TreasuryService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $manager;
    protected User $cashier;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['view dashboard', 'manage pos', 'view reports', 'export reports', 'manage cash book'] as $perm) {
            Permission::firstOrCreate(['name' => $perm]);
        }

        $managerRole = Role::firstOrCreate(['name' => 'manager']);
        $managerRole->syncPermissions(['view dashboard', 'manage pos', 'view reports', 'export reports', 'manage cash book']);

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->syncPermissions(['view dashboard', 'manage pos']);

        $this->manager = User::create([
            'name' => 'Export Manager',
            'email' => 'export_mgr@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->manager->assignRole($managerRole);

        $this->cashier = User::create([
            'name' => 'Export Cashier',
            'email' => 'export_cashier@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);

        $unit = Unit::create(['name' => 'Kilogram', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
        $cat = Category::create(['name' => 'Produce', 'is_active' => true]);
        $farmer = Farmer::create(['name' => 'Export Farmer', 'is_active' => true]);
        $product = Product::create(['name' => 'Carrot', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
        $farmer->suppliedProducts()->sync([$product->id]);

        app(SalesService::class)->checkout([
            'items' => [['farmer_id' => $farmer->id, 'product_id' => $product->id, 'quantity' => '5.000', 'unit_price' => '180.00']],
            'paid_amount' => '900.00',
            'payment_method' => 'cash',
        ], $this->manager->id);

        Expense::create([
            'expense_date' => now()->toDateString(),
            'category' => 'Packaging',
            'description' => 'Crate bags',
            'amount' => '150.00',
            'payment_method' => 'cash',
            'created_by' => $this->manager->id,
        ]);

        app(TreasuryService::class)->recordManualCashEntry([
            'transaction_date' => now()->format('Y-m-d H:i:s'),
            'type' => 'in',
            'category' => 'opening_float',
            'amount' => '2000.00',
            'description' => 'Float',
        ], $this->manager->id);
    }

    public function test_unauthorized_user_cannot_export_reports(): void
    {
        $this->actingAs($this->cashier);

        $this->get('/reports/export/pdf?tab=sales')->assertStatus(403);
        $this->get('/reports/export/excel?tab=sales')->assertStatus(403);
    }

    public function test_authorized_user_can_export_valid_pdf_reports(): void
    {
        $this->actingAs($this->manager);
        $from = now()->startOfMonth()->toDateString();
        $to = now()->toDateString();

        foreach (['sales', 'products', 'farmers', 'pnl', 'cashbook', 'audit'] as $tab) {
            $res = $this->get("/reports/export/pdf?tab={$tab}&from={$from}&to={$to}");
            $res->assertStatus(200);
            $res->assertHeader('content-type', 'application/pdf');
            $content = $res->getContent();
            $this->assertStringStartsWith('%PDF-', $content);
            $this->assertGreaterThan(500, strlen($content));
        }
    }

    public function test_authorized_user_can_export_valid_xlsx_reports(): void
    {
        $this->actingAs($this->manager);
        $from = now()->startOfMonth()->toDateString();
        $to = now()->toDateString();

        $res = $this->get("/reports/export/excel?tab=sales&from={$from}&to={$to}");
        $res->assertStatus(200);
        $res->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');

        $binary = $res->getContent();
        $this->assertStringStartsWith('PK', $binary);

        $tmp = tempnam(sys_get_temp_dir(), 'test_xlsx_');
        file_put_contents($tmp, $binary);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $sheet1 = $zip->getFromName('xl/worksheets/sheet1.xml');
        $sheet2 = $zip->getFromName('xl/worksheets/sheet2.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertStringContainsString('Total Revenue (Rs)', (string) $sheet1);
        $this->assertStringContainsString('900.00', (string) $sheet1);
        $this->assertStringContainsString('Invoice #', (string) $sheet2);
    }
}

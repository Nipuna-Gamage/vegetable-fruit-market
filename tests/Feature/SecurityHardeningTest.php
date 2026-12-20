<?php

namespace Tests\Feature;

use App\Livewire\Auth\Login;
use App\Livewire\Users\UserList;
use App\Models\Product;
use App\Models\User;
use App\Services\DatabaseBackupService;
use App\Support\XlsxBuilder;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_hides_credentials_and_sends_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertStatus(200)
            ->assertDontSee('admin@market.com')
            ->assertDontSee('manager@market.com')
            ->assertDontSee('cashier@market.com')
            ->assertDontSee('පරීක්ෂණ ගිණුම්')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
            ->assertHeader('Content-Security-Policy', "frame-ancestors 'self';");
    }

    public function test_login_throttles_brute_force_attempts(): void
    {
        RateLimiter::clear('victim@example.com|127.0.0.1');

        for ($i = 0; $i < 5; $i++) {
            Livewire::test(Login::class)
                ->set('email', 'victim@example.com')
                ->set('password', 'wrong-secret')
                ->call('login')
                ->assertHasErrors(['email']);
        }

        Livewire::test(Login::class)
            ->set('email', 'victim@example.com')
            ->set('password', 'wrong-secret')
            ->call('login')
            ->assertHasErrors(['email']);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'auth.lockout',
        ]);
    }

    public function test_database_seeder_never_uses_hardcoded_weak_password(): void
    {
        config()->set('app.initial_admin_email', 'owner@freshmart.lk');
        config()->set('app.initial_admin_password', null);
        config()->set('app.seed_demo_data', false);

        (new DatabaseSeeder())->run();

        $admin = User::where('email', 'owner@freshmart.lk')->firstOrFail();
        $this->assertTrue($admin->hasRole('admin'));
        $this->assertFalse(Hash::check('password', $admin->password));
        $this->assertSame(0, Product::count());
    }

    public function test_create_admin_command_enforces_password_length_and_creates_admin(): void
    {
        $this->artisan('market:create-admin', [
            '--name' => 'Weak Fail',
            '--email' => 'weak@example.com',
            '--password' => 'short',
        ])->assertExitCode(1);

        $this->artisan('market:create-admin', [
            '--name' => 'Store Owner',
            '--email' => 'owner@store.lk',
            '--password' => 'StrongPass!987',
        ])->assertExitCode(0);

        $owner = User::where('email', 'owner@store.lk')->firstOrFail();
        $this->assertTrue($owner->hasRole('admin'));
        $this->assertTrue(Hash::check('StrongPass!987', $owner->password));
    }

    public function test_user_list_enforces_min_8_password_and_blocks_self_demotion(): void
    {
        Permission::firstOrCreate(['name' => 'manage users']);
        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo('manage users');
        Role::firstOrCreate(['name' => 'cashier']);

        $admin = User::create([
            'name' => 'Primary Admin',
            'email' => 'primary@store.lk',
            'password' => Hash::make('StrongPass!987'),
        ]);
        $admin->assignRole($adminRole);

        $this->actingAs($admin);

        // Short password rejected
        Livewire::test(UserList::class)
            ->call('openCreateModal')
            ->set('name', 'New Staff')
            ->set('email', 'staff@store.lk')
            ->set('password', '123456')
            ->set('role', 'cashier')
            ->call('saveUser')
            ->assertHasErrors(['password']);

        // Self-demotion blocked
        Livewire::test(UserList::class)
            ->call('openEditModal', $admin->id)
            ->set('role', 'cashier')
            ->call('saveUser')
            ->assertHasErrors(['role']);

        $this->assertTrue($admin->fresh()->hasRole('admin'));
    }

    public function test_backup_integrity_rejects_filesystem_and_definer_payloads(): void
    {
        $service = app(DatabaseBackupService::class);

        $payloads = [
            "CREATE TABLE `x` (`id` int);\nSELECT 'shell' INTO OUTFILE '/tmp/pwn.php';",
            "CREATE TABLE `x` (`id` int);\nINSERT INTO `x` VALUES (LOAD_FILE('/etc/passwd'));",
            "CREATE TABLE `x` (`id` int);\nSET GLOBAL general_log = 'ON';",
            "CREATE DEFINER=`root`@`localhost` TRIGGER `evil` BEFORE INSERT ON `x` FOR EACH ROW BEGIN END;",
        ];

        foreach ($payloads as $sql) {
            try {
                $service->validateSqlBackupIntegrity($sql, 'upload');
                $this->fail('Expected dangerous SQL payload to be rejected.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('upload', $e->errors());
            }
        }
    }

    public function test_xlsx_builder_neutralizes_formula_injection_cells(): void
    {
        $builder = new XlsxBuilder();
        $builder->addSheet('Test', ['Name', 'Formula', 'Amount'], [
            ['=cmd|"/C calc"!A0', '+SUM(1,2)', 150.50],
            ['@HYPERLINK("http://evil")', "-1+1", 200],
        ]);

        $xlsx = $builder->buildToString();
        $tmp = tempnam(sys_get_temp_dir(), 'secxlsx_');
        file_put_contents($tmp, $xlsx);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($tmp) === true);
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($tmp);

        $this->assertIsString($sheetXml);
        $this->assertStringContainsString("'=cmd|", $sheetXml);
        $this->assertStringContainsString("'+SUM(1,2)", $sheetXml);
        $this->assertStringContainsString("'@HYPERLINK", $sheetXml);
        $this->assertStringContainsString("'-1+1", $sheetXml);
        $this->assertStringContainsString('<v>150.5</v>', $sheetXml);
    }
}

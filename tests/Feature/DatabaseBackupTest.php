<?php

namespace Tests\Feature;

use App\Livewire\Admin\DatabaseBackup;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\User;
use App\Services\DatabaseBackupService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DatabaseBackupTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected User $cashier;
    /** @var array<int, string> */
    protected array $createdBackupFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        Permission::firstOrCreate(['name' => 'manage backups']);
        Permission::firstOrCreate(['name' => 'view dashboard']);

        $adminRole = Role::firstOrCreate(['name' => 'admin']);
        $adminRole->givePermissionTo(['manage backups', 'view dashboard']);

        $cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $cashierRole->givePermissionTo(['view dashboard']);

        $this->admin = User::create([
            'name' => 'Backup Admin',
            'email' => 'backup_admin@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->admin->assignRole($adminRole);

        $this->cashier = User::create([
            'name' => 'Backup Cashier',
            'email' => 'backup_cashier@market.com',
            'password' => bcrypt('password'),
        ]);
        $this->cashier->assignRole($cashierRole);
    }

    protected function tearDown(): void
    {
        $dir = storage_path('app/backups');
        foreach ($this->createdBackupFiles as $filename) {
            $path = $dir . DIRECTORY_SEPARATOR . basename($filename);
            if (is_file($path)) {
                @unlink($path);
            }
        }
        parent::tearDown();
    }

    public function test_rbac_blocks_unauthorized_users_from_backup_routes_and_service(): void
    {
        $this->actingAs($this->cashier);

        $this->get('/backups')->assertStatus(403);
        $this->get('/backups/download/sample.sql')->assertStatus(403);

        $service = app(DatabaseBackupService::class);
        $this->expectException(AuthorizationException::class);
        $service->createBackup($this->cashier->id, 'test');
    }

    public function test_admin_can_create_list_download_and_delete_backup(): void
    {
        $this->actingAs($this->admin);
        Category::create(['name' => 'Backup Test Fruit', 'is_active' => true]);

        Livewire::test(DatabaseBackup::class)
            ->set('label', 'pre_release')
            ->call('createBackup')
            ->assertHasNoErrors();

        $service = app(DatabaseBackupService::class);
        $list = $service->listBackups($this->admin->id);
        $created = collect($list)->first(fn ($b) => str_contains($b['filename'], 'pre_release'));

        $this->assertNotNull($created);
        $this->createdBackupFiles[] = $created['filename'];

        $path = $service->resolveSafeBackupPath($created['filename'], true);
        $sql = File::get($path);
        $this->assertStringContainsString('CREATE TABLE `categories`', $sql);
        $this->assertStringContainsString('Backup Test Fruit', $sql);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'database.backup_created',
        ]);

        // Download endpoint
        $response = $this->get('/backups/download/' . $created['filename']);
        $response->assertStatus(200);
        $response->assertHeader('content-disposition', 'attachment; filename=' . $created['filename']);

        // Delete via Livewire
        Livewire::test(DatabaseBackup::class)
            ->call('deleteBackup', $created['filename']);

        $this->assertFileDoesNotExist($path);
        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'database.backup_deleted',
        ]);
    }

    public function test_path_traversal_and_invalid_filenames_are_rejected(): void
    {
        $service = app(DatabaseBackupService::class);

        foreach (['../.env', '..\\config.sql', 'sub/dir.sql', 'dump.txt'] as $bad) {
            try {
                $service->resolveSafeBackupPath($bad, false);
                $this->fail("Expected ValidationException for {$bad}");
            } catch (ValidationException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_upload_and_confirmed_restore_execute_sql_and_audit_log(): void
    {
        $this->actingAs($this->admin);
        $service = app(DatabaseBackupService::class);

        $sql = "-- Test Snapshot\nINSERT INTO `categories` (`name`, `description`, `is_active`, `created_at`, `updated_at`) VALUES ('Restored Greens', 'Via backup', 1, NOW(), NOW());\n";
        $uploadedFile = UploadedFile::fake()->createWithContent('snapshot.sql', $sql);

        Livewire::test(DatabaseBackup::class)
            ->set('uploadedSql', $uploadedFile)
            ->call('uploadBackup')
            ->assertHasNoErrors();

        $uploaded = collect($service->listBackups($this->admin->id))
            ->first(fn ($b) => str_starts_with($b['filename'], 'upload-'));
        $this->assertNotNull($uploaded);
        $this->createdBackupFiles[] = $uploaded['filename'];

        // Attempting restore without confirmation checkbox is rejected
        Livewire::test(DatabaseBackup::class)
            ->call('openRestoreModal', $uploaded['filename'])
            ->set('confirmRestore', false)
            ->call('executeRestore')
            ->assertHasErrors('confirmRestore');

        // Confirmed restore executes SQL safely
        Livewire::test(DatabaseBackup::class)
            ->call('openRestoreModal', $uploaded['filename'])
            ->set('confirmRestore', true)
            ->call('executeRestore')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('categories', [
            'name' => 'Restored Greens',
            'description' => 'Via backup',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'database.restored',
        ]);
    }
}

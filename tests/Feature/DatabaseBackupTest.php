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
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use RuntimeException;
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

        $preRestore = collect($service->listBackups($this->admin->id))
            ->first(fn ($b) => str_contains($b['filename'], 'pre-restore'));
        $this->assertNotNull($preRestore);
        $this->createdBackupFiles[] = $preRestore['filename'];

        $this->assertDatabaseHas('categories', [
            'name' => 'Restored Greens',
            'description' => 'Via backup',
        ]);

        $this->assertDatabaseHas('audit_logs', [
            'user_id' => $this->admin->id,
            'action' => 'database.restored',
        ]);
    }

    public function test_backup_directory_is_outside_public_and_integrity_checks_reject_invalid_sql(): void
    {
        $this->actingAs($this->admin);
        $service = app(DatabaseBackupService::class);

        $backupDir = strtolower($service->backupDirectory());
        $publicDir = strtolower((string) realpath(public_path()));
        $this->assertFalse(str_starts_with($backupDir, $publicDir));

        $badPayloads = [
            "INSERT INTO `categories` (`name`) VALUES ('unterminated);",
            "/* unclosed comment\nCREATE TABLE `x` (`id` INT);",
            "CREATE TABLE `x` (`id` INT);\0",
            "SELECT 1;",
            "DROP DATABASE `vegetable_fruit_market`;\nCREATE TABLE `x` (`id` INT);",
        ];

        foreach ($badPayloads as $badSql) {
            try {
                $service->storeUploadedBackup('bad.sql', $badSql, $this->admin->id);
                $this->fail('Expected ValidationException for invalid SQL backup payload.');
            } catch (ValidationException $e) {
                $this->assertTrue(true);
            }
        }
    }

    public function test_full_schema_restore_on_separate_test_database_creates_pre_restore_and_handles_failure(): void
    {
        $this->actingAs($this->admin);
        $service = app(DatabaseBackupService::class);

        $sandboxDb = 'vegetable_fruit_market_restore_sandbox';
        $baseConfig = config('database.connections.mysql');

        try {
            DB::connection('mysql')->getPdo()->exec("CREATE DATABASE IF NOT EXISTS `{$sandboxDb}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            $this->markTestSkipped('Test DB user cannot create a separate sandbox database: ' . $e->getMessage());
        }

        config(['database.connections.restore_sandbox' => array_merge($baseConfig, ['database' => $sandboxDb])]);
        DB::purge('restore_sandbox');

        try {
            $pdo = DB::connection('restore_sandbox')->getPdo();
            $pdo->exec('DROP TRIGGER IF EXISTS `trg_sandbox_child_count`');
            $pdo->exec('DROP PROCEDURE IF EXISTS `sp_count_sandbox_children`');
            $pdo->exec('DROP TABLE IF EXISTS `sandbox_children`');
            $pdo->exec('DROP TABLE IF EXISTS `sandbox_parents`');

            $pdo->exec('CREATE TABLE `sandbox_parents` (`id` INT AUTO_INCREMENT PRIMARY KEY, `title` VARCHAR(100) NOT NULL, `child_count` INT NOT NULL DEFAULT 0)');
            $pdo->exec('CREATE TABLE `sandbox_children` (`id` INT AUTO_INCREMENT PRIMARY KEY, `parent_id` INT NOT NULL, `code` VARCHAR(40) NOT NULL, INDEX `idx_child_code` (`code`), CONSTRAINT `fk_sandbox_parent` FOREIGN KEY (`parent_id`) REFERENCES `sandbox_parents` (`id`) ON DELETE CASCADE)');
            $pdo->exec('CREATE TRIGGER `trg_sandbox_child_count` AFTER INSERT ON `sandbox_children` FOR EACH ROW BEGIN UPDATE `sandbox_parents` SET `child_count` = `child_count` + 1 WHERE `id` = NEW.parent_id; END');
            $pdo->exec('CREATE PROCEDURE `sp_count_sandbox_children`() BEGIN SELECT COUNT(*) AS total FROM `sandbox_children`; END');

            $pdo->exec("INSERT INTO `sandbox_parents` (`title`, `child_count`) VALUES ('Original Apple', 0)");
            $parentId = (int) $pdo->lastInsertId();
            $pdo->exec("INSERT INTO `sandbox_children` (`parent_id`, `code`) VALUES ({$parentId}, 'BATCH-A1')");

            // 1) Take full-schema backup (tables, data, indexes, foreign keys, triggers, procedures) of separate DB
            $snap = $service->createBackup($this->admin->id, 'sandbox-snap', 'restore_sandbox');
            $this->createdBackupFiles[] = $snap['filename'];

            // 2) Mutate & drop objects on separate DB before restoring
            $pdo->exec('DROP TRIGGER IF EXISTS `trg_sandbox_child_count`');
            $pdo->exec('DROP PROCEDURE IF EXISTS `sp_count_sandbox_children`');
            $pdo->exec('DELETE FROM `sandbox_children`');
            $pdo->exec('DELETE FROM `sandbox_parents`');
            $pdo->exec("INSERT INTO `sandbox_parents` (`title`, `child_count`) VALUES ('Modified Mango', 0)");

            // 3) Restore snapshot -> auto-creates pre-restore containing 'Modified Mango' & restores everything
            $result = $service->restoreBackup($snap['filename'], $this->admin->id, true, 'restore_sandbox');
            $this->createdBackupFiles[] = $result['pre_restore_filename'];

            $preSql = File::get($service->resolveSafeBackupPath($result['pre_restore_filename'], true));
            $this->assertStringContainsString('Modified Mango', $preSql);

            // Verify table data restored
            $parents = $pdo->query('SELECT `id`, `title`, `child_count` FROM `sandbox_parents`')->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertCount(1, $parents);
            $this->assertSame('Original Apple', $parents[0]['title']);
            $this->assertSame(1, (int) $parents[0]['child_count']);

            // Verify indexes restored
            $indexes = collect($pdo->query('SHOW INDEX FROM `sandbox_children`')->fetchAll(\PDO::FETCH_ASSOC))->pluck('Key_name')->all();
            $this->assertContains('idx_child_code', $indexes);

            // Verify foreign key constraint restored
            $fkCount = (int) $pdo->query("SELECT COUNT(*) FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = '{$sandboxDb}' AND TABLE_NAME = 'sandbox_children' AND CONSTRAINT_NAME = 'fk_sandbox_parent'")->fetchColumn();
            $this->assertSame(1, $fkCount);

            // Verify trigger restored AND fires on post-restore insert
            $triggers = collect($pdo->query('SHOW TRIGGERS')->fetchAll(\PDO::FETCH_ASSOC))->pluck('Trigger')->all();
            $this->assertContains('trg_sandbox_child_count', $triggers);
            $pdo->exec("INSERT INTO `sandbox_children` (`parent_id`, `code`) VALUES ({$parentId}, 'BATCH-A2')");
            $updatedCount = (int) $pdo->query("SELECT `child_count` FROM `sandbox_parents` WHERE `id` = {$parentId}")->fetchColumn();
            $this->assertSame(2, $updatedCount);

            // Verify stored procedure restored and callable
            $procResult = $pdo->query('CALL `sp_count_sandbox_children`()')->fetch(\PDO::FETCH_ASSOC);
            $this->assertSame(2, (int) $procResult['total']);

            // 4) Runtime SQL failure during restore triggers safe recovery guidance + audit log without leaking credentials
            $badRuntimeName = 'upload-' . now()->format('Ymd-His') . '-bad-runtime.sql';
            $badRuntimePath = $service->resolveSafeBackupPath($badRuntimeName, false);
            File::put($badRuntimePath, "INSERT INTO `missing_table_xyz` (`name`) VALUES ('broken');\n");
            $this->createdBackupFiles[] = $badRuntimeName;

            try {
                $service->restoreBackup($badRuntimeName, $this->admin->id, true, 'restore_sandbox');
                $this->fail('Expected RuntimeException on failing SQL restore.');
            } catch (RuntimeException $e) {
                $this->assertStringContainsString('pre-restore safety backup', $e->getMessage());
                $preFail = collect($service->listBackups($this->admin->id))
                    ->filter(fn ($b) => str_contains($b['filename'], 'pre-restore'));
                foreach ($preFail as $pf) {
                    $this->createdBackupFiles[] = $pf['filename'];
                }
            }

            $this->assertDatabaseHas('audit_logs', [
                'user_id' => $this->admin->id,
                'action' => 'database.restore_failed',
            ]);
        } finally {
            DB::disconnect('restore_sandbox');
            try {
                DB::connection('mysql')->getPdo()->exec("DROP DATABASE IF EXISTS `{$sandboxDb}`");
            } catch (\Throwable) {
                // ignore cleanup failure
            }
        }
    }
}

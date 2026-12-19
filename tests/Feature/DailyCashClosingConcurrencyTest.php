<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\DailyCashClosing;
use App\Models\Farmer;
use App\Models\Product;
use App\Models\StockReceiving;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class DailyCashClosingConcurrencyTest extends TestCase
{
    public function test_real_concurrent_mariadb_connections_serialize_closing_and_cash_transactions(): void
    {
        $dbName = 'vegetable_fruit_market_concurrency_test';
        $baseConfig = config('database.connections.mysql');

        try {
            DB::connection('mysql')->getPdo()->exec("CREATE DATABASE IF NOT EXISTS `{$dbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        } catch (\Throwable $e) {
            $this->markTestSkipped('Cannot create isolated MariaDB database for concurrency test: ' . $e->getMessage());
        }

        $origDefault = config('database.default');
        config(['database.connections.concurrency_db' => array_merge($baseConfig, ['database' => $dbName])]);
        config(['database.default' => 'concurrency_db']);
        DB::purge('concurrency_db');

        $workerScript = tempnam(sys_get_temp_dir(), 'vfm_conc_') . '.php';
        $markerFile1 = tempnam(sys_get_temp_dir(), 'vfm_m1_');
        $markerFile2 = tempnam(sys_get_temp_dir(), 'vfm_m2_');
        @unlink($markerFile1);
        @unlink($markerFile2);

        try {
            Artisan::call('migrate:fresh', ['--database' => 'concurrency_db', '--force' => true]);

            foreach (['view dashboard', 'manage pos', 'void sales', 'manage farmers', 'manage stock', 'manage cash book', 'close daily cash'] as $perm) {
                Permission::firstOrCreate(['name' => $perm]);
            }
            $role = Role::firstOrCreate(['name' => 'manager']);
            $role->syncPermissions(Permission::all());

            $mgr = User::create([
                'name' => 'Concurrent Manager',
                'email' => 'conc_mgr@market.com',
                'password' => bcrypt('password'),
            ]);
            $mgr->assignRole($role);

            $unit = Unit::create(['name' => 'Kg', 'symbol' => 'kg', 'precision' => 3, 'is_active' => true]);
            $cat = Category::create(['name' => 'Veg', 'is_active' => true]);
            $farmer = Farmer::create(['name' => 'Conc Farmer', 'is_active' => true]);
            $product = Product::create(['name' => 'Tomato', 'category_id' => $cat->id, 'unit_id' => $unit->id, 'is_active' => true]);
            $grn = StockReceiving::create(['reference_no' => 'GRN-CONC-1', 'received_at' => now(), 'created_by' => $mgr->id]);
            $batch = $grn->items()->create([
                'farmer_id' => $farmer->id,
                'product_id' => $product->id,
                'quantity_received' => '50.000',
                'quantity_sold' => '0.000',
                'quantity_damaged' => '0.000',
                'quantity_returned' => '0.000',
                'buying_price' => '100.00',
                'selling_price' => '150.00',
            ]);

            $root = base_path();
            $phpWorkerCode = <<<'PHP'
<?php
$root = $argv[1];
$dbName = $argv[2];
$mode = $argv[3];
$dateStr = $argv[4];
$mgrId = (int) $argv[5];
$batchId = (int) $argv[6];
$marker = $argv[7];

require $root . '/vendor/autoload.php';
$app = require $root . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$baseConfig = config('database.connections.mysql');
config(['database.connections.concurrency_db' => array_merge($baseConfig, ['database' => $dbName])]);
config(['database.default' => 'concurrency_db']);
Illuminate\Support\Facades\DB::purge('concurrency_db');

$treasury = app(App\Services\TreasuryService::class);
$sales = app(App\Services\SalesService::class);

if ($mode === 'hold_close') {
    $treasury->withCashDateLock($dateStr, function () use ($treasury, $dateStr, $mgrId, $marker) {
        file_put_contents($marker, 'locked');
        usleep(450000); // 450ms hold simulating work before close commits
        $treasury->closeDay($dateStr, '0.00', 'Concurrent close', $mgrId);
    });
    echo "CLOSED_OK\n";
    exit(0);
}

if ($mode === 'cash_sale') {
    try {
        $sales->checkout([
            'items' => [['batch_id' => $batchId, 'quantity' => '2.000', 'unit_price' => '150.00']],
            'paid_amount' => '300.00',
            'payment_method' => 'cash',
        ], $mgrId);
        echo "SALE_OK\n";
        exit(0);
    } catch (Illuminate\Validation\ValidationException $e) {
        echo "BLOCKED_CLOSED:" . json_encode($e->errors()) . "\n";
        exit(2);
    }
}

if ($mode === 'inflight_cash_then_delay') {
    $treasury->withCashDateLock($dateStr, function () use ($dateStr, $mgrId, $marker) {
        Illuminate\Support\Facades\DB::transaction(function () use ($dateStr, $mgrId, $marker) {
            App\Models\CashTransaction::create([
                'transaction_date' => $dateStr . ' 10:00:00',
                'type' => 'in',
                'category' => 'opening_float',
                'amount' => '450.00',
                'description' => 'In-flight cash',
                'created_by' => $mgrId,
            ]);
            file_put_contents($marker, 'inflight');
            usleep(450000);
        });
    });
    echo "INFLIGHT_COMMITTED\n";
    exit(0);
}

if ($mode === 'close_now') {
    $closing = $treasury->closeDay($dateStr, '450.00', 'Wait for inflight', $mgrId);
    echo "CLOSED_EXP:" . $closing->expected_cash . "\n";
    exit(0);
}
PHP;
            file_put_contents($workerScript, $phpWorkerCode);

            $today = now()->toDateString();

            // CASE 1: hold_close in Proc A, cash_sale concurrently in Proc B
            $procA = $this->spawnWorker($workerScript, [$root, $dbName, 'hold_close', $today, (string) $mgr->id, (string) $batch->id, $markerFile1]);
            $this->waitForMarker($markerFile1);
            $procB = $this->spawnWorker($workerScript, [$root, $dbName, 'cash_sale', $today, (string) $mgr->id, (string) $batch->id, $markerFile1]);

            $resA = $this->finishWorker($procA);
            $resB = $this->finishWorker($procB);

            $this->assertSame(0, $resA['exit'], 'Worker A output: ' . $resA['out'] . ' ' . $resA['err']);
            $this->assertSame(2, $resB['exit'], 'Concurrent cash sale must be blocked after closeDay commits. Got: ' . $resB['out']);
            $this->assertStringContainsString('BLOCKED_CLOSED', $resB['out']);

            // Confirm zero sales & zero cash transactions leaked onto closed day
            $this->assertSame(0, DB::connection('concurrency_db')->table('sales')->count());
            $this->assertSame(0, DB::connection('concurrency_db')->table('cash_transactions')->count());
            $this->assertSame('0.00', (string) DailyCashClosing::on('concurrency_db')->whereDate('closing_date', $today)->firstOrFail()->expected_cash);

            // CASE 2: inflight_cash_then_delay on a second date in Proc C, close_now concurrently in Proc D
            $date2 = now()->addDay()->toDateString();
            $procC = $this->spawnWorker($workerScript, [$root, $dbName, 'inflight_cash_then_delay', $date2, (string) $mgr->id, (string) $batch->id, $markerFile2]);
            $this->waitForMarker($markerFile2);
            $procD = $this->spawnWorker($workerScript, [$root, $dbName, 'close_now', $date2, (string) $mgr->id, (string) $batch->id, $markerFile2]);

            $resC = $this->finishWorker($procC);
            $resD = $this->finishWorker($procD);

            $this->assertSame(0, $resC['exit'], 'Worker C failed: ' . $resC['out'] . ' ' . $resC['err']);
            $this->assertSame(0, $resD['exit'], 'Worker D failed: ' . $resD['out'] . ' ' . $resD['err']);
            $this->assertStringContainsString('CLOSED_EXP:450.00', $resD['out']);
        } finally {
            config(['database.default' => $origDefault]);
            DB::disconnect('concurrency_db');
            try {
                DB::connection('mysql')->getPdo()->exec("DROP DATABASE IF EXISTS `{$dbName}`");
            } catch (\Throwable) {
                // ignore
            }
            @unlink($workerScript);
            @unlink($markerFile1);
            @unlink($markerFile2);
        }
    }

    /**
     * @param  array<int, string>  $args
     * @return array{proc: resource, pipes: array<int, resource>}
     */
    protected function spawnWorker(string $script, array $args): array
    {
        $escaped = implode(' ', array_map('escapeshellarg', $args));
        $cmd = escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' ' . $escaped;
        $proc = proc_open($cmd, [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $this->assertIsResource($proc);
        fclose($pipes[0]);

        return ['proc' => $proc, 'pipes' => $pipes];
    }

    protected function waitForMarker(string $path): void
    {
        $deadline = microtime(true) + 5.0;
        while (!is_file($path) && microtime(true) < $deadline) {
            usleep(20000);
        }
        $this->assertFileExists($path);
    }

    /**
     * @param  array{proc: resource, pipes: array<int, resource>}  $handle
     * @return array{exit: int, out: string, err: string}
     */
    protected function finishWorker(array $handle): array
    {
        $out = stream_get_contents($handle['pipes'][1]) ?: '';
        $err = stream_get_contents($handle['pipes'][2]) ?: '';
        fclose($handle['pipes'][1]);
        fclose($handle['pipes'][2]);
        $exit = proc_close($handle['proc']);

        return ['exit' => $exit, 'out' => $out, 'err' => $err];
    }
}

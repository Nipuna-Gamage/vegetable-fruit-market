<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PDO;

class DatabaseBackupService
{
    public function backupDirectory(): string
    {
        $dir = storage_path('app/backups');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        return realpath($dir) ?: $dir;
    }

    /**
     * @return array<int, array{filename: string, size_bytes: int, size_human: string, created_at: string}>
     */
    public function listBackups(int $userId): array
    {
        $this->authorize($userId);

        $dir = $this->backupDirectory();
        $files = File::files($dir);
        $list = [];

        foreach ($files as $file) {
            if (strtolower($file->getExtension()) !== 'sql') {
                continue;
            }

            $bytes = $file->getSize();
            $list[] = [
                'filename' => $file->getFilename(),
                'size_bytes' => $bytes,
                'size_human' => $this->formatBytes($bytes),
                'created_at' => date('Y-m-d H:i:s', $file->getMTime()),
                'mtime' => $file->getMTime(),
            ];
        }

        usort($list, fn ($a, $b) => $b['mtime'] <=> $a['mtime']);

        return array_map(fn ($item) => [
            'filename' => $item['filename'],
            'size_bytes' => $item['size_bytes'],
            'size_human' => $item['size_human'],
            'created_at' => $item['created_at'],
        ], $list);
    }

    public function resolveSafeBackupPath(string $filename, bool $mustExist = true): string
    {
        if (str_contains($filename, '/') || str_contains($filename, '\\') || str_contains($filename, '..')) {
            throw ValidationException::withMessages(['filename' => 'Invalid backup filename.']);
        }

        if (!preg_match('/^[A-Za-z0-9._-]+\.sql$/', $filename)) {
            throw ValidationException::withMessages(['filename' => 'Backup filename must end with .sql and contain only safe characters.']);
        }

        $dir = $this->backupDirectory();
        $path = $dir . DIRECTORY_SEPARATOR . $filename;

        if ($mustExist) {
            $real = realpath($path);
            if ($real === false || !is_file($real) || dirname($real) !== $dir) {
                throw ValidationException::withMessages(['filename' => 'Backup file not found.']);
            }
            return $real;
        }

        return $path;
    }

    /**
     * Create a SQL backup in storage/app/backups without ever exposing credentials.
     *
     * @return array{filename: string, path: string, size_bytes: int, size_human: string}
     */
    public function createBackup(int $userId, ?string $label = null): array
    {
        $this->authorize($userId);

        $cleanLabel = $label ? preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($label)) : '';
        $cleanLabel = trim((string) $cleanLabel, '-');
        $suffix = $cleanLabel !== '' ? '-' . substr($cleanLabel, 0, 30) : '';
        $filename = 'backup-' . now()->format('Ymd-His') . $suffix . '.sql';
        $path = $this->resolveSafeBackupPath($filename, false);

        $dumped = false;
        if (!app()->runningUnitTests()) {
            $dumped = $this->tryMysqldump($path);
        }

        if (!$dumped) {
            $sql = $this->generateSqlDumpViaPdo();
            File::put($path, $sql);
        }

        $bytes = File::size($path);

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'database.backup_created',
            'subject_type' => null,
            'subject_id' => null,
            'description' => "Database backup created: {$filename} (" . $this->formatBytes($bytes) . ")",
            'created_at' => now(),
        ]);

        return [
            'filename' => $filename,
            'path' => $path,
            'size_bytes' => $bytes,
            'size_human' => $this->formatBytes($bytes),
        ];
    }

    public function storeUploadedBackup(string $originalFilename, string $sqlContents, int $userId): string
    {
        $this->authorize($userId);

        if (!preg_match('/\.sql$/i', $originalFilename)) {
            throw ValidationException::withMessages(['upload' => 'Only .sql backup files are allowed.']);
        }

        if (trim($sqlContents) === '' || (!str_contains($sqlContents, 'CREATE TABLE') && !str_contains($sqlContents, 'INSERT INTO'))) {
            throw ValidationException::withMessages(['upload' => 'Uploaded file does not appear to be a valid SQL backup.']);
        }

        $base = pathinfo($originalFilename, PATHINFO_FILENAME);
        $safeBase = preg_replace('/[^A-Za-z0-9_-]+/', '-', $base) ?: 'uploaded';
        $filename = 'upload-' . now()->format('Ymd-His') . '-' . substr($safeBase, 0, 30) . '.sql';
        $path = $this->resolveSafeBackupPath($filename, false);

        File::put($path, $sqlContents);

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'database.backup_uploaded',
            'subject_type' => null,
            'subject_id' => null,
            'description' => "Backup file uploaded: {$filename}",
            'created_at' => now(),
        ]);

        return $filename;
    }

    public function restoreBackup(string $filename, int $userId, bool $confirmed = false): void
    {
        $this->authorize($userId);

        if (!$confirmed) {
            throw ValidationException::withMessages([
                'confirm' => 'Explicit confirmation is required before restoring a database backup.',
            ]);
        }

        $path = $this->resolveSafeBackupPath($filename, true);
        $sql = File::get($path);

        if (trim($sql) === '') {
            throw ValidationException::withMessages(['filename' => 'Backup file is empty.']);
        }

        $restored = false;
        if (!app()->runningUnitTests()) {
            $restored = $this->tryMysqlCliRestore($path);
        }

        if (!$restored) {
            $this->restoreSqlViaPdo($sql);
        }

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'database.restored',
            'subject_type' => null,
            'subject_id' => null,
            'description' => "Database restored from backup file: {$filename}",
            'created_at' => now(),
        ]);
    }

    public function deleteBackup(string $filename, int $userId): void
    {
        $this->authorize($userId);

        $path = $this->resolveSafeBackupPath($filename, true);
        File::delete($path);

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'database.backup_deleted',
            'subject_type' => null,
            'subject_id' => null,
            'description' => "Backup file deleted: {$filename}",
            'created_at' => now(),
        ]);
    }

    protected function authorize(int $userId): void
    {
        $actor = User::findOrFail($userId);
        if (!$actor->can('manage backups')) {
            throw new AuthorizationException('Unauthorized to manage database backups.');
        }
    }

    protected function generateSqlDumpViaPdo(): string
    {
        $connection = DB::connection();
        $pdo = $connection->getPdo();
        $driver = $connection->getDriverName();

        $out = [];
        $out[] = '-- Vegetable & Fruit Market SQL Backup';
        $out[] = '-- Generated at: ' . now()->toDateTimeString();
        $out[] = 'SET FOREIGN_KEY_CHECKS=0;';
        $out[] = 'SET SQL_MODE="NO_AUTO_VALUE_ON_ZERO";';
        $out[] = '';

        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            throw ValidationException::withMessages(['database' => 'PDO SQL dump currently supports MySQL/MariaDB connections only.']);
        }

        $tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);

        foreach ($tables as $table) {
            $safeTable = str_replace('`', '``', (string) $table);
            $createRow = $pdo->query("SHOW CREATE TABLE `{$safeTable}`")->fetch(PDO::FETCH_ASSOC);
            $createSql = $createRow['Create Table'] ?? array_values($createRow)[1] ?? null;
            if (!$createSql) {
                continue;
            }

            $out[] = "-- Table structure for `{$safeTable}`";
            $out[] = "DROP TABLE IF EXISTS `{$safeTable}`;";
            $out[] = $createSql . ';';
            $out[] = '';

            $stmt = $pdo->query("SELECT * FROM `{$safeTable}`");
            $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
            if (!empty($rows)) {
                $columns = array_keys($rows[0]);
                $colList = implode(', ', array_map(fn ($c) => '`' . str_replace('`', '``', (string) $c) . '`', $columns));

                foreach (array_chunk($rows, 100) as $chunk) {
                    $valuesList = [];
                    foreach ($chunk as $row) {
                        $vals = [];
                        foreach ($columns as $col) {
                            $val = $row[$col];
                            if ($val === null) {
                                $vals[] = 'NULL';
                            } elseif (is_bool($val)) {
                                $vals[] = $val ? '1' : '0';
                            } elseif (is_int($val) || is_float($val)) {
                                $vals[] = (string) $val;
                            } else {
                                $vals[] = $pdo->quote((string) $val);
                            }
                        }
                        $valuesList[] = '(' . implode(', ', $vals) . ')';
                    }

                    $out[] = "INSERT INTO `{$safeTable}` ({$colList}) VALUES\n" . implode(",\n", $valuesList) . ';';
                }
                $out[] = '';
            }
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS=1;';

        return implode("\n", $out) . "\n";
    }

    protected function restoreSqlViaPdo(string $sql): void
    {
        $pdo = DB::connection()->getPdo();
        $statements = $this->splitSqlStatements($sql);

        $pdo->exec('SET FOREIGN_KEY_CHECKS=0;');
        try {
            foreach ($statements as $statement) {
                $trimmed = trim($statement);
                if ($trimmed === '') {
                    continue;
                }
                $pdo->exec($trimmed);
            }
        } finally {
            $pdo->exec('SET FOREIGN_KEY_CHECKS=1;');
        }
    }

    /**
     * Split SQL file into individual statements safely handling quoted strings and comments.
     *
     * @return array<int, string>
     */
    protected function splitSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inLineComment = false;
        $inBlockComment = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $ch = $sql[$i];
            $next = $i + 1 < $len ? $sql[$i + 1] : '';

            if ($inLineComment) {
                if ($ch === "\n") {
                    $inLineComment = false;
                }
                continue;
            }

            if ($inBlockComment) {
                if ($ch === '*' && $next === '/') {
                    $inBlockComment = false;
                    $i++;
                }
                continue;
            }

            if (!$inSingleQuote && !$inDoubleQuote) {
                if ($ch === '-' && $next === '-') {
                    $inLineComment = true;
                    $i++;
                    continue;
                }
                if ($ch === '#') {
                    $inLineComment = true;
                    continue;
                }
                if ($ch === '/' && $next === '*') {
                    // Keep conditional /*! comments executable by MySQL; strip standard block comments
                    $third = $i + 2 < $len ? $sql[$i + 2] : '';
                    if ($third !== '!') {
                        $inBlockComment = true;
                        $i++;
                        continue;
                    }
                }
            }

            if ($ch === "'" && !$inDoubleQuote) {
                if ($this->isEscaped($sql, $i)) {
                    $current .= $ch;
                    continue;
                }
                $inSingleQuote = !$inSingleQuote;
            } elseif ($ch === '"' && !$inSingleQuote) {
                if ($this->isEscaped($sql, $i)) {
                    $current .= $ch;
                    continue;
                }
                $inDoubleQuote = !$inDoubleQuote;
            }

            if ($ch === ';' && !$inSingleQuote && !$inDoubleQuote) {
                if (trim($current) !== '') {
                    $statements[] = $current;
                }
                $current = '';
                continue;
            }

            $current .= $ch;
        }

        if (trim($current) !== '') {
            $statements[] = $current;
        }

        return $statements;
    }

    protected function isEscaped(string $sql, int $index): bool
    {
        $backslashes = 0;
        for ($j = $index - 1; $j >= 0 && $sql[$j] === '\\'; $j--) {
            $backslashes++;
        }
        return ($backslashes % 2) === 1;
    }

    protected function findMysqlBinary(string $name): ?string
    {
        $candidates = [
            "C:\\xampp\\mysql\\bin\\{$name}.exe",
            "C:\\laragon\\bin\\mysql\\{$name}.exe",
            $name,
        ];

        foreach ($candidates as $candidate) {
            if (str_contains($candidate, '\\') && is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    protected function tryMysqldump(string $outputPath): bool
    {
        $binary = $this->findMysqlBinary('mysqldump');
        if (!$binary) {
            return false;
        }

        $connName = config('database.default');
        $cfg = config("database.connections.{$connName}", []);
        if (($cfg['driver'] ?? '') !== 'mysql' || empty($cfg['database'])) {
            return false;
        }

        $cnfPath = $this->writeTempMysqlCnf($cfg, 'mysqldump');
        if (!$cnfPath) {
            return false;
        }

        try {
            $cmd = sprintf(
                '"%s" --defaults-extra-file="%s" --single-transaction --routines --triggers --result-file="%s" "%s"',
                $binary,
                $cnfPath,
                $outputPath,
                $cfg['database']
            );

            $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
            $proc = @proc_open($cmd, $descriptors, $pipes);
            if (!is_resource($proc)) {
                return false;
            }
            fclose($pipes[0]);
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($proc);

            return $exit === 0 && is_file($outputPath) && filesize($outputPath) > 0;
        } finally {
            @unlink($cnfPath);
        }
    }

    protected function tryMysqlCliRestore(string $inputPath): bool
    {
        $binary = $this->findMysqlBinary('mysql');
        if (!$binary) {
            return false;
        }

        $connName = config('database.default');
        $cfg = config("database.connections.{$connName}", []);
        if (($cfg['driver'] ?? '') !== 'mysql' || empty($cfg['database'])) {
            return false;
        }

        $cnfPath = $this->writeTempMysqlCnf($cfg, 'mysql');
        if (!$cnfPath) {
            return false;
        }

        try {
            $cmd = sprintf(
                '"%s" --defaults-extra-file="%s" "%s"',
                $binary,
                $cnfPath,
                $cfg['database']
            );

            $descriptors = [
                0 => ['file', $inputPath, 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ];
            $proc = @proc_open($cmd, $descriptors, $pipes);
            if (!is_resource($proc)) {
                return false;
            }
            stream_get_contents($pipes[1]);
            stream_get_contents($pipes[2]);
            fclose($pipes[1]);
            fclose($pipes[2]);
            $exit = proc_close($proc);

            return $exit === 0;
        } finally {
            @unlink($cnfPath);
        }
    }

    protected function writeTempMysqlCnf(array $cfg, string $section): ?string
    {
        $tmp = tempnam(sys_get_temp_dir(), 'dbcnf_');
        if ($tmp === false) {
            return null;
        }

        $lines = [
            "[{$section}]",
            'host=' . ($cfg['host'] ?? '127.0.0.1'),
            'port=' . ($cfg['port'] ?? '3306'),
            'user=' . ($cfg['username'] ?? 'root'),
        ];

        $password = (string) ($cfg['password'] ?? '');
        if ($password !== '') {
            $escaped = str_replace('"', '\"', $password);
            $lines[] = "password=\"{$escaped}\"";
        }

        file_put_contents($tmp, implode("\n", $lines) . "\n");
        return $tmp;
    }

    protected function formatBytes(int $bytes): string
    {
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2) . ' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 2) . ' KB';
        }

        return $bytes . ' B';
    }
}

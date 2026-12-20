<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\ValidationException;
use PDO;
use RuntimeException;

class DatabaseBackupService
{
    public function backupDirectory(): string
    {
        $dir = storage_path('app/backups');
        if (!File::isDirectory($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $realDir = realpath($dir) ?: $dir;
        $realPublic = realpath(public_path());
        if ($realPublic && str_starts_with(strtolower($realDir), strtolower($realPublic))) {
            throw new RuntimeException('Backup storage directory must remain outside the public web root.');
        }

        return $realDir;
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
    public function createBackup(int $userId, ?string $label = null, ?string $connectionName = null): array
    {
        $this->authorize($userId);

        $targetConnection = $connectionName ?: config('database.default');
        $cleanLabel = $label ? preg_replace('/[^A-Za-z0-9_-]+/', '-', trim($label)) : '';
        $cleanLabel = trim((string) $cleanLabel, '-');
        $suffix = $cleanLabel !== '' ? '-' . substr($cleanLabel, 0, 30) : '';
        $filename = 'backup-' . now()->format('Ymd-His') . '-' . substr(md5(uniqid('', true)), 0, 4) . $suffix . '.sql';
        $path = $this->resolveSafeBackupPath($filename, false);

        $dumped = false;
        if (!app()->runningUnitTests()) {
            $dumped = $this->tryMysqldump($path, $targetConnection);
        }

        if (!$dumped) {
            $sql = $this->generateSqlDumpViaPdo($targetConnection);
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

        $this->validateSqlBackupIntegrity($sqlContents, 'upload');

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

    /**
     * Validate SQL dump structure, balanced quotes/comments, and disallow cross-database/privilege SQL.
     *
     * @return array<int, string>
     */
    public function validateSqlBackupIntegrity(string $sql, string $errorKey = 'filename'): array
    {
        if (trim($sql) === '' || str_contains($sql, "\0")) {
            throw ValidationException::withMessages([$errorKey => 'Backup file is empty or contains invalid binary bytes.']);
        }

        $parsed = $this->tokenizeSqlStatements($sql);
        if ($parsed['unclosed_quote']) {
            throw ValidationException::withMessages([$errorKey => 'Backup SQL integrity check failed: unclosed string quote detected.']);
        }
        if ($parsed['unclosed_block_comment']) {
            throw ValidationException::withMessages([$errorKey => 'Backup SQL integrity check failed: unclosed block comment detected.']);
        }

        $statements = $parsed['statements'];
        if (empty($statements)) {
            throw ValidationException::withMessages([$errorKey => 'Backup file contains no executable SQL statements.']);
        }

        $hasDataOrSchema = false;
        foreach ($statements as $stmt) {
            if (preg_match('/^\s*(CREATE\s+DATABASE|DROP\s+DATABASE|USE\s+|GRANT\s+|REVOKE\s+|CREATE\s+USER|ALTER\s+USER|DROP\s+USER|LOAD\s+DATA|SET\s+GLOBAL|SET\s+PERSIST|INSTALL\s+PLUGIN|UNINSTALL\s+PLUGIN|SHUTDOWN)/i', $stmt)
                || preg_match('/\b(INTO\s+OUTFILE|INTO\s+DUMPFILE|LOAD_FILE\s*\(|DEFINER\s*=)/i', $stmt)) {
                throw ValidationException::withMessages([
                    $errorKey => 'Backup integrity check rejected disallowed server/privilege/filesystem SQL statement.',
                ]);
            }
            if (preg_match('/^\s*(CREATE\s+TABLE|INSERT\s+INTO)/i', $stmt)) {
                $hasDataOrSchema = true;
            }
        }

        if (!$hasDataOrSchema) {
            throw ValidationException::withMessages([
                $errorKey => 'Backup file does not appear to contain valid table definitions or data inserts.',
            ]);
        }

        return $statements;
    }

    /**
     * @return array{restored_filename: string, pre_restore_filename: string}
     */
    public function restoreBackup(string $filename, int $userId, bool $confirmed = false, ?string $connectionName = null): array
    {
        $this->authorize($userId);

        if (!$confirmed) {
            throw ValidationException::withMessages([
                'confirm' => 'Explicit confirmation is required before restoring a database backup.',
            ]);
        }

        $targetConnection = $connectionName ?: config('database.default');
        $path = $this->resolveSafeBackupPath($filename, true);
        $sql = File::get($path);

        // Validate integrity BEFORE creating pre-restore or executing SQL
        $this->validateSqlBackupIntegrity($sql, 'filename');

        // Always create an automatic safety snapshot prior to modifying any schema/data
        $preRestore = $this->createBackup($userId, 'pre-restore', $targetConnection);

        try {
            $restored = false;
            if (!app()->runningUnitTests()) {
                $restored = $this->tryMysqlCliRestore($path, $targetConnection);
            }

            if (!$restored) {
                $this->restoreSqlViaPdo($sql, $targetConnection);
            }
        } catch (\Throwable $e) {
            try {
                AuditLog::create([
                    'user_id' => $userId,
                    'action' => 'database.restore_failed',
                    'subject_type' => null,
                    'subject_id' => null,
                    'description' => "Restore of {$filename} failed. Pre-restore backup preserved: {$preRestore['filename']}",
                    'created_at' => now(),
                ]);
            } catch (\Throwable) {
                // Target connection state may prevent logging if same DB
            }

            $safeError = $this->sanitizeErrorMessage($e->getMessage(), $targetConnection);
            throw new RuntimeException(
                "Restore failed: {$safeError}. Recovery guidance: A pre-restore safety backup was saved as '{$preRestore['filename']}'. Restore that safety backup or inspect logs before retrying.",
                0,
                $e
            );
        }

        AuditLog::create([
            'user_id' => $userId,
            'action' => 'database.restored',
            'subject_type' => null,
            'subject_id' => null,
            'description' => "Database restored from {$filename} (pre-restore snapshot: {$preRestore['filename']})",
            'created_at' => now(),
        ]);

        return [
            'restored_filename' => $filename,
            'pre_restore_filename' => $preRestore['filename'],
        ];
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

    protected function generateSqlDumpViaPdo(?string $connectionName = null): string
    {
        $connection = DB::connection($connectionName ?: config('database.default'));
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

        // Export triggers
        $triggers = $pdo->query('SHOW TRIGGERS')->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($triggers)) {
            $out[] = 'DELIMITER ;;';
            foreach ($triggers as $trg) {
                $trgName = str_replace('`', '``', (string) ($trg['Trigger'] ?? ''));
                if ($trgName === '') {
                    continue;
                }
                $createTrgRow = $pdo->query("SHOW CREATE TRIGGER `{$trgName}`")->fetch(PDO::FETCH_ASSOC);
                $createTrgSql = $createTrgRow['SQL Original Statement'] ?? null;
                if ($createTrgSql) {
                    // Strip DEFINER clause for cross-host restore portability
                    $portableSql = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s+/i', '', (string) $createTrgSql);
                    $out[] = "DROP TRIGGER IF EXISTS `{$trgName}`;;";
                    $out[] = $portableSql . ';;';
                }
            }
            $out[] = 'DELIMITER ;';
            $out[] = '';
        }

        // Export stored procedures & functions for current DB
        $currentDb = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
        if ($currentDb !== '') {
            $dbQuoted = $pdo->quote($currentDb);
            foreach (['PROCEDURE', 'FUNCTION'] as $routineType) {
                $statusRows = $pdo->query("SHOW {$routineType} STATUS WHERE Db = {$dbQuoted}")->fetchAll(PDO::FETCH_ASSOC);
                if (!empty($statusRows)) {
                    $out[] = 'DELIMITER ;;';
                    foreach ($statusRows as $rRow) {
                        $rName = str_replace('`', '``', (string) ($rRow['Name'] ?? ''));
                        if ($rName === '') {
                            continue;
                        }
                        $createRoutine = $pdo->query("SHOW CREATE {$routineType} `{$rName}`")->fetch(PDO::FETCH_ASSOC);
                        $colKey = "Create " . ucfirst(strtolower($routineType));
                        $createSql = $createRoutine[$colKey] ?? null;
                        if ($createSql) {
                            $portable = preg_replace('/DEFINER=`[^`]+`@`[^`]+`\s+/i', '', (string) $createSql);
                            $out[] = "DROP {$routineType} IF EXISTS `{$rName}`;;";
                            $out[] = $portable . ';;';
                        }
                    }
                    $out[] = 'DELIMITER ;';
                    $out[] = '';
                }
            }
        }

        $out[] = 'SET FOREIGN_KEY_CHECKS=1;';

        return implode("\n", $out) . "\n";
    }

    protected function restoreSqlViaPdo(string $sql, ?string $connectionName = null): void
    {
        $pdo = DB::connection($connectionName ?: config('database.default'))->getPdo();
        $parsed = $this->tokenizeSqlStatements($sql);
        $statements = $parsed['statements'];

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
     * @return array<int, string>
     */
    protected function splitSqlStatements(string $sql): array
    {
        return $this->tokenizeSqlStatements($sql)['statements'];
    }

    /**
     * Split SQL file into individual statements safely while handling DELIMITER directives
     * and detecting unclosed quotes or block comments.
     *
     * @return array{statements: array<int, string>, unclosed_quote: bool, unclosed_block_comment: bool}
     */
    protected function tokenizeSqlStatements(string $sql): array
    {
        $statements = [];
        $current = '';
        $delimiter = ';';
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inLineComment = false;
        $inBlockComment = false;
        $sql = str_replace("\r\n", "\n", $sql);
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
                // Handle DELIMITER directives at line boundaries
                if (($i === 0 || $sql[$i - 1] === "\n") && preg_match('/^[ \t]*DELIMITER[ \t]+(\S+)[ \t]*(?:\n|$)/i', substr($sql, $i, 64), $dm)) {
                    if (trim($current) !== '') {
                        $statements[] = $current;
                        $current = '';
                    }
                    $delimiter = $dm[1];
                    $i += strlen($dm[0]) - 1;
                    continue;
                }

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

            $delimLen = strlen($delimiter);
            if (!$inSingleQuote && !$inDoubleQuote && $delimLen > 0 && substr($sql, $i, $delimLen) === $delimiter) {
                if (trim($current) !== '') {
                    $statements[] = $current;
                }
                $current = '';
                $i += $delimLen - 1;
                continue;
            }

            $current .= $ch;
        }

        if (trim($current) !== '') {
            $statements[] = $current;
        }

        return [
            'statements' => $statements,
            'unclosed_quote' => $inSingleQuote || $inDoubleQuote,
            'unclosed_block_comment' => $inBlockComment,
        ];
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

    protected function tryMysqldump(string $outputPath, ?string $connectionName = null): bool
    {
        $binary = $this->findMysqlBinary('mysqldump');
        if (!$binary) {
            return false;
        }

        $connName = $connectionName ?: config('database.default');
        $cfg = config("database.connections.{$connName}", []);
        if (($cfg['driver'] ?? '') !== 'mysql' || empty($cfg['database'])) {
            return false;
        }

        $cnfPath = $this->writeTempMysqlCnf($cfg, 'mysqldump');
        if (!$cnfPath) {
            return false;
        }

        try {
            $cmd = [
                $binary,
                "--defaults-extra-file={$cnfPath}",
                '--single-transaction',
                '--routines',
                '--triggers',
                "--result-file={$outputPath}",
                (string) $cfg['database'],
            ];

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

    protected function tryMysqlCliRestore(string $inputPath, ?string $connectionName = null): bool
    {
        $binary = $this->findMysqlBinary('mysql');
        if (!$binary) {
            return false;
        }

        $connName = $connectionName ?: config('database.default');
        $cfg = config("database.connections.{$connName}", []);
        if (($cfg['driver'] ?? '') !== 'mysql' || empty($cfg['database'])) {
            return false;
        }

        $cnfPath = $this->writeTempMysqlCnf($cfg, 'mysql');
        if (!$cnfPath) {
            return false;
        }

        try {
            $cmd = [
                $binary,
                "--defaults-extra-file={$cnfPath}",
                (string) $cfg['database'],
            ];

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

    protected function sanitizeErrorMessage(string $message, string $connectionName): string
    {
        $cfg = config("database.connections.{$connectionName}", []);
        $secrets = array_filter([
            (string) ($cfg['password'] ?? ''),
            (string) ($cfg['username'] ?? ''),
        ], fn ($s) => $s !== '');

        $clean = str_replace($secrets, '[REDACTED]', $message);
        return mb_substr(trim($clean), 0, 260);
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

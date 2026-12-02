<?php

namespace App\Http\Controllers;

use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class BackupDownloadController
{
    public function download(string $filename, DatabaseBackupService $backupService): BinaryFileResponse
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);

        $path = $backupService->resolveSafeBackupPath($filename, true);

        return response()->download($path, $filename, [
            'Content-Type' => 'application/sql',
        ]);
    }
}

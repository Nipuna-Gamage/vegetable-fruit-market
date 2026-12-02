<?php

namespace App\Livewire\Admin;

use App\Services\DatabaseBackupService;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

class DatabaseBackup extends Component
{
    use WithFileUploads;

    public string $label = '';
    public $uploadedSql = null;

    public bool $showRestoreModal = false;
    public string $restoreFilename = '';
    public bool $confirmRestore = false;

    public function mount(): void
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);
    }

    public function createBackup(DatabaseBackupService $backupService): void
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);

        $this->validate([
            'label' => 'nullable|string|max:30|regex:/^[A-Za-z0-9_-]*$/',
        ]);

        try {
            $result = $backupService->createBackup(Auth::id(), $this->label ?: null);
            $this->label = '';
            session()->flash('success', "Backup නිර්මාණය විය: {$result['filename']} ({$result['size_human']})");
        } catch (\Throwable $e) {
            $this->addError('label', 'Backup නිර්මාණය කිරීමේ දෝෂයකි: ' . $e->getMessage());
        }
    }

    public function uploadBackup(DatabaseBackupService $backupService): void
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);

        $this->validate([
            'uploadedSql' => 'required|file|max:51200',
        ]);

        try {
            $originalName = $this->uploadedSql->getClientOriginalName();
            $contents = file_get_contents($this->uploadedSql->getRealPath());
            $saved = $backupService->storeUploadedBackup($originalName, (string) $contents, Auth::id());
            $this->uploadedSql = null;
            session()->flash('success', "SQL ගොනුව උඩුගත කරන ලදී: {$saved}");
        } catch (\Throwable $e) {
            $this->addError('uploadedSql', $e->getMessage());
        }
    }

    public function openRestoreModal(string $filename): void
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);
        $this->restoreFilename = $filename;
        $this->confirmRestore = false;
        $this->showRestoreModal = true;
    }

    public function closeRestoreModal(): void
    {
        $this->showRestoreModal = false;
        $this->restoreFilename = '';
        $this->confirmRestore = false;
    }

    public function executeRestore(DatabaseBackupService $backupService): void
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);

        $this->validate([
            'restoreFilename' => 'required|string',
            'confirmRestore' => 'accepted',
        ], [
            'confirmRestore.accepted' => 'Database Restore කිරීමට තහවුරු කිරීමේ කොටුව ලකුණු කරන්න.',
        ]);

        try {
            $result = $backupService->restoreBackup($this->restoreFilename, Auth::id(), true);
            $restoredName = $result['restored_filename'];
            $preRestore = $result['pre_restore_filename'];
            $this->closeRestoreModal();
            session()->flash('success', "දත්ත ගබඩාව සාර්ථකව ප්‍රතිසාධනය (Restore) කරන ලදී: {$restoredName} (පෙර ආරක්ෂිත පිටපත: {$preRestore})");
        } catch (\Throwable $e) {
            $this->addError('confirmRestore', 'Restore දෝෂයකි: ' . $e->getMessage());
        }
    }

    public function deleteBackup(string $filename, DatabaseBackupService $backupService): void
    {
        abort_unless(Auth::user()?->can('manage backups'), 403);

        try {
            $backupService->deleteBackup($filename, Auth::id());
            session()->flash('success', "Backup ගොනුව මකා දමන ලදී: {$filename}");
        } catch (\Throwable $e) {
            session()->flash('error', $e->getMessage());
        }
    }

    public function render(DatabaseBackupService $backupService)
    {
        $backups = $backupService->listBackups(Auth::id());

        return view('livewire.admin.database-backup', [
            'backups' => $backups,
        ])->layout('layouts.app');
    }
}

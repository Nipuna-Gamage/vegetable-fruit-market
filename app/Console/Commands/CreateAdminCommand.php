<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class CreateAdminCommand extends Command
{
    protected $signature = 'market:create-admin
                            {--name= : Administrator full name}
                            {--email= : Administrator email address}
                            {--password= : Strong password (min 10 chars; leave blank to auto-generate)}';

    protected $description = 'Create or promote a secure administrator account without hardcoded passwords';

    public function handle(): int
    {
        $name = $this->option('name') ?: $this->ask('Administrator name', 'System Admin');
        $email = $this->option('email') ?: $this->ask('Administrator email');
        $password = $this->option('password');

        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('A valid email address is required.');
            return self::FAILURE;
        }

        if ($password === null || $password === '') {
            if ($this->input->isInteractive()) {
                $entered = $this->secret('Enter strong password (min 10 chars, or press Enter to auto-generate)');
                $password = $entered ?: null;
            }
        }

        $generated = false;
        if (!$password) {
            $password = Str::password(16);
            $generated = true;
        } elseif (strlen($password) < 10) {
            $this->error('Password must be at least 10 characters long.');
            return self::FAILURE;
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $user = DB::transaction(function () use ($name, $email, $password) {
            $adminRole = Role::firstOrCreate(['name' => 'admin']);
            if (Permission::count() > 0) {
                $adminRole->syncPermissions(Permission::all());
            }

            $user = User::updateOrCreate(
                ['email' => Str::lower(trim($email))],
                ['name' => trim($name), 'password' => Hash::make($password)]
            );
            $user->syncRoles(['admin']);

            AuditLog::create([
                'user_id' => $user->id,
                'action' => 'user.admin_provisioned',
                'subject_type' => User::class,
                'subject_id' => $user->id,
                'description' => "Admin account provisioned via CLI for {$user->email}",
                'created_at' => now(),
            ]);

            return $user;
        });

        $this->info("Administrator ready: {$user->email}");
        if ($generated) {
            $this->warn("Generated temporary password (save and change immediately): {$password}");
        }

        return self::SUCCESS;
    }
}

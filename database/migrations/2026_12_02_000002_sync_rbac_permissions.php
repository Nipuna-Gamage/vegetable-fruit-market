<?php

use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            'view dashboard',
            'manage pos',
            'override pos price',
            'void sales',
            'manage farmers',
            'manage products',
            'manage stock',
            'manage farmer payments',
            'allow farmer advance',
            'manage expenses',
            'view reports',
            'export reports',
            'view customers',
            'manage customers',
            'manage cash book',
            'close daily cash',
            'manage bank register',
            'manage backups',
            'manage users',
        ];

        foreach ($permissions as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        if ($admin = Role::where('name', 'admin')->first()) {
            $admin->syncPermissions(Permission::all());
        }

        if ($manager = Role::where('name', 'manager')->first()) {
            $manager->syncPermissions([
                'view dashboard',
                'manage pos',
                'override pos price',
                'void sales',
                'manage farmers',
                'manage products',
                'manage stock',
                'manage farmer payments',
                'allow farmer advance',
                'manage expenses',
                'view reports',
                'export reports',
                'view customers',
                'manage customers',
                'manage cash book',
                'close daily cash',
                'manage bank register',
            ]);
        }

        if ($cashier = Role::where('name', 'cashier')->first()) {
            $cashier->syncPermissions([
                'view dashboard',
                'manage pos',
                'view customers',
                'manage customers',
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Additive permissions sync - non-destructive down
    }
};

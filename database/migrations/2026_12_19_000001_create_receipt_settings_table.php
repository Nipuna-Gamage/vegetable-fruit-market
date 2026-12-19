<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('receipt_settings')) {
            Schema::create('receipt_settings', function (Blueprint $table) {
                $table->id();
                $table->string('store_name')->default('THARINDU SUPER MART');
                $table->string('phone')->nullable();
                $table->string('email')->nullable();
                $table->string('address_line_1')->nullable();
                $table->string('address_line_2')->nullable();
                $table->string('thank_you')->nullable();
                $table->string('software_by')->nullable();
                $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }

        if (Schema::hasTable('permissions') && Schema::hasTable('roles')) {
            $perm = Permission::firstOrCreate(['name' => 'manage settings']);
            $admin = Role::where('name', 'admin')->first();
            if ($admin) {
                $admin->givePermissionTo($perm);
            }
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('receipt_settings');
    }
};

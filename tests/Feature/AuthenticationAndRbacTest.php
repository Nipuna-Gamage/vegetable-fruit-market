<?php

namespace Tests\Feature;

use App\Livewire\Sales\SalesList;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected Role $adminRole;
    protected Role $managerRole;
    protected Role $cashierRole;

    protected function setUp(): void
    {
        parent::setUp();

        $this->adminRole = Role::firstOrCreate(['name' => 'admin']);
        $this->adminRole->syncPermissions(Permission::all());

        $this->managerRole = Role::firstOrCreate(['name' => 'manager']);
        $this->managerRole->syncPermissions([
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
        ]);

        $this->cashierRole = Role::firstOrCreate(['name' => 'cashier']);
        $this->cashierRole->syncPermissions(['view dashboard', 'manage pos']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/')->assertRedirect('/login');
        $this->get('/pos')->assertRedirect('/login');
        $this->get('/reports')->assertRedirect('/login');
    }

    public function test_authenticated_cashier_can_access_dashboard_pos_and_sales(): void
    {
        $cashier = User::create([
            'name' => 'Front Cashier',
            'email' => 'cashier_rbac@market.com',
            'password' => bcrypt('password'),
        ]);
        $cashier->assignRole($this->cashierRole);

        $this->actingAs($cashier)->get('/')->assertStatus(200);
        $this->actingAs($cashier)->get('/pos')->assertStatus(200);
        $this->actingAs($cashier)->get('/sales')->assertStatus(200);
    }

    public function test_cashier_is_blocked_from_management_and_admin_routes(): void
    {
        $cashier = User::create([
            'name' => 'Front Cashier',
            'email' => 'cashier_rbac2@market.com',
            'password' => bcrypt('password'),
        ]);
        $cashier->assignRole($this->cashierRole);

        $this->actingAs($cashier)->get('/farmers')->assertStatus(403);
        $this->actingAs($cashier)->get('/farmer-payments')->assertStatus(403);
        $this->actingAs($cashier)->get('/products')->assertStatus(403);
        $this->actingAs($cashier)->get('/stock/receivings')->assertStatus(403);
        $this->actingAs($cashier)->get('/stock/adjustments')->assertStatus(403);
        $this->actingAs($cashier)->get('/expenses')->assertStatus(403);
        $this->actingAs($cashier)->get('/reports')->assertStatus(403);
        $this->actingAs($cashier)->get('/users')->assertStatus(403);

        Livewire::actingAs($cashier)
            ->test(SalesList::class)
            ->call('openVoidModal', 1)
            ->assertForbidden();
    }

    public function test_admin_can_access_user_management_and_reports_audit_logs(): void
    {
        $admin = User::create([
            'name' => 'System Admin',
            'email' => 'admin_rbac@market.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole($this->adminRole);

        AuditLog::create([
            'user_id' => $admin->id,
            'action' => 'system.check',
            'description' => 'Audit log user relation test',
            'created_at' => now(),
        ]);

        $this->actingAs($admin)->get('/users')->assertStatus(200);

        Livewire::actingAs($admin)
            ->test(\App\Livewire\Reports\ReportIndex::class)
            ->call('setTab', 'audit')
            ->assertSee('Audit log user relation test');
    }

    public function test_authenticated_user_can_logout(): void
    {
        $user = User::create([
            'name' => 'User to Logout',
            'email' => 'logout_test@market.com',
            'password' => bcrypt('password'),
        ]);

        $response = $this->actingAs($user)->post('/logout');
        $response->assertRedirect('/login');
        $this->assertGuest();
    }
}

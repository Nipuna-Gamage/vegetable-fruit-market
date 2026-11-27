<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuthenticationAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Role::firstOrCreate(['name' => 'admin']);
        Role::firstOrCreate(['name' => 'manager']);
        Role::firstOrCreate(['name' => 'cashier']);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $response = $this->get('/');
        $response->assertRedirect('/login');

        $response = $this->get('/pos');
        $response->assertRedirect('/login');

        $response = $this->get('/reports');
        $response->assertRedirect('/login');
    }

    public function test_authenticated_user_can_access_dashboard_and_pos(): void
    {
        $cashier = User::create([
            'name' => 'Front Cashier',
            'email' => 'cashier_rbac@market.com',
            'password' => bcrypt('password'),
        ]);
        $cashier->assignRole('cashier');

        $response = $this->actingAs($cashier)->get('/');
        $response->assertStatus(200);

        $response = $this->actingAs($cashier)->get('/pos');
        $response->assertStatus(200);
    }

    public function test_cashier_cannot_access_admin_user_management(): void
    {
        $cashier = User::create([
            'name' => 'Front Cashier',
            'email' => 'cashier_rbac2@market.com',
            'password' => bcrypt('password'),
        ]);
        $cashier->assignRole('cashier');

        $response = $this->actingAs($cashier)->get('/users');
        $response->assertStatus(403);
    }

    public function test_admin_can_access_user_management(): void
    {
        $admin = User::create([
            'name' => 'System Admin',
            'email' => 'admin_rbac@market.com',
            'password' => bcrypt('password'),
        ]);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get('/users');
        $response->assertStatus(200);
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

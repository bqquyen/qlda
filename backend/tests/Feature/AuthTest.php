<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_spa_csrf_endpoint_issues_a_cookie(): void
    {
        $this->getJson('/sanctum/csrf-cookie')
            ->assertNoContent()
            ->assertCookie('XSRF-TOKEN', null, false);
    }

    public function test_login_with_valid_credentials(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create([
            'email' => 'admin@achoen.com',
            'password' => bcrypt('password'),
            'role_id' => $role->id,
        ]);

        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@achoen.com',
            'password' => 'password',
        ]);

        $response->assertStatus(200);
        $response->assertJson(['message' => 'Đăng nhập thành công.']);
        $this->assertAuthenticated();
    }

    public function test_login_with_invalid_credentials(): void
    {
        $response = $this->postJson('/api/auth/login', [
            'email' => 'admin@achoen.com',
            'password' => 'wrongpassword',
        ]);

        $response->assertStatus(422);
        $this->assertGuest();
    }

    public function test_login_validation_errors(): void
    {
        $response = $this->postJson('/api/auth/login', []);

        $response->assertStatus(422);
        $response->assertJsonValidationErrors(['email', 'password']);
    }

    public function test_authenticated_user_can_get_profile(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $response = $this->actingAs($user)->getJson('/api/auth/user');

        $response->assertStatus(200);
        $response->assertJsonStructure(['user']);
    }

    public function test_unauthenticated_user_cannot_get_profile(): void
    {
        $response = $this->getJson('/api/auth/user');

        $response->assertStatus(401);
    }

    public function test_logout(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $response = $this->actingAs($user)
            ->postJson('/api/auth/logout')
            ->assertStatus(200);

        $response->assertJson(['message' => 'Đăng xuất thành công.']);
    }

    public function test_change_password(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'password' => bcrypt('oldpassword'),
        ]);

        $this->actingAs($user)
            ->postJson('/api/auth/change-password', [
                'current_password' => 'oldpassword',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertStatus(200)
            ->assertJson(['message' => 'Đổi mật khẩu thành công.']);

        $this->assertTrue(password_verify('newpassword123', $user->fresh()->password));
    }

    public function test_change_password_wrong_current_password(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create([
            'role_id' => $role->id,
            'password' => bcrypt('oldpassword'),
        ]);

        $this->actingAs($user)
            ->postJson('/api/auth/change-password', [
                'current_password' => 'wrongpassword',
                'password' => 'newpassword123',
                'password_confirmation' => 'newpassword123',
            ])
            ->assertStatus(422);
    }
}
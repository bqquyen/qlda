<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RBACTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_has_full_access(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->assertTrue($user->isAdmin());
        $this->assertFalse($user->isManager());
        $this->assertFalse($user->isEmployee());
        $this->assertTrue($user->hasRole('admin'));
        $this->actingAs($user)->getJson('/api/employees')->assertOk();
    }

    public function test_manager_has_manager_role(): void
    {
        $role = Role::factory()->create(['slug' => 'manager']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($user->isAdmin());
        $this->assertTrue($user->isManager());
        $this->assertFalse($user->isEmployee());
        $this->assertTrue($user->hasRole('manager'));
    }

    public function test_employee_has_employee_role(): void
    {
        $role = Role::factory()->create(['slug' => 'employee']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->assertFalse($user->isAdmin());
        $this->assertFalse($user->isManager());
        $this->assertTrue($user->isEmployee());
        $this->assertTrue($user->hasRole('employee'));
    }

    public function test_manager_cannot_access_other_store_data(): void
    {
        $managerRole = Role::factory()->create(['slug' => 'manager']);
        $manager = User::factory()->create(['role_id' => $managerRole->id]);

        $store1 = Store::factory()->create(['name' => 'Cửa hàng 1']);
        $store2 = Store::factory()->create(['name' => 'Cửa hàng 2']);

        $managerEmployee = Employee::factory()->create([
            'user_id' => $manager->id,
            'store_id' => $store1->id,
        ]);

        $this->assertEquals($store1->id, $managerEmployee->store_id);
        $this->assertNotEquals($store2->id, $managerEmployee->store_id);

        // Manager only owns store1, not store2
        $this->assertTrue($managerEmployee->store_id === $store1->id);
        $this->assertFalse($managerEmployee->store_id === $store2->id);
        $this->actingAs($manager)->getJson("/api/stores/{$store1->id}")->assertOk();
        $this->getJson("/api/stores/{$store2->id}")->assertForbidden();
    }

    public function test_employee_cannot_access_other_employee_data(): void
    {
        $employeeRole = Role::factory()->create(['slug' => 'employee']);
        $employee1 = User::factory()->create(['role_id' => $employeeRole->id]);
        $employee2 = User::factory()->create(['role_id' => $employeeRole->id]);

        $this->assertNotEquals($employee1->id, $employee2->id);
        $own = Employee::factory()->for($employee1)->create();
        $other = Employee::factory()->for($employee2)->create();
        $this->actingAs($employee1)->getJson("/api/employees/{$own->id}")->assertOk();
        $this->getJson("/api/employees/{$other->id}")->assertForbidden();
    }

    public function test_unauthenticated_access_denied(): void
    {
        $response = $this->getJson('/api/auth/user');
        $response->assertStatus(401);
    }

    public function test_employee_cannot_access_admin_routes(): void
    {
        $employeeRole = Role::factory()->create(['slug' => 'employee']);
        $user = User::factory()->create(['role_id' => $employeeRole->id]);

        $this->assertFalse($user->isAdmin());
        $this->assertTrue($user->isEmployee());
        Employee::factory()->for($user)->create();
        $this->actingAs($user)->getJson('/api/profile')->assertOk();
        $this->postJson('/api/stores', [])->assertForbidden();
    }
}
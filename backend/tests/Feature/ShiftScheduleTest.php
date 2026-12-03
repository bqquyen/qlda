<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ShiftScheduleTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_list_shifts(): void
    {
        $role = Role::factory()->create(['slug' => 'admin']);
        $user = User::factory()->create(['role_id' => $role->id]);

        $this->actingAs($user)
            ->getJson('/api/shifts')
            ->assertStatus(200)
            ->assertJsonStructure([
                'data',
                'meta' => ['total', 'per_page', 'current_page', 'last_page']
            ]);
    }

    public function test_manager_can_list_shifts_in_store(): void
    {
        $managerRole = Role::factory()->create(['slug' => 'manager']);
        $manager = User::factory()->create(['role_id' => $managerRole->id]);
        $employee = Employee::factory()->create(['is_active' => true, 'user_id' => $manager->id]);
        // Use the employee's store
        $store = $employee->store;

        Shift::factory()->count(3)->create(['store_id' => $store->id]);
        Shift::factory()->create();

        $this->actingAs($manager)
            ->getJson('/api/shifts?store_id=' . $store->id)
            ->assertStatus(200)
            ->assertJsonCount(3, 'data');
    }

    public function test_employee_cannot_create_shift(): void
    {
        $employeeRole = Role::factory()->create(['slug' => 'employee']);
        $user = User::factory()->create(['role_id' => $employeeRole->id]);
        $employee = Employee::factory()->create(['user_id' => $user->id]);

        $this->actingAs($user)
            ->postJson('/api/shifts', [
                'name' => 'Ca trưa',
                'code' => 'CA_TRUA',
                'start_time' => '12:00:00',
                'end_time' => '13:00:00',
                'store_id' => $employee->store_id,
            ])
            ->assertStatus(403);
    }

    public function test_shift_creation_validation(): void
    {
        $adminRole = Role::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        // Admin can create shifts (policy allows it)
        $response = $this->actingAs($admin)
            ->postJson('/api/shifts', [
                'name' => 'Ca trưa',
                'code' => 'CA_TRUA',
                'start_time' => '12:00:00',
                'end_time' => '13:00:00',
                'store_id' => Store::factory()->create()->id,
            ]);

        // Admin should be able to create a shift
        $response->assertStatus(201)
            ->assertJson(['message' => 'Ca lam da duoc tao thanh cong']);
    }

    public function test_shift_duration_calculation(): void
    {
        $adminRole = Role::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);

        $shift = Shift::factory()->create([
            'name' => 'Ca overnight',
            'code' => 'CA_OVERNIGHT',
            'start_time' => '22:00:00',
            'end_time' => '06:00:00',
        ]);

        // Overnight shift: 22:00 to 06:00 = 8 hours
        $this->assertSame(480 - $shift->break_minutes, $shift->durationMinutes());
    }

    public function test_manager_cannot_create_shift_in_other_store(): void
    {
        $managerRole = Role::factory()->create(['slug' => 'manager']);
        $manager = User::factory()->create(['role_id' => $managerRole->id]);
        Employee::factory()->create(['user_id' => $manager->id]);
        $otherStore = Store::factory()->create(['name' => 'Other Store']);

        $this->actingAs($manager)
            ->postJson('/api/shifts', [
                'name' => 'Ca trưa',
                'code' => 'CA_TRUA',
                'start_time' => '12:00:00',
                'end_time' => '13:00:00',
                'store_id' => $otherStore->id,
            ])
            ->assertStatus(403);
    }

    public function test_list_schedules_with_filters(): void
    {
        $adminRole = Role::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $employee = Employee::factory()->create(['is_active' => true]);
        $shift = Shift::factory()->create(['name' => 'Ca sáng', 'code' => 'CA_SANG', 'store_id' => $employee->store_id]);

        WorkSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2024-01-15',
            'store_id' => $employee->store_id,
            'status' => 'scheduled',
        ]);

        $this->actingAs($admin)
            ->getJson('/api/work-schedules?employee_id=' . $employee->id . '&shift_id=' . $shift->id)
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1);
    }

    public function test_duplicate_schedule_prevention(): void
    {
        $adminRole = Role::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $employee = Employee::factory()->create(['is_active' => true]);
        $shift = Shift::factory()->create(['name' => 'Ca sáng', 'code' => 'CA_SANG', 'store_id' => $employee->store_id]);

        // Create first schedule
        WorkSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2024-01-15',
            'store_id' => $employee->store_id,
            'status' => 'scheduled',
        ]);

        // Try to create duplicate
        $response = $this->actingAs($admin)
            ->postJson('/api/work-schedules', [
                'employee_id' => $employee->id,
                'shift_id' => $shift->id,
                'work_date' => '2024-01-15',
            ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Nhân viên đã được phân công ca làm vào ngày này']);
    }

    public function test_overlapping_schedule_prevention(): void
    {
        $adminRole = Role::factory()->create(['slug' => 'admin']);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        $employee = Employee::factory()->create(['is_active' => true]);
        $shift1 = Shift::factory()->create([
            'name' => 'Ca sáng', 'code' => 'CA_SANG',
            'store_id' => $employee->store_id,
            'start_time' => '08:00:00',
            'end_time' => '12:00:00',
        ]);
        $shift2 = Shift::factory()->create([
            'name' => 'Ca chiều', 'code' => 'CA_CHIEU',
            'store_id' => $employee->store_id,
            'start_time' => '10:00:00',
            'end_time' => '14:00:00',
        ]);

        // Create first schedule with shift1
        WorkSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift1->id,
            'work_date' => '2024-01-15',
            'store_id' => $employee->store_id,
            'status' => 'scheduled',
        ]);

        // Try to create overlapping schedule with shift2
        $response = $this->actingAs($admin)
            ->postJson('/api/work-schedules', [
                'employee_id' => $employee->id,
                'shift_id' => $shift2->id,
                'work_date' => '2024-01-15',
            ]);

        $response->assertStatus(422)
            ->assertJson(['message' => 'Ca làm trùng lặp với ca làm đã có: Ca sáng']);
    }

    public function test_personal_schedule_access(): void
    {
        $employeeRole = Role::factory()->create(['slug' => 'employee']);
        $user = User::factory()->create(['role_id' => $employeeRole->id]);
        $employee = Employee::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $otherEmployee = Employee::factory()->create(['is_active' => true]);
        $shift = Shift::factory()->create(['name' => 'Ca sáng', 'code' => 'CA_SANG', 'store_id' => $employee->store_id]);

        // Create schedule for own employee
        WorkSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2024-01-15',
            'store_id' => $employee->store_id,
            'status' => 'scheduled',
        ]);

        $otherSchedule = WorkSchedule::factory()->create([
            'employee_id' => $otherEmployee->id,
            'store_id' => $otherEmployee->store_id,
            'shift_id' => Shift::factory()->create(['store_id' => $otherEmployee->store_id])->id,
        ]);

        // Employee can view their own schedule
        $this->actingAs($user)
            ->getJson('/api/work-schedules/personal')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.total', 1);

        // Employee cannot view another employee's schedule
        $response = $this->actingAs($user)
            ->getJson('/api/work-schedules/' . $otherSchedule->id)
            ->assertStatus(403);
    }

    public function test_employee_cannot_update_schedule(): void
    {
        $employeeRole = Role::factory()->create(['slug' => 'employee']);
        $user = User::factory()->create(['role_id' => $employeeRole->id]);
        $employee = Employee::factory()->create(['user_id' => $user->id, 'is_active' => true]);
        $shift = Shift::factory()->create(['name' => 'Ca sáng', 'code' => 'CA_SANG', 'store_id' => $employee->store_id]);
        $schedule = WorkSchedule::factory()->create([
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'work_date' => '2024-01-15',
            'store_id' => $employee->store_id,
            'status' => 'scheduled',
        ]);

        $this->actingAs($user)
            ->putJson('/api/work-schedules/' . $schedule->id, [
                'shift_id' => Shift::factory()->create(['store_id' => $employee->store_id])->id,
            ])
            ->assertStatus(403);
    }

    public function test_unauthenticated_access_denied(): void
    {
        $response = $this->getJson('/api/shifts');
        $response->assertStatus(401);

        $response = $this->getJson('/api/work-schedules');
        $response->assertStatus(401);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HrmRegressionTest extends TestCase
{
    use RefreshDatabase;

    public function test_overnight_conflict_is_rejected_in_both_assignment_orders_and_on_update(): void
    {
        $this->actingAs($this->user('admin'));
        $employee = Employee::factory()->create(['is_active' => true]);
        $night = $this->shift($employee, '22:00:00', '06:00:00');
        $early = $this->shift($employee, '05:00:00', '07:00:00');
        $boundary = $this->shift($employee, '06:00:00', '07:00:00');

        $nightData = ['employee_id' => $employee->id, 'shift_id' => $night->id, 'work_date' => '2025-04-10'];
        $earlyData = ['employee_id' => $employee->id, 'shift_id' => $early->id, 'work_date' => '2025-04-11'];
        $nightId = $this->postJson('/api/work-schedules', $nightData)->assertCreated()
            ->assertJsonPath('data.store_id', $employee->store_id)->json('data.id');

        $this->postJson('/api/work-schedules', $earlyData)->assertUnprocessable()->assertJsonValidationErrors('work_date');
        $boundaryId = $this->postJson('/api/work-schedules', [...$earlyData, 'shift_id' => $boundary->id])
            ->assertCreated()->json('data.id');
        $this->putJson("/api/work-schedules/$boundaryId", ['shift_id' => $early->id])
            ->assertUnprocessable()->assertJsonValidationErrors('work_date');

        $this->deleteJson("/api/work-schedules/$nightId")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->putJson("/api/work-schedules/$boundaryId", ['shift_id' => $early->id])
            ->assertOk()->assertJsonPath('data.shift_id', $early->id);
        $this->putJson("/api/work-schedules/$nightId", ['status' => 'scheduled'])
            ->assertUnprocessable()->assertJsonValidationErrors('work_date');
    }

    public function test_manager_scope_applies_to_filters_details_and_assignment_targets(): void
    {
        $manager = $this->user('manager');
        $local = Employee::factory()->create(['user_id' => $manager->id, 'is_active' => true]);
        $foreign = Employee::factory()->create(['is_active' => true]);
        $localShift = $this->shift($local);
        $foreignShift = $this->shift($foreign);
        $foreignData = ['employee_id' => $foreign->id, 'shift_id' => $foreignShift->id, 'work_date' => '2025-08-11'];
        $this->actingAs($this->user('admin'));
        $foreignId = $this->postJson('/api/work-schedules', $foreignData)->assertCreated()->json('data.id');

        $this->actingAs($manager);
        $localData = ['employee_id' => $local->id, 'shift_id' => $localShift->id, 'work_date' => '2025-08-11'];
        $this->postJson('/api/work-schedules/bulk', ['assignments' => [$localData, $foreignData]])->assertForbidden();
        $this->assertDatabaseMissing('work_schedules', ['employee_id' => $local->id]);
        $localId = $this->postJson('/api/work-schedules', $localData)->assertCreated()->json('data.id');

        $this->getJson('/api/shifts')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $localShift->id);
        $this->getJson('/api/work-schedules')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $localId);
        $this->getJson("/api/work-schedules/$foreignId")->assertForbidden();
        $this->getJson("/api/stores/{$foreign->store_id}")->assertForbidden();
        $this->getJson("/api/employees/{$foreign->id}")->assertForbidden();
        $this->putJson("/api/shifts/{$localShift->id}", ['store_id' => $foreign->store_id])->assertForbidden();
        $this->putJson("/api/work-schedules/$localId", $foreignData)->assertForbidden();
        $this->getJson('/api/dashboard?date=2025-08-11')->assertOk()
            ->assertJsonPath('data.stores', 1)->assertJsonPath('data.schedules', 1);

        $this->actingAs($this->user('employee'))
            ->getJson('/api/work-schedules/personal')->assertForbidden();
    }

    public function test_shift_crud_validates_effective_times_and_protects_assigned_shifts(): void
    {
        $this->actingAs($this->user('admin'));
        $employee = Employee::factory()->create(['is_active' => true]);
        $store = $employee->store;
        $payload = ['name' => 'Night', 'code' => 'NIGHT-TEST', 'store_id' => $store->id,
            'start_time' => '22:00', 'end_time' => '06:00', 'break_minutes' => 30];

        $this->postJson('/api/shifts', [...$payload, 'end_time' => '22:00'])->assertUnprocessable();
        $id = $this->postJson('/api/shifts', $payload)->assertCreated()
            ->assertJsonPath('data.is_active', true)->json('data.id');
        $this->assertSame(450, Shift::findOrFail($id)->durationMinutes());
        $this->getJson('/api/shifts?search='.urlencode($store->name))->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/shifts?sort=unknown')->assertUnprocessable();
        $this->putJson("/api/shifts/$id", ['code' => $payload['code'], 'name' => 'Updated'])
            ->assertOk()->assertJsonPath('data.name', 'Updated');
        $this->postJson("/api/shifts/$id/deactivate")->assertOk()->assertJsonPath('data.is_active', false);
        $this->postJson("/api/shifts/$id/activate")->assertOk()->assertJsonPath('data.is_active', true);
        $this->postJson('/api/work-schedules', ['employee_id' => $employee->id, 'shift_id' => $id, 'work_date' => '2025-02-01'])
            ->assertCreated();
        $this->putJson("/api/shifts/$id", ['start_time' => '23:00'])->assertUnprocessable();
        $this->postJson("/api/shifts/$id/deactivate")->assertUnprocessable();
        $this->deleteJson("/api/shifts/$id")->assertUnprocessable();
        $this->deleteJson('/api/shifts/'.$this->shift($employee)->id)->assertOk();
    }

    public function test_employee_crud_profile_and_manager_role_restrictions(): void
    {
        $admin = $this->user('admin');
        $manager = $this->user('manager');
        $managerEmployee = Employee::factory()->create(['user_id' => $manager->id]);
        $workerRole = Role::factory()->create(['slug' => 'employee', 'name' => 'Employee']);
        $position = Position::factory()->create();
        $input = [
            'name' => 'Audit Worker', 'email' => 'worker@example.test', 'password' => 'test-password',
            'store_id' => $managerEmployee->store_id, 'position_id' => $position->id,
            'role_id' => $workerRole->id, 'employee_code' => 'AUDIT-WORKER',
        ];
        $this->actingAs($manager);
        $this->postJson('/api/employees', [...$input, 'role_id' => $admin->role_id])->assertForbidden();
        $this->postJson('/api/employees', [...$input, 'store_id' => Store::factory()->create()->id])->assertForbidden();
        $id = $this->postJson('/api/employees', $input)->assertCreated()->json('data.id');
        $this->putJson("/api/employees/{$managerEmployee->id}", ['name' => 'Different'])->assertForbidden();
        $this->getJson('/api/employees?search=Audit&sort=name&per_page=1')->assertOk()->assertJsonPath('data.0.id', $id);
        $this->putJson("/api/employees/$id", ['phone' => '012345'])->assertOk()->assertJsonPath('data.phone', '012345');

        $worker = Employee::findOrFail($id)->user;
        $this->actingAs($worker);
        $this->getJson('/api/profile')->assertOk()->assertJsonPath('data.name', 'Audit Worker');
        $this->putJson('/api/profile', ['name' => 'New Name', 'email' => $input['email'], 'role_id' => $admin->role_id])
            ->assertOk()->assertJsonPath('data.employee.phone', '012345')->assertJsonPath('data.role.slug', 'employee');
        $this->getJson('/api/positions')->assertForbidden();
        $this->getJson('/api/stores')->assertForbidden();
        $this->actingAs($admin)->deleteJson("/api/employees/$id")->assertOk();
        $this->assertSoftDeleted($worker);
    }

    public function test_admin_store_and_position_crud(): void
    {
        $this->actingAs($this->user('admin'));
        $store = $this->postJson('/api/stores', ['name' => 'Audit Store', 'address' => '1 Test Street', 'phone' => '012345'])
            ->assertCreated()->json('data.id');
        $position = $this->postJson('/api/positions', ['name' => 'Audit Position', 'code' => 'AUDIT',
            'base_salary' => 100, 'hourly_rate' => 10])
            ->assertCreated()->json('data.id');
        $this->putJson("/api/stores/$store", ['is_active' => false])->assertOk()->assertJsonPath('data.is_active', false);
        $this->getJson('/api/stores?is_active=false&search=Audit')->assertOk()->assertJsonPath('data.0.id', $store);
        $this->putJson("/api/positions/$position", ['description' => 'Updated'])->assertOk()->assertJsonPath('data.description', 'Updated');
        $this->getJson("/api/positions/$position")->assertOk()->assertJsonPath('data.code', 'AUDIT');
        $this->deleteJson("/api/positions/$position")->assertOk();
        $this->deleteJson("/api/stores/$store")->assertOk();
    }

    private function user(string $slug): User
    {
        return User::factory()->for(Role::factory()->state(['slug' => $slug, 'name' => ucfirst($slug)]))->create();
    }

    private function shift(Employee $employee, string $start = '08:00:00', string $end = '16:00:00'): Shift
    {
        return Shift::factory()->create(['store_id' => $employee->store_id,
            'start_time' => $start, 'end_time' => $end, 'break_minutes' => 0, 'is_active' => true]);
    }
}

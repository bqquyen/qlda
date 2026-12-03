<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\V1\ShiftController;
use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Tests\TestCase;

class Phase4AHardeningTest extends TestCase
{
    use RefreshDatabase;

    public function test_deactivation_revokes_a_session_even_after_reactivation(): void
    {
        $manager = $this->user('manager');
        $employee = Employee::factory()->for($manager)->create();
        $admin = $this->user('admin');
        $this->actingAs($admin)->putJson("/api/employees/{$employee->id}", ['is_active' => false])->assertOk();
        $this->assertSame(1, $manager->fresh()->session_version);
        Auth::forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $manager->email, 'password' => 'password'])->assertUnprocessable();

        $this->actingAs($admin)->putJson("/api/employees/{$employee->id}", ['is_active' => true])->assertOk();
        $this->actingAs($manager->fresh())->withSession([
            Auth::guard('web')->getName() => $manager->id,
            'account_session_version' => 0,
        ])->getJson('/api/auth/user')->assertUnauthorized();

        Auth::forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $manager->email, 'password' => 'password'])
            ->assertOk()->assertSessionHas('account_session_version', 1);

        // The active session survives ordinary profile reads but not a later account deletion.
        Auth::forgetGuards();
        $this->actingAs($admin)->withSession([
            Auth::guard('web')->getName() => $admin->id,
            'account_session_version' => $admin->session_version,
        ])->deleteJson("/api/employees/{$employee->id}")->assertOk();
        $this->assertSoftDeleted($manager);
        Auth::forgetGuards();
        $this->withSession([
            Auth::guard('web')->getName() => $manager->id,
            'account_session_version' => 1,
        ])->getJson('/api/auth/user')->assertUnauthorized();
    }

    public function test_login_limits_normalized_account_and_ip_and_recovers(): void
    {
        $credentials = ['email' => 'hardening@example.test', 'password' => 'wrong-password'];
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $this->postJson('/api/auth/login', $credentials)->assertUnprocessable();
        }
        $this->postJson('/api/auth/login', [...$credentials, 'email' => ' HARDENING@example.test '])->assertTooManyRequests();
        $this->travel(61)->seconds();
        $this->postJson('/api/auth/login', $credentials)->assertUnprocessable();

        for ($attempt = 0; $attempt < 39; $attempt++) {
            $this->postJson('/api/auth/login', [...$credentials, 'email' => "worker{$attempt}@example.test"])->assertUnprocessable();
        }
        $this->postJson('/api/auth/login', [...$credentials, 'email' => 'another@example.test'])->assertTooManyRequests();
    }

    public function test_both_password_routes_refresh_the_current_session_and_revoke_the_previous_version(): void
    {
        $user = $this->user('admin');
        $this->actingAs($user);
        $password = 'password';

        foreach (['/api/auth/change-password', '/api/profile/change-password'] as $index => $route) {
            $nextPassword = "new-password-{$index}";
            $this->postJson($route, [
                'current_password' => $password,
                'password' => $nextPassword,
                'password_confirmation' => $nextPassword,
            ])->assertOk()->assertSessionHas('account_session_version', $index + 1);
            Auth::forgetGuards();
            $this->actingAs($user->fresh())->withSession([
                Auth::guard('web')->getName() => $user->id,
                'account_session_version' => $index + 1,
            ])->getJson('/api/auth/user')->assertOk();
            $password = $nextPassword;
        }

        $this->actingAs($user->fresh())->withSession([
            Auth::guard('web')->getName() => $user->id,
            'account_session_version' => 1,
        ])->getJson('/api/auth/user')->assertUnauthorized();
        Auth::forgetGuards();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => 'password'])->assertUnprocessable();
        $this->postJson('/api/auth/login', ['email' => $user->email, 'password' => $password])->assertOk();
    }

    public function test_historical_schedule_has_a_minimal_employee_summary_after_transfer(): void
    {
        $manager = $this->user('manager');
        $store = Employee::factory()->for($manager)->create()->store;
        $employee = Employee::factory()->for($store)->create();
        $shift = Shift::factory()->for($store)->create();
        $schedule = WorkSchedule::factory()->for($employee)->for($shift)->for($store)->create(['status' => 'completed']);
        $this->actingAs($this->user('admin'))->putJson("/api/employees/{$employee->id}", [
            'store_id' => Store::factory()->create()->id,
        ])->assertOk();

        $this->actingAs($manager);
        foreach (['/api/work-schedules' => 'data.0.employee', "/api/work-schedules/{$schedule->id}" => 'data.employee'] as $url => $path) {
            $summary = $this->getJson($url)->assertOk()->json($path);
            $this->assertSame(['id', 'employee_code', 'name'], array_keys($summary));
            $this->assertSame($employee->id, $summary['id']);
        }
        $this->getJson("/api/employees/{$employee->id}")->assertForbidden();
    }

    public function test_schedule_mutations_preserve_historical_and_linked_assignments(): void
    {
        $this->actingAs($this->user('admin'));
        $employee = Employee::factory()->create();
        $shift = Shift::factory()->for($employee->store)->create();
        $data = ['employee_id' => $employee->id, 'shift_id' => $shift->id, 'work_date' => '2025-01-01'];
        $this->postJson('/api/work-schedules', [...$data, 'status' => 'completed'])->assertUnprocessable();
        $id = $this->postJson('/api/work-schedules', $data)->assertCreated()->json('data.id');
        $this->putJson("/api/work-schedules/$id", ['status' => 'attended'])->assertUnprocessable();
        $this->deleteJson("/api/work-schedules/$id")->assertOk()->assertJsonPath('data.status', 'cancelled');
        $this->assertDatabaseHas('work_schedules', ['id' => $id, 'status' => 'cancelled']);

        $linked = $this->postJson('/api/work-schedules', [...$data, 'work_date' => '2025-01-02'])->assertCreated()->json('data.id');
        Attendance::create(['employee_id' => $employee->id, 'work_schedule_id' => $linked, 'shift_id' => $shift->id]);
        $this->deleteJson("/api/work-schedules/$linked")->assertUnprocessable();
        $this->assertDatabaseHas('attendances', ['work_schedule_id' => $linked]);

        WorkSchedule::findOrFail($id)->update(['status' => 'completed']);
        $this->deleteJson("/api/work-schedules/$id")->assertUnprocessable();
        $this->putJson("/api/work-schedules/$id", ['status' => 'scheduled'])->assertUnprocessable();
        $this->assertDatabaseHas('work_schedules', ['id' => $id, 'status' => 'completed']);
    }

    public function test_soft_deleted_and_inactive_references_cannot_be_assigned(): void
    {
        $this->actingAs($this->user('admin'));
        $store = Store::factory()->create();
        $deleted = Store::factory()->create();
        $deleted->delete();
        $position = Position::factory()->create(['is_active' => false]);
        $employee = Employee::factory()->for($store)->create();

        $payload = ['name' => 'Reference check', 'code' => 'REF', 'start_time' => '08:00', 'end_time' => '12:00'];
        $this->postJson('/api/shifts', [...$payload, 'store_id' => $deleted->id])->assertJsonValidationErrors('store_id');
        $this->postJson('/api/shifts', [...$payload, 'store_id' => $store->id, 'position_id' => $position->id])
            ->assertJsonValidationErrors('position_id');
        $this->putJson("/api/employees/{$employee->id}", ['store_id' => $deleted->id])->assertJsonValidationErrors('store_id');

        $shift = Shift::factory()->create();
        $this->deleteJson("/api/stores/{$shift->store_id}")->assertBadRequest();
        $shift->store->update(['is_active' => false]);
        $other = Employee::factory()->for($shift->store)->create();
        $this->postJson('/api/work-schedules', [
            'employee_id' => $other->id, 'shift_id' => $shift->id, 'work_date' => '2025-02-01',
        ])->assertJsonValidationErrors('store_id');
    }

    public function test_activation_is_authorized_against_the_current_store(): void
    {
        $manager = $this->user('manager');
        $store = Employee::factory()->for($manager)->create()->store;
        $shift = Shift::factory()->for($store)->create(['is_active' => false, 'start_time' => '08:00:00', 'end_time' => '12:00:00']);
        $this->actingAs($manager)->postJson("/api/shifts/{$shift->id}/activate")->assertOk();
        $originalBinding = $shift->fresh();
        $this->actingAs($this->user('admin'))->putJson("/api/shifts/{$shift->id}", [
            'store_id' => Store::factory()->create()->id,
        ])->assertOk();
        $this->actingAs($manager)->postJson("/api/shifts/{$shift->id}/activate")->assertForbidden();
        $this->expectException(AuthorizationException::class);
        app(ShiftController::class)->activate($originalBinding);
    }

    public function test_calendar_returns_more_than_one_page_and_includes_overnight_carry_in(): void
    {
        $store = Store::factory()->create();
        $worker = $this->user('employee');
        $personal = Employee::factory()->for($worker)->for($store)->create();
        $shift = Shift::factory()->for($store)->create(['start_time' => '22:00:00', 'end_time' => '06:00:00']);
        WorkSchedule::factory()->for($store)->for($shift)->for($personal)->create(['work_date' => '2025-03-01']);
        foreach (Employee::factory()->count(101)->for($store)->for($personal->position)->create() as $employee) {
            WorkSchedule::factory()->for($store)->for($shift)->for($employee)->create(['work_date' => '2025-03-02']);
        }
        $query = '?calendar=1&start_date=2025-03-02&end_date=2025-03-02&store_id='.$store->id;
        $this->actingAs($this->user('admin'))->getJson('/api/work-schedules'.$query)
            ->assertOk()->assertJsonCount(102, 'data')->assertJsonPath('data.0.work_date', '2025-03-01');
        $this->actingAs($worker)->getJson('/api/work-schedules/personal'.$query)
            ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.employee_id', $personal->id);
        $this->getJson('/api/work-schedules/personal?calendar=1')->assertUnprocessable();
        $this->getJson('/api/work-schedules/personal?calendar=1&start_date=2025-03-02&end_date=2025-05-01')
            ->assertJsonValidationErrors('end_date');
    }

    private function user(string $role): User
    {
        return User::factory()->for(Role::factory()->state(['name' => ucfirst($role), 'slug' => $role]))->create();
    }
}

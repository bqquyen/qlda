<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_employee_checks_in_and_out_of_overnight_shift_with_both_flags_and_exact_duration(): void
    {
        [$user, $schedule] = $this->assignment();
        $path = "/api/attendances/schedules/{$schedule->id}";
        $this->travelTo(now()->parse('2026-12-03 22:07:12 Asia/Ho_Chi_Minh'));
        $this->actingAs($user)->getJson('/api/attendances/current')->assertOk()
            ->assertJsonPath('data.can_check_in', true);

        $this->postJson("$path/check-in")->assertOk()
            ->assertJsonPath('data.check_in_at', '2026-12-03T15:07:12+00:00')
            ->assertJsonPath('data.scheduled_end_at', '2026-12-03T23:00:00+00:00')
            ->assertJsonPath('data.late_minutes', 8)
            ->assertJsonPath('data.scheduled_work_seconds', 27000)
            ->assertJsonPath('data.actual_work_seconds', null);
        $this->postJson("$path/check-in")->assertUnprocessable();
        $this->assertSame('in_progress', $schedule->refresh()->status);

        $this->travelTo(now()->parse('2026-12-04 05:50:42 Asia/Ho_Chi_Minh'));
        $this->getJson('/api/attendances/current')->assertOk()->assertJsonPath('data.can_check_out', true)
            ->assertJsonPath('data.attendance.schedule_id', $schedule->id);
        $this->postJson("$path/check-out")->assertOk()
            ->assertJsonPath('data.check_out_at', '2026-12-03T22:50:42+00:00')
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.late_minutes', 8)
            ->assertJsonPath('data.early_leave_minutes', 10)
            ->assertJsonPath('data.actual_work_seconds', 27810);
        $this->postJson("$path/check-out")->assertUnprocessable();

        $this->assertDatabaseCount('attendances', 1);
        $this->assertDatabaseHas('work_schedules', [
            'id' => $schedule->id, 'status' => 'completed', 'check_out_time' => '05:50:42',
        ]);
        $this->getJson('/api/dashboard?date=2026-12-03')->assertOk()->assertJsonPath('data.attendance_completed', 1);
    }

    public function test_early_and_late_windows_cancelled_schedules_and_inactive_references_are_rejected(): void
    {
        [$user, $schedule] = $this->assignment();
        $path = "/api/attendances/schedules/{$schedule->id}";
        $this->travelTo(now()->parse('2026-12-03 21:29:59 Asia/Ho_Chi_Minh'));
        $this->actingAs($user)->postJson("$path/check-in")->assertUnprocessable();
        $this->postJson("$path/check-out")->assertUnprocessable();
        $this->postJson('/api/attendances/schedules/999/check-in')->assertNotFound();
        $this->getJson('/api/attendances/current')->assertOk()->assertJsonPath('data.can_check_in', false);
        $this->travelTo(now()->parse('2026-12-03 21:30:00 Asia/Ho_Chi_Minh'));
        $schedule->update(['status' => 'cancelled']);
        $this->postJson("$path/check-in")->assertUnprocessable();
        $schedule->update(['status' => 'scheduled']);
        $schedule->shift->delete();
        $this->getJson('/api/attendances/current')->assertOk()->assertJsonPath('data.can_check_in', false);
        $this->postJson("$path/check-in")->assertUnprocessable();
        $schedule->shift->restore();
        $this->travelTo(now()->parse('2026-12-04 06:00:00 Asia/Ho_Chi_Minh'));
        $this->postJson("$path/check-in")->assertUnprocessable();
        $user->employee()->update(['is_active' => false]);
        $this->actingAs($user->fresh())->postJson("$path/check-in")->assertForbidden();
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_filter_distinguishes_absence_from_missing_checkout_after_their_respective_windows(): void
    {
        [$user, $open] = $this->assignment();
        [, $absent] = $this->assignment($open->store);
        $this->travelTo(now()->parse('2026-12-03 22:00:00 Asia/Ho_Chi_Minh'));
        $this->actingAs($user)->postJson("/api/attendances/schedules/{$open->id}/check-in")->assertOk();
        $this->travelTo(now()->parse('2026-12-04 05:59:59 Asia/Ho_Chi_Minh'));
        $this->actingAs($this->user('admin'))->getJson('/api/attendances?status=absent')->assertOk()
            ->assertJsonPath('meta.total', 0);
        $this->travelTo(now()->parse('2026-12-04 06:00:00 Asia/Ho_Chi_Minh'));
        $this->getJson('/api/attendances?status=absent')->assertOk()
            ->assertJsonPath('data.0.schedule_id', $absent->id)->assertJsonPath('data.0.status', 'absent');
        $this->getJson('/api/attendances?status=checked_in')->assertOk()->assertJsonPath('data.0.schedule_id', $open->id);
        $this->travelTo(now()->parse('2026-12-04 12:00:01 Asia/Ho_Chi_Minh'));
        $this->getJson('/api/attendances?status=missing_checkout')->assertOk()
            ->assertJsonPath('data.0.schedule_id', $open->id)->assertJsonPath('data.0.check_out_at', null);
        $this->actingAs($user)->postJson("/api/attendances/schedules/{$open->id}/check-out")->assertUnprocessable();
        $this->assertNull(Attendance::sole()->check_out_at);
    }

    public function test_scope_is_based_on_the_original_schedule_store_and_strips_private_employee_data(): void
    {
        [$user, $schedule] = $this->assignment();
        [, $other] = $this->assignment();
        $manager = $this->user('manager', $schedule->store);
        $path = "/api/attendances/schedules/{$schedule->id}";
        $otherPath = "/api/attendances/schedules/{$other->id}";
        $this->travelTo(now()->parse('2026-12-03 22:00:00 Asia/Ho_Chi_Minh'));
        $this->actingAs($user)->postJson("$path/check-in", ['check_in_at' => '2026-01-01', 'employee_id' => $other->employee_id])
            ->assertUnprocessable();
        $this->postJson("$otherPath/check-in")->assertForbidden();
        $this->getJson($otherPath)->assertForbidden();
        $this->patchJson("$path/correction", $this->correction($schedule))->assertForbidden();
        $this->getJson('/api/attendances')->assertOk()->assertJsonPath('meta.total', 1);

        $user->employee()->update(['store_id' => $other->store_id]);
        $this->actingAs($manager)->getJson($path)->assertOk()
            ->assertJsonPath('data.attendance.store.id', $schedule->store_id)
            ->assertJsonMissingPath('data.attendance.employee.email')
            ->assertJsonMissingPath('data.attendance.employee.phone');
        $this->getJson($otherPath)->assertForbidden();
        $this->patchJson("$otherPath/correction", $this->correction($other))->assertForbidden();
        $this->getJson('/api/attendances?store_id='.$other->store_id)->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/attendances?search='.$user->employee->employee_code.'&sort=employee_code')->assertOk()
            ->assertJsonPath('meta.total', 1);
        $this->actingAs($this->user('admin'))->getJson('/api/attendances?per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('meta.last_page', 2);
        $this->getJson($otherPath)->assertOk();
    }

    public function test_manual_correction_requires_reason_and_revision_and_audits_the_existing_record(): void
    {
        [$user, $schedule] = $this->assignment();
        $path = "/api/attendances/schedules/{$schedule->id}";
        $this->travelTo(now()->parse('2026-12-03 22:00:00 Asia/Ho_Chi_Minh'));
        $this->actingAs($user)->postJson("$path/check-in")->assertOk();
        $this->travelTo(now()->parse('2026-12-04 08:00:00 Asia/Ho_Chi_Minh'));
        $this->actingAs($this->user('manager', $schedule->store));
        $this->patchJson("$path/correction", [...$this->correction($schedule, 1), 'reason' => ' '])->assertUnprocessable();
        $this->patchJson("$path/correction", [...$this->correction($schedule, 1), 'check_out_at' => '2026-12-03T21:00:00+07:00'])->assertUnprocessable();
        $this->patchJson("$path/correction", $this->correction($schedule))->assertConflict();
        $this->patchJson("$path/correction", $this->correction($schedule, 1))->assertOk()->assertJsonPath('data.revision', 2);
        $audit = AuditLog::sole();
        $this->assertSame('attendance.corrected', $audit->action);
        $this->assertSame('in_progress', $audit->old_values['schedule_status']);
        $this->assertNull($audit->old_values['record']['check_out_at']);
        $this->assertSame('completed', $audit->new_values['schedule_status']);
        $this->assertSame('Xác minh với quản lý ca', $audit->new_values['reason']);
        $this->assertSame(Attendance::sole()->id, $audit->record_id);
        $this->putJson("/api/work-schedules/{$schedule->id}", ['status' => 'scheduled'])->assertUnprocessable();
        $this->deleteJson("/api/work-schedules/{$schedule->id}")->assertUnprocessable();
    }

    public function test_admin_can_fill_verified_missing_punches_but_cannot_correct_cancelled_schedules(): void
    {
        [, $schedule] = $this->assignment();
        $path = "/api/attendances/schedules/{$schedule->id}/correction";
        $this->travelTo(now()->parse('2026-12-04 15:00:00 Asia/Ho_Chi_Minh'));
        $this->actingAs($this->user('admin'));
        $schedule->update(['status' => 'cancelled']);
        $this->patchJson($path, $this->correction($schedule))->assertUnprocessable();
        $schedule->update(['status' => 'scheduled']);
        $this->patchJson($path, $this->correction($schedule))->assertOk()->assertJsonPath('data.status', 'completed');
        $this->assertNull(AuditLog::sole()->old_values['record']);
    }

    public function test_checkout_cannot_precede_recorded_checkin_even_within_the_shift(): void
    {
        [$user, $schedule] = $this->assignment();
        $path = "/api/attendances/schedules/{$schedule->id}";
        $this->travelTo(now()->parse('2026-12-03 22:30:00 Asia/Ho_Chi_Minh'));
        $this->actingAs($user)->postJson("$path/check-in")->assertOk();
        $this->travelTo(now()->parse('2026-12-03 22:29:59 Asia/Ho_Chi_Minh'));
        $this->postJson("$path/check-out")->assertUnprocessable();
        $this->assertNull(Attendance::sole()->check_out_at);
    }

    public function test_archived_employee_history_stays_in_scope_but_mismatched_legacy_timestamps_are_not_exposed(): void
    {
        [$user, $schedule] = $this->assignment();
        [, $other] = $this->assignment();
        $record = Attendance::factory()->for($other->employee)->for($schedule)->for($schedule->shift)
            ->create(['check_in_at' => '2026-12-03 15:00:00']);
        $this->travelTo(now()->parse('2026-12-03 22:10:00 Asia/Ho_Chi_Minh'));
        $path = "/api/attendances/schedules/{$schedule->id}";
        $this->actingAs($user)->getJson($path)->assertOk()->assertJsonPath('data.attendance.check_in_at', null);
        $this->postJson("$path/check-in")->assertUnprocessable();
        $record->update(['employee_id' => $schedule->employee_id]);
        $schedule->employee->delete();
        $this->actingAs($this->user('manager', $schedule->store))->getJson($path)->assertOk()
            ->assertJsonPath('data.attendance.check_in_at', '2026-12-03T15:00:00+00:00');
    }

    public function test_correction_rechecks_manager_scope_after_a_concurrent_transfer(): void
    {
        [, $schedule] = $this->assignment();
        $manager = $this->user('manager', $schedule->store);
        $manager->load('employee');
        $manager->employee()->update(['store_id' => Store::factory()->create()->id]);
        $this->travelTo(now()->parse('2026-12-04 08:00:00 Asia/Ho_Chi_Minh'));

        $this->actingAs($manager)->patchJson(
            "/api/attendances/schedules/{$schedule->id}/correction",
            $this->correction($schedule),
        )->assertForbidden();
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    private function assignment(?Store $store = null): array
    {
        $store ??= Store::factory()->create();
        $user = $this->user('employee', $store);
        $shift = Shift::factory()->for($store)->create(['start_time' => '22:00:00', 'end_time' => '06:00:00', 'break_minutes' => 30]);

        return [$user, WorkSchedule::factory()->for($store)->for($user->employee)->for($shift)->create(['work_date' => '2026-12-03'])];
    }

    private function user(string $slug, ?Store $store = null): User
    {
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
        $user = User::factory()->for($role)->create();
        if ($store) {
            Employee::factory()->for($store)->for($user)->create();
        }

        return $user;
    }

    private function correction(WorkSchedule $schedule, int $revision = 0): array
    {
        return [
            'check_in_at' => '2026-12-03T22:05:00+07:00',
            'check_out_at' => '2026-12-04T05:55:00+07:00',
            'schedule_version' => app(AttendanceClock::class)->scheduleVersion($schedule->fresh()),
            'revision' => $revision,
            'reason' => 'Xác minh với quản lý ca',
        ];
    }
}

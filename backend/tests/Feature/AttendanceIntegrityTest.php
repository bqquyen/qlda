<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AttendanceIntegrityTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $worker;

    private Store $store;

    private Position $position;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::factory()->create();
        $this->position = Position::factory()->create();
        $this->admin = User::factory()->for(Role::factory()->create(['name' => 'Admin', 'slug' => 'admin']))->create();
        $this->worker = $this->worker();
    }

    public function test_adjacent_shifts_cannot_overlap_but_can_share_the_checkout_endpoint(): void
    {
        $night = $this->shift('2026-12-03');
        $day = $this->shift('2026-12-04', '06:00:00', '14:00:00');
        $this->actingAs($this->worker);
        $this->at('2026-12-03 22:00:00');
        $this->postJson($this->path($night).'/check-in')->assertOk();
        $this->at('2026-12-04 05:30:00');
        $this->postJson($this->path($day).'/check-in')->assertUnprocessable()->assertJsonValidationErrors('schedule');
        $this->assertDatabaseCount('attendances', 1);
        $this->at('2026-12-04 06:00:00');
        $this->postJson($this->path($night).'/check-out')->assertOk();
        $this->postJson($this->path($day).'/check-in')->assertOk();
        $this->at('2026-12-04 14:00:00');
        $this->postJson($this->path($day).'/check-out')->assertOk();
        $this->assertSame(57600, (int) Attendance::sum('actual_work_seconds'));
    }

    public function test_expired_open_punch_allows_new_shift_and_can_be_reconciled(): void
    {
        $night = $this->shift('2026-12-03');
        $next = $this->shift('2026-12-04', '15:00:00', '21:00:00');
        $this->actingAs($this->worker);
        $this->at('2026-12-03 22:00:00');
        $this->postJson($this->path($night).'/check-in')->assertOk();
        $this->at('2026-12-04 12:00:00');
        $this->getJson('/api/attendances/current')->assertOk()->assertJsonPath('data.can_check_out', true);
        $this->at('2026-12-04 12:00:01');
        $this->postJson($this->path($night).'/check-out')->assertUnprocessable();
        $this->at('2026-12-04 15:00:00');
        $this->postJson($this->path($next).'/check-in')->assertOk();
        $this->postJson($this->path($next).'/check-out')->assertOk();
        $this->assertNull($night->attendance()->sole()->check_out_at);
        $this->actingAs($this->admin);
        $this->patchJson($this->path($night).'/correction', $this->payload($night, '03T22:00:00', '04T06:00:00'))
            ->assertOk()->assertJsonPath('data.actual_work_seconds', 28800);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_checkout_succeeds_at_the_exact_last_second(): void
    {
        $night = $this->shift('2026-12-03');
        $this->actingAs($this->worker);
        $this->at('2026-12-03 22:00:00');
        $this->postJson($this->path($night).'/check-in')->assertOk();
        $this->at('2026-12-04 12:00:00');
        $this->postJson($this->path($night).'/check-out')->assertOk()
            ->assertJsonPath('data.actual_work_seconds', 50400);
    }

    public function test_manual_correction_checks_historical_store_overlap_and_allows_boundary(): void
    {
        $first = $this->shift('2026-12-03');
        $second = $this->shift('2026-12-04', '06:00:00', '14:00:00', Store::factory()->create());
        $this->at('2026-12-04 15:00:00');
        $this->actingAs($this->admin);
        $this->patchJson($this->path($first).'/correction', $this->payload($first, '03T22:00:00', '04T06:00:00'))->assertOk();
        $this->patchJson($this->path($second).'/correction', $this->payload($second, '04T05:59:59', '04T14:00:00'))
            ->assertUnprocessable();
        $this->patchJson($this->path($second).'/correction', $this->payload($second, '04T06:00:00', '04T14:00:00'))->assertOk();
        $this->patchJson($this->path($second).'/correction', $this->payload($second, '04T06:00:00', '04T14:00:00'))->assertOk();
        $this->assertDatabaseCount('audit_logs', 3);
    }

    public function test_stale_correction_cannot_credit_reassigned_employee_even_if_schedule_changes_back(): void
    {
        $night = $this->shift('2026-12-03');
        $other = $this->worker();
        $this->at('2026-12-04 08:00:00');
        $this->actingAs($this->admin);
        $stale = $this->payload($night, '03T22:00:00', '04T06:00:00');
        $this->putJson("/api/work-schedules/$night->id", ['employee_id' => $other->employee->id])->assertOk();
        $this->patchJson($this->path($night).'/correction', $stale)->assertConflict();
        $this->putJson("/api/work-schedules/$night->id", ['employee_id' => $this->worker->employee->id])->assertOk();
        $this->patchJson($this->path($night).'/correction', $stale)->assertConflict();
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->patchJson($this->path($night).'/correction', $this->payload($night, '03T22:00:00', '04T06:00:00'))->assertOk();
    }

    public function test_shift_store_and_date_change_invalidate_the_token(): void
    {
        $night = $this->shift('2026-12-03');
        $destination = Store::factory()->create();
        $other = $this->worker($destination);
        $otherShift = $this->shift('2026-12-02', store: $destination);
        $this->at('2026-12-06 08:00:00');
        $this->actingAs($this->admin);
        $stale = $this->payload($night, '03T22:00:00', '04T06:00:00');
        $this->putJson("/api/work-schedules/$night->id", [
            'employee_id' => $other->employee->id, 'shift_id' => $otherShift->shift_id, 'work_date' => '2026-12-04',
        ])->assertOk();
        $this->patchJson($this->path($night).'/correction', $stale)->assertConflict();
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_unreconciled_punch_blocks_transfer_and_shift_deactivation_but_not_account_deactivation(): void
    {
        $night = $this->shift('2026-12-03');
        $this->at('2026-12-03 22:00:00');
        $this->actingAs($this->worker)->postJson($this->path($night).'/check-in')->assertOk();
        $this->at('2026-12-04 13:00:00');
        $this->actingAs($this->admin);
        $employeePath = '/api/employees/'.$this->worker->employee->id;
        $destination = Store::factory()->create();
        $this->putJson($employeePath, ['store_id' => $destination->id])->assertUnprocessable();
        $this->postJson("/api/shifts/$night->shift_id/deactivate")->assertUnprocessable();
        $this->putJson($employeePath, ['is_active' => false])->assertOk();
        $this->patchJson($this->path($night).'/correction', $this->payload($night, '03T22:00:00', '04T06:00:00'))->assertOk();
        $this->assertDatabaseCount('audit_logs', 2);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'attendance.corrected', 'table_name' => 'attendances',
            'record_id' => $night->attendance()->value('id'), 'user_id' => $this->admin->id,
        ]);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'compensation.observed', 'table_name' => 'employees',
            'record_id' => $this->worker->employee->id, 'user_id' => $this->admin->id,
        ]);
        $this->putJson($employeePath, ['store_id' => $destination->id])->assertOk();
        $this->postJson("/api/shifts/$night->shift_id/deactivate")->assertOk();
    }

    public function test_invalid_legacy_times_require_reconciliation_in_resource_filters_and_dashboard(): void
    {
        $night = $this->shift('2026-12-03');
        Attendance::factory()->for($night)->for($this->worker->employee)->for($night->shift)->create([
            'check_in_at' => '2026-12-03 16:00:00', 'check_out_at' => '2026-12-03 15:00:00',
            'actual_work_seconds' => 100,
        ]);
        $this->at('2026-12-04 08:00:00');
        $this->actingAs($this->admin);
        $this->getJson('/api/attendances?status=requires_reconciliation')->assertOk()
            ->assertJsonPath('data.0.status', 'requires_reconciliation')->assertJsonPath('data.0.actual_work_seconds', null);
        $this->getJson('/api/attendances?status=completed')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/dashboard?date=2026-12-03')->assertOk()->assertJsonPath('data.attendance_completed', 0);
        $this->patchJson($this->path($night).'/correction', $this->payload($night, '03T22:00:00', '04T06:00:00'))
            ->assertOk()->assertJsonPath('data.status', 'completed');
        $this->getJson('/api/dashboard?date=2026-12-03')->assertOk()->assertJsonPath('data.attendance_completed', 1);
        $this->assertDatabaseCount('audit_logs', 1);
    }

    private function worker(?Store $store = null): User
    {
        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Nhân viên']);
        $user = User::factory()->for($role)->create();
        Employee::factory()->for($user)->for($store ?? $this->store)->for($this->position)->create();

        return $user;
    }

    private function shift(string $date, string $start = '22:00:00', string $end = '06:00:00', ?Store $store = null): WorkSchedule
    {
        $store ??= $this->store;
        $shift = Shift::factory()->for($store)->for($this->position)->create(['start_time' => $start, 'end_time' => $end]);

        return WorkSchedule::factory()->for($shift)->for($store)->for($this->worker->employee)->create(['work_date' => $date]);
    }

    private function path(WorkSchedule $schedule): string
    {
        return "/api/attendances/schedules/$schedule->id";
    }

    private function payload(WorkSchedule $schedule, string $in, string $out): array
    {
        $row = $this->getJson($this->path($schedule))->assertOk()->json('data.attendance');

        return [
            'check_in_at' => "2026-12-$in+07:00",
            'check_out_at' => "2026-12-$out+07:00",
            'reason' => 'Đối soát thử nghiệm',
            'revision' => $row['revision'],
            'schedule_version' => $row['schedule_version'],
        ];
    }

    private function at(string $date): void
    {
        $this->travelTo(now()->parse($date.' Asia/Ho_Chi_Minh'));
    }
}

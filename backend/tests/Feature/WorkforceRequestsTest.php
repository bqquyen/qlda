<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WorkforceRequestsTest extends TestCase
{
    use RefreshDatabase;

    protected Store $store;

    protected Position $position;

    protected User $admin;

    protected User $manager;

    protected User $employee;

    protected User $colleague;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->parse('2026-12-03T09:00:00+07:00'));
        $this->store = Store::factory()->create();
        $this->position = Position::factory()->create();
        $this->admin = $this->person('admin');
        $this->manager = $this->person('manager', $this->store);
        $this->employee = $this->person('employee', $this->store);
        $this->colleague = $this->person('employee', $this->store);
    }

    public function test_leave_submission_overlap_rbac_and_employee_cancellation(): void
    {
        $this->actingAs($this->employee);
        $this->postJson('/api/leave-requests', $this->leavePayload() + ['employee_id' => $this->colleague->employee->id])->assertUnprocessable();
        $this->postJson('/api/leave-requests', $this->leavePayload('2026-12-07', '2026-12-06'))->assertUnprocessable();
        $id = $this->createLeave();
        $this->postJson('/api/leave-requests', $this->leavePayload())->assertUnprocessable();
        $this->getJson('/api/leave-requests?status=pending')->assertOk()->assertJsonPath('meta.total', 1);
        $this->decision('leave-requests', $id, 'approve')->assertForbidden();
        $this->actingAs($this->colleague)->getJson("/api/leave-requests/$id")->assertForbidden();
        $this->actingAs($this->employee);
        $this->decision('leave-requests', $id, 'cancel')->assertOk()->assertJsonPath('data.request.status', 'cancelled');
        $this->decision('leave-requests', $id, 'cancel')->assertUnprocessable();
        $this->assertDatabaseCount('leave_requests', 1);
        $this->assertDatabaseHas('audit_logs', ['table_name' => 'leave_requests', 'record_id' => $id, 'action' => 'leave_requests.cancelled']);
    }

    public function test_manager_approval_cancels_overnight_overlap_and_prevents_new_assignments(): void
    {
        $night = $this->slot($this->employee, '2026-12-05', '22:00:00', '06:00:00');
        $boundary = $this->slot($this->employee, '2026-12-04', '08:00:00', '16:00:00');
        $id = $this->actingAs($this->employee)->createLeave();
        $this->actingAs($this->manager)->getJson("/api/leave-requests/$id")->assertOk()
            ->assertJsonPath('data.preview.0.id', $night->id);
        $this->decision('leave-requests', $id, 'approve')->assertOk()
            ->assertJsonPath('data.request.status', 'approved')->assertJsonPath('data.schedule_history.after.0.status', 'cancelled');
        $this->assertSame('cancelled', $night->refresh()->status);
        $this->assertSame($id, $night->cancelled_by_leave_request_id);
        $this->assertSame('scheduled', $boundary->refresh()->status);
        $this->postJson('/api/work-schedules', ['employee_id' => $this->employee->employee->id, 'shift_id' => $night->shift_id, 'work_date' => '2026-12-06'])->assertUnprocessable();
        $this->putJson("/api/work-schedules/$night->id", ['notes' => 'x'])->assertUnprocessable();
        $this->decision('leave-requests', $id, 'approve')->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 1);
    }

    public function test_leave_multistore_requires_admin_and_stale_version_prevents_partial_changes(): void
    {
        $foreign = Store::factory()->create();
        $foreignManager = $this->person('manager', $foreign);
        $local = $this->slot($this->employee, '2026-12-06');
        $outside = $this->slot($this->employee, '2026-12-07', store: $foreign);
        $id = $this->actingAs($this->employee)->createLeave();
        $this->actingAs($foreignManager)->getJson("/api/leave-requests/$id")->assertForbidden();
        $this->actingAs($this->manager)->getJson("/api/leave-requests/$id")->assertOk()->assertJsonPath('data.requires_admin', true)
            ->assertJsonCount(1, 'data.preview')->assertJsonPath('data.preview.0.id', $local->id);
        $this->decision('leave-requests', $id, 'approve')->assertForbidden();

        $this->actingAs($this->admin);
        $version = $this->version('leave-requests', $id);
        $outside->update(['status' => 'cancelled']);
        $this->decision('leave-requests', $id, 'approve', $version)->assertConflict();
        $this->assertSame('scheduled', $local->refresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->decision('leave-requests', $id, 'approve')->assertOk();
    }

    public function test_leave_with_attendance_cannot_be_approved_and_rejection_preserves_all_schedules(): void
    {
        $eligible = $this->slot($this->employee, '2026-12-06');
        $recorded = $this->slot($this->employee, '2026-12-07');
        Attendance::factory()->for($recorded)->for($recorded->employee)->for($recorded->shift)->create();
        $id = $this->actingAs($this->employee)->createLeave();
        $this->actingAs($this->admin);
        $this->decision('leave-requests', $id, 'approve')->assertUnprocessable();
        $this->assertSame('scheduled', $eligible->refresh()->status);
        $this->assertSame('scheduled', $recorded->refresh()->status);
        $this->assertDatabaseCount('audit_logs', 0);
        $this->decision('leave-requests', $id, 'reject')->assertOk()->assertJsonPath('data.request.status', 'rejected');
        $this->assertSame('scheduled', $eligible->refresh()->status);
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_exchange_requires_recipient_consent_and_swaps_slots_atomically_with_audit(): void
    {
        $first = $this->slot($this->employee, '2026-12-06', '22:00:00', '06:00:00');
        $second = $this->slot($this->colleague, '2026-12-08');
        $this->actingAs($this->employee)->getJson('/api/shift-exchange-requests/options')->assertOk()
            ->assertJsonPath('data.personal.0.id', $first->id)->assertJsonPath('data.candidates.0.id', $second->id);
        $id = $this->createExchange($first, $second);
        $outsideManager = $this->person('manager', Store::factory()->create());
        $this->actingAs($outsideManager)->getJson("/api/shift-exchange-requests/$id")->assertForbidden();
        $this->decision('shift-exchange-requests', $id, 'approve', str_repeat('0', 64))->assertForbidden();
        $this->actingAs($this->manager);
        $this->decision('shift-exchange-requests', $id, 'approve')->assertUnprocessable();
        $this->actingAs($this->employee);
        $this->decision('shift-exchange-requests', $id, 'accept')->assertForbidden();
        $this->actingAs($this->colleague);
        $this->decision('shift-exchange-requests', $id, 'accept')->assertOk()->assertJsonPath('data.request.status', 'accepted');
        $this->assertSame('2026-12-06', $first->refresh()->work_date->toDateString());

        $this->actingAs($this->manager);
        $this->decision('shift-exchange-requests', $id, 'approve')->assertOk()->assertJsonCount(2, 'data.schedule_history.after');
        $this->assertSame($second->shift_id, $first->refresh()->shift_id);
        $this->assertSame('2026-12-08', $first->work_date->toDateString());
        $this->assertSame('2026-12-06', $second->refresh()->work_date->toDateString());
        $this->assertSame($this->employee->employee->id, $first->employee_id);
        $this->assertSame(1, $first->attendance_version);
        $this->assertSame(1, $second->attendance_version);
        $this->assertDatabaseCount('audit_logs', 2);
    }

    public function test_exchange_rejects_cross_store_self_wrong_owner_and_duplicate_and_allows_recipient_decline(): void
    {
        $first = $this->slot($this->employee, '2026-12-06');
        $second = $this->slot($this->colleague, '2026-12-07');
        $mine = $this->slot($this->employee, '2026-12-09');
        $other = $this->person('employee', Store::factory()->create());
        $foreign = $this->slot($other, '2026-12-08', store: $other->employee->store);
        $this->actingAs($this->employee);
        $this->postJson('/api/shift-exchange-requests', $this->exchangePayload($first, $mine))->assertUnprocessable();
        $this->postJson('/api/shift-exchange-requests', $this->exchangePayload($first, $foreign))->assertForbidden();
        $this->postJson('/api/shift-exchange-requests', $this->exchangePayload($second, $first))->assertForbidden();
        $id = $this->createExchange($first, $second);
        $this->postJson('/api/shift-exchange-requests', $this->exchangePayload($mine, $second))->assertUnprocessable();
        $this->actingAs($other)->getJson("/api/shift-exchange-requests/$id")->assertForbidden();
        $this->actingAs($this->colleague);
        $this->decision('shift-exchange-requests', $id, 'decline')->assertOk()->assertJsonPath('data.request.status', 'declined');
        $this->assertSame('2026-12-07', $second->refresh()->work_date->toDateString());
    }

    public function test_exchange_revalidates_attendance_inactive_cancelled_started_leave_and_duplicate_dates(): void
    {
        $first = $this->slot($this->employee, '2026-12-06');
        $second = $this->slot($this->colleague, '2026-12-08');
        $this->actingAs($this->employee);
        $payload = $this->exchangePayload($first, $second);
        $second->update(['status' => 'cancelled']);
        $this->postJson('/api/shift-exchange-requests', $payload)->assertUnprocessable();
        $second->update(['status' => 'scheduled']);
        $this->colleague->employee->update(['is_active' => false]);
        $this->postJson('/api/shift-exchange-requests', $payload)->assertUnprocessable();
        $this->colleague->employee->update(['is_active' => true]);
        $attendance = Attendance::factory()->for($second)->for($second->employee)->for($second->shift)->create();
        $this->postJson('/api/shift-exchange-requests', $payload)->assertUnprocessable();
        $attendance->delete();
        $this->travelTo(now()->parse('2026-12-06T10:00:00+07:00'));
        $this->postJson('/api/shift-exchange-requests', $payload)->assertUnprocessable();
        $this->travelTo(now()->parse('2026-12-03T09:00:00+07:00'));
        $leave = LeaveRequest::factory()->for($this->employee->employee)->create(['status' => 'approved', 'start_date' => '2026-12-08', 'end_date' => '2026-12-08']);
        $this->postJson('/api/shift-exchange-requests', $payload)->assertUnprocessable();
        $leave->delete();
        $this->slot($this->employee, '2026-12-08');
        $this->postJson('/api/shift-exchange-requests', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('shift_exchange_requests', 0);
    }

    public function test_stale_consent_and_overlap_at_approval_leave_the_schedules_unchanged(): void
    {
        $first = $this->slot($this->employee, '2026-12-06');
        $second = $this->slot($this->colleague, '2026-12-08', '22:00:00', '06:00:00');
        $id = $this->actingAs($this->employee)->createExchange($first, $second);
        $this->actingAs($this->colleague);
        $version = $this->version('shift-exchange-requests', $id);
        $second->update(['work_date' => '2026-12-09']);
        $this->decision('shift-exchange-requests', $id, 'accept', $version)->assertConflict();
        $this->actingAs($this->employee);
        $this->decision('shift-exchange-requests', $id, 'cancel')->assertOk();
        $second->update(['work_date' => '2026-12-08']);
        $id = $this->createExchange($first, $second);
        $this->actingAs($this->colleague);
        $this->decision('shift-exchange-requests', $id, 'accept')->assertOk();
        $this->slot($this->employee, '2026-12-09', '05:00:00', '10:00:00');
        $this->actingAs($this->admin);
        $this->decision('shift-exchange-requests', $id, 'approve')->assertUnprocessable();
        $this->assertSame('2026-12-06', $first->refresh()->work_date->toDateString());
        $this->assertSame('2026-12-08', $second->refresh()->work_date->toDateString());
        $this->assertDatabaseHas('shift_exchange_requests', ['id' => $id, 'status' => 'accepted']);
        $this->assertDatabaseMissing('audit_logs', ['record_id' => $id, 'action' => 'shift_exchange_requests.approved']);
    }

    public function test_legacy_duplicate_leave_cannot_become_a_second_approved_request(): void
    {
        $id = $this->actingAs($this->employee)->createLeave();
        LeaveRequest::factory()->for($this->employee->employee)->create([
            'start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'status' => 'approved',
        ]);
        $this->actingAs($this->admin);
        $this->decision('leave-requests', $id, 'approve')->assertUnprocessable();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'pending']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_leave_checks_unlinked_actual_attendance_inside_the_requested_days(): void
    {
        $id = $this->actingAs($this->employee)->createLeave();
        Attendance::factory()->for($this->employee->employee)->create([
            'work_schedule_id' => null, 'check_in_at' => '2026-12-06 01:00:00', 'check_out_at' => '2026-12-06 03:00:00',
        ]);
        $this->actingAs($this->admin);
        $this->decision('leave-requests', $id, 'approve')->assertUnprocessable();
        $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => 'pending']);
        $this->assertDatabaseCount('audit_logs', 0);
    }

    public function test_exchange_candidates_exclude_incompatible_target_dates(): void
    {
        $own = $this->slot($this->employee, '2026-12-06');
        $candidate = $this->slot($this->colleague, '2026-12-08');
        $this->actingAs($this->employee);
        $url = '/api/shift-exchange-requests/options?source_schedule_id='.$own->id;
        $this->getJson($url)->assertOk()->assertJsonPath('data.candidates.0.id', $candidate->id);
        $this->slot($this->employee, '2026-12-08');
        $this->getJson($url)->assertOk()->assertJsonCount(0, 'data.candidates');
    }

    public function test_early_check_in_and_leave_approval_in_both_orders(): void
    {
        config(['attendance.check_in_lead_minutes' => 30]);
        foreach ([true, false] as $approvalFirst) {
            $employee = $this->person('employee', $this->store);
            $schedule = $this->slot($employee, '2026-12-07', '00:10:00', '08:00:00');
            $this->travelTo(now()->parse('2026-12-06T23:50:00+07:00'));
            $id = $this->actingAs($employee)->postJson('/api/leave-requests', $this->leavePayload('2026-12-06', '2026-12-06'))->assertCreated()->json('data.id');
            $punch = "/api/attendances/schedules/$schedule->id/check-in";
            if ($approvalFirst) {
                $this->actingAs($this->admin)->decision('leave-requests', $id, 'approve')->assertOk();
                $this->actingAs($employee)->postJson($punch)->assertUnprocessable()
                    ->assertJsonPath('errors.schedule.0', 'Giờ chấm công trùng với thời gian nghỉ phép đã duyệt.');
                $this->assertDatabaseMissing('attendances', ['work_schedule_id' => $schedule->id]);
                self::assertSame('scheduled', $schedule->refresh()->status);
                $this->travelTo(now()->parse('2026-12-07T00:00:00+07:00'));
                $this->postJson($punch)->assertOk();
            } else {
                $this->postJson($punch)->assertOk();
                $this->actingAs($this->admin)->decision('leave-requests', $id, 'approve')->assertUnprocessable();
            }
            $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => $approvalFirst ? 'approved' : 'pending']);
            $this->assertDatabaseHas('attendances', ['work_schedule_id' => $schedule->id,
                'check_in_at' => $approvalFirst ? '2026-12-06 17:00:00' : '2026-12-06 16:50:00']);
            self::assertSame($approvalFirst ? 1 : 0, AuditLog::where('action', 'leave_requests.approved')->where('record_id', $id)->count());
        }
    }

    public function test_late_checkout_is_preserved_and_requires_reconciliation_if_leave_won(): void
    {
        config(['attendance.check_out_grace_minutes' => 360]);
        foreach (['approval first', 'checkout first', 'endpoint'] as $order) {
            $employee = $this->person('employee', $this->store);
            $schedule = $this->slot($employee, '2026-12-05', '16:00:00', '00:00:00');
            $path = "/api/attendances/schedules/$schedule->id";
            $this->travelTo(now()->parse('2026-12-05T16:00:00+07:00'));
            $id = $this->actingAs($employee)->postJson('/api/leave-requests', $this->leavePayload('2026-12-06', '2026-12-06'))->assertCreated()->json('data.id');
            $this->postJson($path.'/check-in')->assertOk();
            if ($order !== 'checkout first') {
                $this->actingAs($this->admin)->decision('leave-requests', $id, 'approve')->assertOk();
            }
            $this->travelTo(now()->parse($order === 'endpoint' ? '2026-12-06T00:00:00+07:00' : '2026-12-06T00:15:00+07:00'));
            $conflict = $order === 'approval first';
            $this->actingAs($employee)->postJson($path.'/check-out')->assertOk()
                ->assertJsonPath('data.payroll_eligible', ! $conflict)
                ->assertJsonPath('data.reconciliation_reason', $conflict ? 'approved_leave_overlap' : null);
            if ($order === 'checkout first') {
                $this->actingAs($this->admin)->decision('leave-requests', $id, 'approve')->assertUnprocessable();
            }
            self::assertSame('completed', $schedule->refresh()->status);
            $this->assertDatabaseHas('attendances', ['work_schedule_id' => $schedule->id,
                'check_out_at' => $order === 'endpoint' ? '2026-12-05 17:00:00' : '2026-12-05 17:15:00']);
            $this->assertDatabaseHas('leave_requests', ['id' => $id, 'status' => $order === 'checkout first' ? 'pending' : 'approved']);
            self::assertSame(! $conflict, app(AttendanceClock::class)->applyPayrollEligibility(Attendance::where('work_schedule_id', $schedule->id))->exists());
        }
    }

    public function test_legacy_leave_conflict_is_scoped_and_only_a_valid_audited_correction_restores_eligibility(): void
    {
        $hidden = Store::factory()->create(['name' => 'Private leave store']);
        $schedule = $this->slot($this->employee, '2026-12-05', '22:00:00', '00:00:00');
        $schedule->update(['status' => 'completed']);
        $record = Attendance::factory()->for($schedule)->for($schedule->employee)->for($schedule->shift)->create([
            'check_in_at' => '2026-12-05 15:00:00', 'check_out_at' => '2026-12-05 17:15:00',
            'status' => 'completed', 'actual_work_seconds' => 8100,
        ]);
        $leave = LeaveRequest::factory()->for($schedule->employee)->for($hidden)->create([
            'start_date' => '2026-12-06', 'end_date' => '2026-12-08', 'status' => 'approved', 'reason' => 'Private leave reason',
        ]);
        $this->travelTo(now()->parse('2026-12-09T09:00:00+07:00'));
        $base = '/api/attendances?start_date=2026-12-05&end_date=2026-12-05';
        $this->actingAs($this->manager)->getJson($base.'&status=requires_reconciliation')->assertOk()
            ->assertJsonPath('data.0.reconciliation_reason', 'approved_leave_overlap')->assertJsonPath('data.0.actual_work_seconds', null)
            ->assertJsonPath('data.0.payroll_eligible', false)->assertDontSee('Private leave');
        $this->getJson("/api/leave-requests/$leave->id")->assertForbidden();
        $this->getJson($base.'&status=completed')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/dashboard?date=2026-12-05')->assertOk()->assertJsonPath('data.attendance_completed', 0);
        $this->actingAs($this->employee)->getJson($base)->assertOk()->assertJsonPath('data.0.status', 'requires_reconciliation');
        $path = "/api/attendances/schedules/$schedule->id";
        $detail = $this->actingAs($this->admin)->getJson($path)->assertOk()->json('data.attendance');
        $correction = [
            'schedule_version' => $detail['schedule_version'], 'revision' => $detail['revision'],
            'check_in_at' => '2026-12-05T22:00:00+07:00', 'reason' => 'Đối chiếu sổ giao ca',
        ];
        $this->patchJson($path.'/correction', $correction + ['check_out_at' => '2026-12-06T00:10:00+07:00'])->assertUnprocessable();
        $this->assertDatabaseCount('audit_logs', 0);
        $updated = $this->patchJson($path.'/correction', $correction + ['check_out_at' => '2026-12-06T00:00:00+07:00'])
            ->assertOk()->assertJsonPath('data.payroll_eligible', true)->assertJsonPath('data.actual_work_seconds', 7200)->json('data');
        $this->patchJson($path.'/correction', array_replace($correction, ['revision' => $updated['revision'],
            'schedule_version' => $updated['schedule_version'], 'check_out_at' => '2026-12-06T00:01:00+07:00']))->assertUnprocessable();
        $this->assertDatabaseHas('audit_logs', ['action' => 'attendance.corrected', 'record_id' => $record->id]);
        $this->assertDatabaseCount('audit_logs', 1);
        self::assertSame('approved', $leave->refresh()->status);
        $this->getJson('/api/dashboard?date=2026-12-05')->assertOk()->assertJsonPath('data.attendance_completed', 1);
    }

    public function test_only_approved_leave_blocks_punches_during_multiday_leave(): void
    {
        foreach (['pending', 'rejected', 'cancelled', 'approved'] as $status) {
            $employee = $this->person('employee', $this->store);
            $schedule = $this->slot($employee, '2026-12-07', '22:00:00', '06:00:00');
            LeaveRequest::factory()->for($employee->employee)->create([
                'status' => $status, 'start_date' => '2026-12-06', 'end_date' => '2026-12-08',
            ]);
            $this->travelTo(now()->parse('2026-12-07T22:00:00+07:00'));
            $this->actingAs($employee)->postJson("/api/attendances/schedules/$schedule->id/check-in")
                ->assertStatus($status === 'approved' ? 422 : 200);
        }
    }

    public function test_identical_exchange_is_rejected_and_distinct_same_day_slots_can_swap(): void
    {
        $left = $this->slot($this->employee, '2026-12-07');
        $right = $this->slot($this->colleague, '2026-12-07', '10:00:00', '18:00:00');
        $distinct = $right->shift_id;
        $right->update(['shift_id' => $left->shift_id]);
        $this->actingAs($this->employee)->postJson('/api/shift-exchange-requests', $this->exchangePayload($left, $right))->assertUnprocessable();
        $this->assertDatabaseCount('shift_exchange_requests', 0);
        $this->assertDatabaseCount('audit_logs', 0);
        $right->update(['shift_id' => $distinct]);
        $id = $this->createExchange($left, $right);
        $this->actingAs($this->colleague)->decision('shift-exchange-requests', $id, 'accept')->assertOk();
        $this->actingAs($this->admin)->decision('shift-exchange-requests', $id, 'approve')->assertOk();
        self::assertSame($left->shift_id, $right->refresh()->shift_id);
        self::assertSame($distinct, $left->refresh()->shift_id);
        self::assertSame('2026-12-07', $left->work_date->toDateString());
        self::assertSame('2026-12-07', $right->work_date->toDateString());
        $this->assertDatabaseHas('audit_logs', ['action' => 'shift_exchange_requests.approved', 'record_id' => $id]);
    }

    protected function person(string $slug, ?Store $store = null): User
    {
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => ucfirst($slug)]);
        $user = User::factory()->for($role)->create();
        if ($store) {
            Employee::factory()->for($user)->for($store)->for($this->position)->create();
        }

        return $user;
    }

    protected function slot(User $user, string $date, string $start = '08:00:00', string $end = '16:00:00', ?Store $store = null): WorkSchedule
    {
        $store ??= $user->employee->store;
        $shift = Shift::factory()->for($store)->for($this->position)->create(['code' => 'WF'.uniqid(), 'start_time' => $start, 'end_time' => $end]);

        return WorkSchedule::factory()->for($user->employee)->for($store)->for($shift)->create(['work_date' => $date]);
    }

    protected function leavePayload(string $start = '2026-12-06', string $end = '2026-12-07'): array
    {
        return ['leave_type' => 'personal', 'start_date' => $start, 'end_date' => $end, 'reason' => 'Việc gia đình'];
    }

    protected function createLeave(): int
    {
        return $this->postJson('/api/leave-requests', $this->leavePayload())->assertCreated()->json('data.id');
    }

    protected function exchangePayload(WorkSchedule $first, WorkSchedule $second): array
    {
        return ['work_schedule_id' => $first->id, 'target_schedule_id' => $second->id, 'reason' => 'Thỏa thuận đổi ca'];
    }

    protected function createExchange(WorkSchedule $first, WorkSchedule $second): int
    {
        return $this->postJson('/api/shift-exchange-requests', $this->exchangePayload($first, $second))->assertCreated()->json('data.id');
    }

    protected function version(string $path, int $id): string
    {
        return $this->getJson("/api/$path/$id")->assertOk()->json('data.version');
    }

    protected function decision(string $path, int $id, string $action, ?string $version = null)
    {
        return $this->patchJson("/api/$path/$id/decision", [
            'action' => $action, 'version' => $version ?? $this->version($path, $id), 'reason' => 'Đã kiểm tra',
        ]);
    }
}

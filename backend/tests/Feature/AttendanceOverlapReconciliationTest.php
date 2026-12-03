<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Services\AttendanceClock;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceOverlapReconciliationTest extends TestCase
{
    use RefreshDatabase;

    private Store $store;

    private Position $position;

    private Employee $worker;

    private User $admin;

    protected function beforeRefreshingDatabase(): void
    {
        $driver = DB::getDriverName();
        $database = DB::connection()->getDatabaseName();
        self::assertTrue(
            ($driver === 'sqlite' && $database === ':memory:')
            || ($driver === 'mysql' && $database === 'qlda_phase4b2_test' && getenv('ATTENDANCE_MYSQL_OVERLAP') === '1'),
            'Use an in-memory or explicitly enabled disposable database.',
        );
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::factory()->create();
        $this->position = Position::factory()->create();
        $this->worker = $this->employee($this->store);
        $this->admin = User::factory()->for(Role::factory()->create(['slug' => 'admin', 'name' => 'Admin']))->create();
        $this->travelTo(now()->parse('2026-12-10T15:00:00+07:00'));
    }

    public function test_reported_overlap_is_excluded_from_both_dates_totals_and_payroll_until_audited_correction(): void
    {
        $night = $this->record($this->worker, $this->store, '07', '07 15:00:00', '08 05:00:00');
        $day = $this->record($this->worker, $this->store, '08', '07 22:30:00', '08 07:00:00', '06:00:00', '14:00:00');
        self::assertSame(81000, (int) Attendance::sum('actual_work_seconds'));

        $this->actingAs($this->admin);
        $base = '/api/attendances?start_date=2026-12-07&end_date=2026-12-08';
        $this->getJson($base.'&status=completed')->assertOk()->assertJsonPath('meta.total', 0);
        $response = $this->getJson($base.'&status=requires_reconciliation')->assertOk()->assertJsonCount(2, 'data');
        self::assertEqualsCanonicalizing([$night->id, $day->id], array_column($response->json('data'), 'id'));
        foreach ($response->json('data') as $row) {
            self::assertSame('overlapping_intervals', $row['reconciliation_reason']);
            self::assertFalse($row['payroll_eligible']);
            self::assertNull($row['actual_work_seconds']);
            self::assertNotNull($row['check_in_at']);
            self::assertNotNull($row['check_out_at']);
        }
        $this->getJson('/api/dashboard?date=2026-12-07')->assertOk()->assertJsonPath('data.attendance_completed', 0);
        $this->getJson('/api/dashboard?date=2026-12-08')->assertOk()->assertJsonPath('data.attendance_completed', 0);
        self::assertSame(0, app(AttendanceClock::class)->applyPayrollEligibility(Attendance::query())->count());

        $path = '/api/attendances/schedules/'.$night->work_schedule_id;
        $previous = $this->getJson($path)->assertOk()->assertJsonPath('data.can_correct', true)->json('data.attendance');
        $this->patchJson($path.'/correction', [
            'schedule_version' => $previous['schedule_version'], 'revision' => $previous['revision'],
            'check_in_at' => '2026-12-07T22:00:00+07:00', 'check_out_at' => '2026-12-08T05:30:00+07:00',
            'reason' => 'Đối chiếu sổ giao ca',
        ])->assertOk()->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.actual_work_seconds', 27000)->assertJsonPath('data.payroll_eligible', true);
        $this->getJson($base.'&status=completed')->assertOk()->assertJsonPath('meta.total', 2);
        $this->getJson($base.'&status=requires_reconciliation')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/dashboard?date=2026-12-07')->assertOk()->assertJsonPath('data.attendance_completed', 1);
        $this->getJson('/api/dashboard?date=2026-12-08')->assertOk()->assertJsonPath('data.attendance_completed', 1);
        self::assertSame(57600, (int) app(AttendanceClock::class)->applyPayrollEligibility(Attendance::query())->sum('actual_work_seconds'));
        $audit = AuditLog::sole();
        self::assertSame('attendance.corrected', $audit->action);
        self::assertSame($night->id, $audit->record_id);
        self::assertSame('Đối chiếu sổ giao ca', $audit->new_values['reason']);
    }

    public function test_overlap_is_detected_outside_the_selected_date_store_and_manager_visibility(): void
    {
        $hidden = Store::factory()->create(['name' => 'Cửa hàng ngoài phạm vi']);
        $night = $this->record($this->worker, $this->store, '07', '07 15:00:00', '08 05:00:00');
        $other = $this->record($this->worker, $hidden, '08', '07 22:30:00', '08 07:00:00');
        $manager = User::factory()->for(Role::factory()->create(['slug' => 'manager', 'name' => 'Manager']))->create();
        Employee::factory()->for($manager)->for($this->store)->for($this->position)->create();

        $this->actingAs($manager);
        $base = '/api/attendances?start_date=2026-12-07&end_date=2026-12-07&per_page=1&store_id='.$this->store->id;
        $row = $this->getJson($base.'&status=requires_reconciliation')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $night->id)->assertDontSee('Cửa hàng ngoài phạm vi')->json('data.0');
        self::assertSame('overlapping_intervals', $row['reconciliation_reason']);
        self::assertFalse($row['payroll_eligible']);
        self::assertSame($this->store->id, $row['store']['id']);
        $this->getJson($base.'&status=completed')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/attendances/schedules/'.$other->work_schedule_id)->assertForbidden();
        $this->getJson('/api/dashboard?date=2026-12-07')->assertOk()->assertJsonPath('data.attendance_completed', 0);
    }

    public function test_transitive_overlaps_flag_every_member_but_skip_other_employees_and_empty_intervals(): void
    {
        $first = $this->record($this->worker, $this->store, '06', '07 15:00:00', '07 17:00:00');
        $bridge = $this->record($this->worker, $this->store, '07', '07 16:00:00', '07 18:30:00');
        $last = $this->record($this->worker, $this->store, '08', '07 18:00:00', '07 19:00:00');
        $boundary = $this->record($this->worker, $this->store, '09', '07 19:00:00', '07 20:00:00');
        $zero = $this->record($this->worker, $this->store, '10', '07 16:30:00', '07 16:30:00');
        $unrelated = $this->record($this->employee($this->store), $this->store, '07', '07 15:00:00', '07 19:00:00');
        $this->actingAs($this->admin);
        $base = '/api/attendances?start_date=2026-12-06&end_date=2026-12-10';
        $flagged = $this->getJson($base.'&status=requires_reconciliation')->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        self::assertEqualsCanonicalizing([$first->id, $bridge->id, $last->id], array_column($flagged, 'id'));
        $completed = $this->getJson($base.'&status=completed')->assertOk()->assertJsonPath('meta.total', 3)->json('data');
        self::assertEqualsCanonicalizing([$boundary->id, $zero->id, $unrelated->id], array_column($completed, 'id'));
    }

    public function test_invalid_open_and_unlinked_legacy_rows_keep_their_existing_treatment(): void
    {
        $valid = $this->record($this->worker, $this->store, '06', '07 15:00:00', '07 16:00:00');
        $invalid = $this->record($this->worker, $this->store, '07', '07 16:00:00', '07 15:00:00');
        $open = $this->record($this->worker, $this->store, '08', '07 15:30:00', null);
        $orphan = Attendance::factory()->for($this->worker)->for($open->shift)->create([
            'work_schedule_id' => null, 'check_in_at' => '2026-12-07 18:00:00', 'check_out_at' => '2026-12-07 19:00:00',
        ]);
        $linked = $this->record($this->worker, $this->store, '09', '07 18:30:00', '07 20:00:00');

        $this->actingAs($this->admin);
        $base = '/api/attendances?start_date=2026-12-06&end_date=2026-12-10';
        $this->getJson($base.'&status=completed')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $valid->id);
        $this->getJson($base.'&status=missing_checkout')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.id', $open->id)->assertJsonPath('data.0.actual_work_seconds', null);
        $this->getJson('/api/attendances/schedules/'.$invalid->work_schedule_id)->assertOk()
            ->assertJsonPath('data.attendance.reconciliation_reason', 'invalid_timestamps');
        $this->getJson('/api/attendances/schedules/'.$linked->work_schedule_id)->assertOk()
            ->assertJsonPath('data.attendance.reconciliation_reason', 'overlapping_intervals');
        $this->getJson($base)->assertOk()->assertJsonPath('meta.total', 4);
        self::assertSame([$valid->id], app(AttendanceClock::class)->applyPayrollEligibility(Attendance::query())->pluck('id')->all());
        $this->assertDatabaseHas('attendances', ['id' => $orphan->id, 'work_schedule_id' => null]);
    }

    private function employee(Store $store): Employee
    {
        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Nhân viên']);
        $user = User::factory()->for($role)->create();

        return Employee::factory()->for($user)->for($store)->for($this->position)->create();
    }

    private function record(Employee $employee, Store $store, string $date, string $in, ?string $out, string $shiftStart = '22:00:00', string $shiftEnd = '06:00:00'): Attendance
    {
        $shift = Shift::factory()->for($store)->for($this->position)->create([
            'code' => 'OV'.uniqid(), 'start_time' => $shiftStart, 'end_time' => $shiftEnd,
        ]);
        $schedule = WorkSchedule::factory()->for($employee)->for($shift)->for($store)->create([
            'work_date' => '2026-12-'.$date, 'status' => $out ? 'completed' : 'in_progress',
        ]);
        $start = '2026-12-'.$in;
        $end = $out === null ? null : '2026-12-'.$out;
        $seconds = $end === null ? null : max(0, strtotime($end) - strtotime($start));

        return Attendance::factory()->for($employee)->for($shift)->for($schedule)->create([
            'check_in_at' => $start, 'check_out_at' => $end,
            'actual_work_seconds' => $seconds, 'status' => $end ? 'completed' : 'checked_in',
        ]);
    }
}

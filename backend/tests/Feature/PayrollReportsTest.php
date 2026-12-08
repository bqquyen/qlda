<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payroll;
use App\Models\PayrollPeriod;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayrollReportsTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $worker;

    private Store $store;

    private Store $otherStore;

    private PayrollPeriod $period;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->parse('2027-01-02T12:00:00+07:00'));
        $this->store = Store::factory()->create();
        $this->otherStore = Store::factory()->create();
        $this->admin = $this->person('admin');
        $this->worker = $this->person('employee', $this->store);
        $this->period = PayrollPeriod::create([
            'name' => 'December', 'start_date' => '2026-12-01', 'end_date' => '2026-12-31', 'status' => 'open',
        ]);
        $this->actingAs($this->admin);
    }

    public function test_hourly_sums_exact_seconds_before_rounding_and_keeps_full_overnight_duration(): void
    {
        $this->verifyHourlyHistory($this->worker->employee, 600);
        $first = $this->record('2026-12-30', '2026-12-30 01:00:00', '2026-12-30 01:00:01', ['scheduled_break_minutes' => 30]);
        $night = $this->record('2026-12-31', '2026-12-31 16:59:59', '2026-12-31 17:00:01', ['overtime_minutes' => 120]);
        $this->leave('2026-12-29');
        $draft = $this->draft(['period_rate' => 600])->assertCreated()
            ->assertJsonPath('data.actual_work_seconds', 3)->assertJsonPath('data.total_salary', '1')
            ->assertJsonPath('data.overtime_pay', '0')->json('data');
        $this->transition($draft)->assertOk();
        $this->assertDatabaseHas('payroll_attendance_allocations', ['attendance_id' => $first->id, 'payroll_id' => $draft['id']]);
        $this->assertDatabaseHas('payroll_attendance_allocations', ['attendance_id' => $night->id, 'payroll_id' => $draft['id']]);
        $this->assertDatabaseHas('payrolls', ['id' => $draft['id'], 'hourly_rate' => 600, 'total_salary' => 1]);

        $this->travelTo(now()->parse('2027-02-02T12:00:00+07:00'));
        $january = $this->postJson('/api/payroll-periods', ['name' => 'January', 'start_date' => '2027-01-01', 'end_date' => '2027-01-31'])
            ->assertCreated()->json('data.id');
        $this->postJson('/api/payroll-periods', ['name' => 'Overlap', 'start_date' => '2027-01-31', 'end_date' => '2027-02-02'])
            ->assertUnprocessable();
        $januaryDraft = $this->draft(['payroll_period_id' => $january, 'period_rate' => 600])->assertCreated()
            ->assertJsonPath('data.actual_work_seconds', 0)->json('data');
        $night->workSchedule->update(['work_date' => '2027-01-01']);
        $this->transition($januaryDraft)->assertConflict();
        $januaryDraft = $this->draft(['payroll_period_id' => $january, 'period_rate' => 600])->assertOk()
            ->assertJsonPath('data.actual_work_seconds', 2)->json('data');
        $this->transition($januaryDraft)->assertUnprocessable();
        $this->assertDatabaseCount('payroll_attendance_allocations', 2);
    }

    public function test_missing_rate_zero_rate_and_valid_zero_hour_are_distinct(): void
    {
        $this->travelTo(now()->parse('2026-10-01T00:00:00+07:00'));
        $this->patchJson('/api/employees/'.$this->worker->employee->id, ['pay_basis' => 'hourly'])->assertOk();
        $this->travelTo(now()->parse('2027-01-02T12:00:00+07:00'));
        $this->record('2026-12-06', '2026-12-06 01:00:00', '2026-12-06 02:00:00');
        $draft = $this->draft(['period_rate' => null, 'compensation_reason' => null])->assertCreated()
            ->assertJsonPath('data.reconciliation_count', 1)->assertJsonPath('data.zero_rate', false)->json('data');
        $this->transition($draft)->assertUnprocessable();
        $this->draft(['period_rate' => -1])->assertUnprocessable();
        $this->draft(['period_rate' => 0, 'compensation_reason' => null])->assertUnprocessable();
        $this->verifyHourlyHistory($this->worker->employee, 0);
        $zero = $this->draft(['period_rate' => 0])->assertOk()
            ->assertJsonPath('data.zero_rate', true)->assertJsonPath('data.hourly_rate', '0')
            ->assertJsonPath('data.actual_work_seconds', 3600)->json('data');
        $this->transition($zero)->assertOk()->assertJsonPath('data.total_salary', '0');
        $this->assertDatabaseHas('payrolls', ['id' => $zero['id'], 'status' => 'confirmed', 'hourly_rate' => 0]);

        $second = $this->person('employee', $this->store);
        $separatePosition = Position::factory()->create();
        $second->employee->update(['position_id' => $separatePosition->id]);
        $this->verifyHourlyHistory($second->employee, 20000);
        $valid = $this->draft(['employee_id' => $second->employee->id])->assertCreated()
            ->assertJsonPath('data.reconciliation_count', 0)->assertJsonPath('data.zero_rate', false)
            ->assertJsonPath('data.actual_work_seconds', 0)->json('data');
        $this->transition($valid)->assertOk()->assertJsonPath('data.total_salary', '0');
    }

    public function test_fixed_monthly_ignores_hours_and_leave_and_manual_adjustment_is_audited(): void
    {
        $this->verifyFixedHistory(4300000);
        $this->leave('2026-12-20');
        $this->record('2026-12-19', '2026-12-19 01:00:00', '2026-12-19 02:30:00', ['overtime_minutes' => 900]);
        $payload = ['pay_basis' => 'fixed', 'period_rate' => 4300000, 'allowances' => 5000, 'deductions' => 1000];
        $this->draft($payload)->assertUnprocessable();
        $draft = $this->draft($payload + ['adjustment_reason' => 'Khoản điều chỉnh đã được duyệt'])->assertCreated()
            ->assertJsonPath('data.actual_work_seconds', 5400)->assertJsonPath('data.total_salary', '4304000')->json('data');
        $this->transition($draft)->assertOk();
        $confirmed = Payroll::findOrFail($draft['id']);
        self::assertSame('4300000', $confirmed->calculation_inputs['period_rate']);
        self::assertSame('Khoản điều chỉnh đã được duyệt', $confirmed->calculation_inputs['adjustment_reason']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payrolls.confirmed', 'record_id' => $confirmed->id, 'user_id' => $this->admin->id]);
    }

    #[DataProvider('manualFixedCases')]
    public function test_fixed_compensation_needs_explicit_review_for_partial_month_or_employment(string $case): void
    {
        $this->verifyFixedHistory(4000000);
        if ($case === 'short_period') {
            $this->period->update(['end_date' => '2026-12-20']);
        } else {
            $this->travelTo(now()->parse('2026-12-15T08:00:00+07:00'));
            $this->patchJson('/api/employees/'.$this->worker->employee->id,
                $case === 'join' ? ['hire_date' => '2026-12-15'] : ['is_active' => false])->assertOk();
            $this->travelTo(now()->parse('2027-01-02T12:00:00+07:00'));
        }

        $draft = $this->draft(['pay_basis' => 'fixed', 'period_rate' => 4000000])->assertCreated()
            ->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->transition($draft)->assertUnprocessable();
        $reviewed = $this->draft(['pay_basis' => 'fixed', 'period_rate' => null, 'manual_fixed_amount' => 2100000])
            ->assertOk()->assertJsonPath('data.total_salary', '2100000')->json('data');
        $this->transition($reviewed)->assertOk();
        self::assertSame('2100000', Payroll::findOrFail($draft['id'])->calculation_inputs['manual_fixed_amount']);
    }

    public static function manualFixedCases(): array
    {
        return [['short_period'], ['join'], ['left']];
    }

    public function test_known_fixed_rate_or_basis_change_requires_an_audited_manual_amount(): void
    {
        $this->verifyFixedHistory(4000000);
        $first = $this->draft(['pay_basis' => 'fixed', 'period_rate' => 4000000])->assertCreated()->json('data');
        $this->worker->employee->position->update(['base_salary' => 5000000]);
        $this->transition($first)->assertConflict();
        $changed = $this->draft(['pay_basis' => 'fixed', 'period_rate' => 5000000])->assertOk()
            ->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->transition($changed)->assertUnprocessable();
        $reviewed = $this->draft(['pay_basis' => 'fixed', 'period_rate' => null, 'manual_fixed_amount' => 4500000])->assertOk()
            ->assertJsonPath('data.reconciliation_count', 0)->json('data');
        $this->transition($reviewed)->assertOk()->assertJsonPath('data.total_salary', '4500000');
        self::assertTrue(Payroll::findOrFail($first['id'])->calculation_inputs['compensation_change_seen']);
    }

    public function test_legacy_overlapping_period_cannot_confirm_even_without_allocated_attendance(): void
    {
        $this->verifyHourlyHistory($this->worker->employee, 20000);
        $confirmed = $this->draft()->assertCreated()->json('data');
        $this->transition($confirmed)->assertOk();
        $legacy = PayrollPeriod::create([
            'name' => 'Imported overlapping period', 'start_date' => '2026-12-31', 'end_date' => '2027-01-06', 'status' => 'open',
        ]);
        $this->travelTo(now()->parse('2027-01-08T12:00:00+07:00'));
        $overlap = $this->draft(['payroll_period_id' => $legacy->id])->assertCreated()->json('data');
        $this->transition($overlap)->assertUnprocessable();
        $this->assertDatabaseHas('payrolls', ['id' => $overlap['id'], 'status' => 'draft']);
        $this->assertDatabaseMissing('audit_logs', ['record_id' => $overlap['id'], 'action' => 'payrolls.confirmed']);
    }

    #[DataProvider('reconciliationCases')]
    public function test_unresolved_attendance_blocks_confirmation_instead_of_finalizing_zero_hours(string $reason): void
    {
        $this->verifyHourlyHistory($this->worker->employee, 20000);
        $in = '2026-12-31 15:00:00';
        $out = '2026-12-31 23:00:00';
        $attendance = $this->record('2026-12-31', $in, match ($reason) {
            'missing_checkout' => null,
            'invalid_timestamps' => '2026-12-31 14:00:00',
            default => $out,
        });

        if ($reason === 'approved_leave_overlap') {
            $this->leave('2027-01-01');
        }
        if ($reason === 'overlapping_intervals') {
            $this->record('2027-01-01', '2026-12-31 22:00:00', '2027-01-01 01:00:00', store: $this->otherStore);
        }
        if ($reason === 'unlinked_attendance') {
            $attendance->update(['work_schedule_id' => null]);
        }

        $draft = $this->draft()->assertCreated()->assertJsonPath('data.actual_work_seconds', 0)
            ->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.calculation_inputs.issues.0.reason', $reason);
        $this->transition($draft)->assertUnprocessable();
        $this->assertDatabaseHas('payrolls', ['id' => $draft['id'], 'status' => 'draft']);
        $this->assertDatabaseMissing('audit_logs', ['record_id' => $draft['id'], 'action' => 'payrolls.confirmed']);
        $this->assertDatabaseCount('payroll_attendance_allocations', 0);
    }

    public static function reconciliationCases(): array
    {
        return array_map(fn ($reason) => [$reason], [
            'missing_checkout', 'invalid_timestamps', 'overlapping_intervals', 'approved_leave_overlap', 'unlinked_attendance',
        ]);
    }

    public function test_duration_preserving_corrections_rate_changes_and_transfers_stale_a_draft_and_leave_history_intact(): void
    {
        $this->verifyHourlyHistory($this->worker->employee, 20000);
        $record = $this->record('2026-12-10', '2026-12-10 01:00:00', '2026-12-10 02:00:00');
        $draft = $this->draft()->assertCreated()->json('data');
        $record->update(['check_in_at' => '2026-12-10 01:15:00', 'check_out_at' => '2026-12-10 02:15:00', 'revision' => 3]);
        $this->transition($draft)->assertConflict();
        $revised = $this->draft()->assertOk()->json('data');
        $this->transition($draft)->assertConflict();
        $this->worker->employee->position->update(['hourly_rate' => 33333]);
        $this->transition($revised)->assertConflict();
        $revised = $this->draft()->assertOk()->json('data');
        $this->worker->employee->update(['store_id' => $this->otherStore->id]);
        $this->transition($revised)->assertConflict();
        $revised = $this->draft()->assertOk()->json('data');
        $this->transition($revised)->assertOk()->assertJsonPath('data.total_salary', '20000');
        $this->leave('2026-12-10');
        $this->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.source_changed', true)
            ->assertJsonPath('data.calculation_inputs.attendance.0.revision', 3)
            ->assertJsonPath('data.calculation_inputs.attendance.0.seconds', 3600)
            ->assertJsonPath('data.store_id', $this->store->id)->assertJsonPath('data.total_salary', '20000');
        $this->draft()->assertUnprocessable();
        $this->assertDatabaseHas('payrolls', ['id' => $draft['id'], 'status' => 'confirmed', 'total_salary' => 20000]);
    }

    public function test_authorization_state_transitions_and_financial_reports_use_historical_store(): void
    {
        $manager = $this->person('manager', $this->store);
        $otherManager = $this->person('manager', $this->otherStore);
        $colleague = $this->person('employee', $this->store);
        $draft = $this->draft(['pay_basis' => 'fixed', 'period_rate' => null, 'manual_fixed_amount' => 44000])->assertCreated()->json('data');
        $url = '/api/payrolls/'.$draft['id'];
        $report = '/api/reports/stats?start_date=2026-12-04&end_date=2026-12-05';
        $this->getJson($report)->assertOk()->assertJsonPath('data.payroll.confirmed', '0');
        $this->transition($draft, 'paid')->assertUnprocessable();

        foreach ([$this->worker, $colleague] as $user) {
            $this->actingAs($user)->getJson($url)->assertNotFound();
            $this->transition($draft)->assertForbidden();
            $this->transition($draft, 'paid')->assertForbidden();
            $this->getJson($report)->assertForbidden();
        }
        foreach ([$manager, $otherManager] as $user) {
            $this->actingAs($user)->getJson($url)->assertForbidden();
            $this->transition($draft)->assertForbidden();
            $this->transition($draft, 'paid')->assertForbidden();
            $this->getJson($report)->assertOk()->assertJsonPath('data.payroll', null);
        }

        $this->actingAs($this->admin);
        $this->patchJson('/api/payroll-periods/'.$this->period->id, ['status' => 'closed'])->assertUnprocessable();
        $this->transition($draft)->assertOk();
        $this->transition($draft)->assertOk();
        $this->draft()->assertUnprocessable();
        $this->getJson($report)->assertOk()->assertJsonPath('data.payroll.confirmed', '44000')->assertJsonPath('data.payroll.paid', '0');
        $this->patchJson('/api/payroll-periods/'.$this->period->id, ['status' => 'closed'])->assertOk();
        $this->patchJson('/api/payroll-periods/'.$this->period->id, ['status' => 'locked'])->assertUnprocessable();
        $this->transition($draft, 'paid')->assertOk();
        $this->transition($draft, 'paid')->assertOk();
        $this->patchJson('/api/payroll-periods/'.$this->period->id, ['status' => 'locked'])->assertOk();
        $this->actingAs($colleague)->getJson($url)->assertNotFound();
        $this->actingAs($this->worker)->getJson($url)->assertOk()->assertJsonPath('data.status', 'paid')
            ->assertJsonMissingPath('data.calculation_inputs');
        $this->getJson('/api/payrolls')->assertOk()->assertJsonPath('data.0.id', $draft['id']);
        $this->actingAs($this->admin);
        $this->worker->employee->update(['store_id' => $this->otherStore->id]);
        $this->getJson($report.'&store_id='.$this->store->id)->assertOk()->assertJsonPath('data.payroll.paid', '44000')
            ->assertJsonPath('data.payroll.confirmed', '0');
        $this->getJson($report.'&store_id='.$this->otherStore->id)->assertOk()->assertJsonPath('data.payroll.paid', '0');
        $this->getJson('/api/reports/stats?start_date=2027-01-01&end_date=2027-01-02')->assertOk()->assertJsonPath('data.payroll.paid', '0');
        $this->assertDatabaseCount('payrolls', 1);
        $this->assertDatabaseHas('payrolls', ['id' => $draft['id'], 'status' => 'paid', 'total_salary' => 44000]);
        foreach (['confirmed', 'paid'] as $status) {
            self::assertSame(1, AuditLog::where('record_id', $draft['id'])->where('action', 'payrolls.'.$status)
                ->where('user_id', $this->admin->id)->count());
        }
    }

    public function test_reports_use_business_range_scoped_schedules_and_leave(): void
    {
        $this->record('2026-12-04', '2026-12-04 01:00:00', '2026-12-04 02:00:00');
        $this->record('2026-12-05', '2026-12-05 01:00:00', '2026-12-05 02:00:00', ['late_minutes' => 10]);
        $this->record('2026-12-06', '2026-12-06 01:00:00', null);
        $this->leave('2026-12-07');
        $report = '/api/reports/stats?start_date=2026-12-04&end_date=2026-12-07';
        $manager = $this->person('manager', $this->store);
        $this->actingAs($manager)->getJson($report.'&store_id='.$this->otherStore->id)->assertOk()
            ->assertJsonPath('data.series.0.on_time', 1)
            ->assertJsonPath('data.series.1.completed', 1)->assertJsonPath('data.series.1.on_time', 0)
            ->assertJsonPath('data.series.2.scheduled', 1)->assertJsonPath('data.series.2.completed', 0)
            ->assertJsonPath('data.series.3.scheduled', 0)->assertJsonPath('data.leaves.approved', 1);
        $this->getJson('/api/reports/stats?start_date=2026-12-07&end_date=2026-12-04')->assertUnprocessable();
    }

    private function verifyHourlyHistory(Employee $employee, int $rate): void
    {
        $current = now();
        $this->travelTo(now()->parse('2026-10-01T00:00:00+07:00'));
        $this->patchJson('/api/positions/'.$employee->position_id, [
            'base_salary' => 4000000, 'hourly_rate' => $rate,
        ])->assertOk();
        $this->patchJson('/api/employees/'.$employee->id, ['pay_basis' => 'hourly'])->assertOk();
        $this->travelTo($current);
    }

    private function verifyFixedHistory(int $salary): void
    {
        $this->travelTo(now()->parse('2026-10-01T00:00:00+07:00'));
        $this->patchJson('/api/positions/'.$this->worker->employee->position_id, [
            'base_salary' => $salary, 'hourly_rate' => 25000,
        ])->assertOk();
        $this->patchJson('/api/employees/'.$this->worker->employee->id, ['pay_basis' => 'fixed'])->assertOk();
        $this->travelTo(now()->parse('2027-01-02T12:00:00+07:00'));
    }

    private function draft(array $values = []): TestResponse
    {
        return $this->postJson('/api/payrolls', $values + [
            'payroll_period_id' => $this->period->id, 'employee_id' => $this->worker->employee->id,
            'payroll_store_id' => $this->store->id, 'pay_basis' => 'hourly',
            'period_rate' => 20000, 'compensation_reason' => 'Mức lương và cửa hàng đã đối chiếu cho kỳ.',
        ]);
    }

    private function transition(array $draft, string $status = 'confirmed'): TestResponse
    {
        return $this->patchJson('/api/payrolls/'.$draft['id'], [
            'status' => $status, ...($status === 'confirmed' ? ['review_version' => $draft['review_version']] : []),
        ]);
    }

    private function person(string $slug, ?Store $store = null): User
    {
        $role = Role::firstOrCreate(['slug' => $slug], ['name' => $slug]);
        $user = User::factory()->create(['role_id' => $role->id]);
        if ($store) {
            $position = Position::query()->first() ?? Position::factory()->create(['hourly_rate' => 25000, 'base_salary' => 4000000]);
            Employee::factory()->for($user)->for($store)->for($position)->create(['hire_date' => '2025-01-01']);
        }

        return $user;
    }

    private function record(string $date, string $in, ?string $out, array $extra = [], ?Store $store = null): Attendance
    {
        $store ??= $this->store;
        $shift = Shift::factory()->for($store)->for($this->worker->employee->position)->create();
        $schedule = WorkSchedule::factory()->for($store)->for($shift)->for($this->worker->employee)
            ->create(['work_date' => $date]);

        return Attendance::factory()->for($this->worker->employee)->for($schedule)->for($shift)
            ->create($extra + ['check_in_at' => $in, 'check_out_at' => $out]);
    }

    private function leave(string $date): void
    {
        LeaveRequest::create([
            'employee_id' => $this->worker->employee->id, 'store_id' => $this->store->id, 'leave_type' => 'annual',
            'start_date' => $date, 'end_date' => $date, 'total_days' => 1,
            'reason' => 'Leave', 'status' => 'approved',
        ]);
    }
}

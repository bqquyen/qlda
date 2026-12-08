<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Payroll;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class HourlyCompensationHistoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Employee $employee;

    private Position $position;

    private Store $store;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::factory()->create(['is_active' => true]);
        $this->admin = User::factory()->for(Role::create(['slug' => 'admin', 'name' => 'Admin']))->create();
        $this->employee = Employee::factory()->for(User::factory()->for(Role::create(['slug' => 'employee', 'name' => 'Worker'])))
            ->for($this->store)->for(Position::factory()->state(['base_salary' => 4000000, 'hourly_rate' => 25000, 'is_active' => true]))
            ->create(['hire_date' => '2025-01-01', 'is_active' => true]);
        $this->position = $this->employee->position;
        $this->actingAs($this->admin);
        $this->at('2026-10-01');
        $this->rate($this->position, 25000);
    }

    public function test_unset_basis_does_not_allow_a_conflicting_or_unreviewed_hourly_rate(): void
    {
        $this->assign(['pay_basis' => null]);
        $this->workOn('2026-11-10');
        $this->at('2026-12-02');
        $period = $this->period();
        $draft = $this->draft($period, 1)->assertCreated()->assertJsonPath('data.hourly_rate', '25000')->json('data');
        $this->detail($draft)->assertJsonPath('data.calculation_inputs.submitted_period_rate', '1')
            ->assertJsonPath('data.calculation_inputs.compensation_history.rate', '25000')
            ->assertJsonPath('data.calculation_inputs.issues.0.reason', 'missing_historical_pay_basis')
            ->assertJsonPath('data.calculation_inputs.issues.1.reason', 'historical_rate_mismatch');
        $this->reject($draft);

        $matching = $this->draft($period, 25000)->assertOk()->assertJsonPath('data.total_salary', '25000')->json('data');
        $this->detail($matching)->assertJsonPath('data.calculation_inputs.issues.0.reason', 'missing_historical_pay_basis')
            ->assertJsonCount(1, 'data.calculation_inputs.issues');
        $this->reject($matching);
        $this->draft($period, null, ['pay_basis' => 'fixed', 'manual_fixed_amount' => 1])->assertUnprocessable();
    }

    public function test_first_postperiod_transfer_preserves_previous_position_rate_changes(): void
    {
        $new = $this->destination(60000);
        $this->workOn('2026-11-10');
        $this->at('2026-11-15');
        $this->rate($this->position, 40000);
        $this->workOn('2026-11-20');
        $this->at('2026-12-02');
        $this->assign(['position_id' => $new, 'pay_basis' => 'hourly']);
        $transfer = AuditLog::where('table_name', 'employees')->where('record_id', $this->employee->id)
            ->where('action', 'compensation.observed')->sole();
        self::assertSame($this->position->id, $transfer->old_values['position_id']);
        self::assertSame($new, $transfer->new_values['position_id']);

        $draft = $this->draft($this->period(), 60000)->assertCreated()->assertJsonPath('data.actual_work_seconds', 7200)
            ->assertJsonPath('data.hourly_rate', null)->assertJsonPath('data.total_salary', '0')->json('data');
        $this->detail($draft)->assertJsonPath('data.calculation_inputs.compensation_history.historical_position_id', $this->position->id)
            ->assertJsonPath('data.calculation_inputs.compensation_history.position_rates.changes.0.values.hourly_rate', '40000')
            ->assertJsonPath('data.calculation_inputs.issues.0.reason', 'hourly_history_ambiguous');
        $this->reject($draft);
    }

    public function test_uniform_old_rate_and_basis_can_be_reconstructed_from_a_later_transfers_before_value(): void
    {
        // The live employment predates the audit rollout.
        $this->employee->update(['pay_basis' => 'hourly']);
        $new = $this->destination(60000);
        $attendance = $this->workOn('2026-11-10');
        $this->at('2026-12-02');
        $period = $this->period();
        $missing = $this->draft($period, 25000)->assertCreated()->json('data');
        $this->detail($missing)->assertJsonPath('data.calculation_inputs.issues.0.reason', 'missing_historical_position');
        $this->reject($missing);

        $this->assign(['position_id' => $new]);
        $this->confirm($missing)->assertConflict();
        $this->assertDatabaseCount('payroll_attendance_allocations', 0);
        $conflict = $this->draft($period, 60000)->assertOk()->json('data');
        $this->detail($conflict)->assertJsonPath('data.calculation_inputs.issues.0.reason', 'historical_rate_mismatch');
        $this->reject($conflict);
        $draft = $this->draft($period, null)->assertOk()->assertJsonPath('data.hourly_rate', '25000')->json('data');
        $this->confirm($draft)->assertOk()->assertJsonPath('data.total_salary', '25000');
        $this->assertDatabaseHas('payroll_attendance_allocations', ['attendance_id' => $attendance->id, 'payroll_id' => $draft['id']]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payrolls.confirmed', 'record_id' => $draft['id'], 'user_id' => $this->admin->id]);

        $this->rate($this->position, 48000);
        $this->detail($draft)->assertJsonPath('data.source_changed', true)->assertJsonPath('data.total_salary', '25000');
        $this->patchJson('/api/payrolls/'.$draft['id'], ['status' => 'paid'])->assertOk();
        $this->draft($period, 48000)->assertUnprocessable();
        $this->assertDatabaseHas('payrolls', ['id' => $draft['id'], 'status' => 'paid', 'total_salary' => 25000]);
    }

    public function test_multiple_transfers_before_during_and_after_period_block_hourly_confirmation(): void
    {
        $different = $this->destination(60000);
        $this->assign(['pay_basis' => 'hourly']);
        $this->at('2026-10-20');
        $this->assign(['position_id' => $different]);
        $this->at('2026-11-10');
        $this->assign(['position_id' => $this->position->id]);
        $this->workOn('2026-11-11');
        $this->at('2026-12-02');
        $this->assign(['position_id' => $different]);
        $draft = $this->draft($this->period(), 60000)->assertCreated()->json('data');
        $this->detail($draft)->assertJsonPath('data.calculation_inputs.compensation_history.historical_position_id', $different)
            ->assertJsonPath('data.calculation_inputs.compensation_history.employment.changes.0.values.position_id', $this->position->id)
            ->assertJsonPath('data.calculation_inputs.issues.0.reason', 'hourly_history_ambiguous');
        $this->reject($draft);
    }

    public function test_verified_zero_is_payable_but_contradictory_positive_or_zero_inputs_are_rejected(): void
    {
        $this->assign(['pay_basis' => 'hourly']);
        $this->workOn('2026-11-10');
        $this->at('2026-12-02');
        $period = $this->period();
        $wrongZero = $this->draft($period, 0)->assertCreated()->assertJsonPath('data.zero_rate', false)->json('data');
        $this->reject($wrongZero);

        $other = Employee::factory()->for(User::factory())->for($this->store)->for(Position::factory()->state(['hourly_rate' => 0]))
            ->create(['hire_date' => '2025-01-01', 'is_active' => true]);
        $this->at('2026-10-02');
        $this->rate($other->position, 0);
        $this->patchJson('/api/employees/'.$other->id, ['pay_basis' => 'hourly'])->assertOk();
        $this->at('2026-12-02');
        $wrongPositive = $this->draft($period, 1, ['employee_id' => $other->id])->assertCreated()->json('data');
        $this->reject($wrongPositive);
        $zero = $this->draft($period, null, ['employee_id' => $other->id])->assertOk()->assertJsonPath('data.zero_rate', true)->json('data');
        $this->confirm($zero)->assertOk()->assertJsonPath('data.total_salary', '0');
    }

    public function test_missing_rate_or_contradictory_assignment_is_not_replaced_with_current_rate(): void
    {
        $unobserved = Position::factory()->create(['hourly_rate' => 60000, 'is_active' => true]);
        $this->assign(['pay_basis' => 'hourly', 'position_id' => $unobserved->id]);
        $this->at('2026-12-02');
        $period = $this->period();
        $draft = $this->draft($period, 60000)->assertCreated()->json('data');
        $this->detail($draft)->assertJsonPath('data.calculation_inputs.issues.0.reason', 'missing_historical_hourly_rate');
        $this->reject($draft);

        // Simulate an inconsistent legacy assignment followed by an observed transfer.
        $this->employee->refresh()->update(['position_id' => $this->position->id]);
        $this->assign(['position_id' => $unobserved->id]);
        $revised = $this->draft($period, 60000)->assertOk()->json('data');
        $this->detail($revised)->assertJsonPath('data.calculation_inputs.compensation_history.conflicting', true);
        $this->reject($revised);
    }

    private function workOn(string $date): Attendance
    {
        $shift = Shift::factory()->for($this->position)->for($this->store)->create();
        $schedule = WorkSchedule::factory()->for($this->employee)->for($shift)->for($this->store)
            ->create(['work_date' => $date, 'status' => 'completed']);

        return Attendance::factory()->for($this->employee)->for($schedule)->for($shift)->create([
            'check_in_at' => "$date 01:00:00", 'check_out_at' => "$date 02:00:00",
        ]);
    }

    private function at(string $date): void
    {
        $this->travelTo(now()->parse("$date 12:00:00+07:00"));
    }

    private function rate(Position $position, int $rate): void
    {
        $this->patchJson('/api/positions/'.$position->id, ['base_salary' => 4000000, 'hourly_rate' => $rate])->assertOk();
    }

    private function assign(array $attributes): void
    {
        $this->patchJson('/api/employees/'.$this->employee->id, $attributes)->assertOk();
    }

    private function destination(int $hourlyRate): int
    {
        return $this->postJson('/api/positions', [
            'name' => 'Destination', 'code' => 'HISTORYDST', 'base_salary' => 7000000, 'hourly_rate' => $hourlyRate,
        ])->assertCreated()->json('data.id');
    }

    private function period(): int
    {
        return $this->postJson('/api/payroll-periods', [
            'name' => 'November', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30',
        ])->assertCreated()->json('data.id');
    }

    private function draft(int $period, ?int $rate, array $overrides = []): TestResponse
    {
        return $this->postJson('/api/payrolls', $overrides + [
            'employee_id' => $this->employee->id, 'payroll_store_id' => $this->store->id, 'payroll_period_id' => $period,
            'pay_basis' => 'hourly', 'period_rate' => $rate, 'compensation_reason' => 'Đã kiểm tra mức lương.',
        ]);
    }

    private function detail(array $draft): TestResponse
    {
        return $this->getJson('/api/payrolls/'.$draft['id']);
    }

    private function confirm(array $draft): TestResponse
    {
        return $this->patchJson('/api/payrolls/'.$draft['id'], ['status' => 'confirmed', 'review_version' => $draft['review_version']]);
    }

    private function reject(array $draft): void
    {
        $this->confirm($draft)->assertUnprocessable();
        self::assertSame('draft', Payroll::findOrFail($draft['id'])->status);
        $this->assertDatabaseMissing('payroll_attendance_allocations', ['payroll_id' => $draft['id']]);
        $this->assertDatabaseMissing('audit_logs', ['record_id' => $draft['id'], 'table_name' => 'payrolls', 'action' => 'payrolls.confirmed']);
    }
}

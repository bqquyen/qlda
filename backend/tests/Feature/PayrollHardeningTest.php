<?php

namespace Tests\Feature;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payroll;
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

class PayrollHardeningTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $worker;

    private Store $store;

    private Position $position;

    protected function setUp(): void
    {
        parent::setUp();
        $this->store = Store::factory()->create(['is_active' => true]);
        $this->position = Position::factory()->create(['base_salary' => 4000000, 'hourly_rate' => 25000, 'is_active' => true]);
        $this->admin = User::factory()->for(Role::create(['slug' => 'admin', 'name' => 'Admin']))->create();
        $this->worker = $this->person('employee');
        $this->actingAs($this->admin);
        $this->at('2026-12-05T09:00:00+07:00');
    }

    public function test_compensation_is_visible_only_to_admin_across_personnel_auth_and_reporting(): void
    {
        $this->establishHistory('hourly', 20000);
        $this->at('2026-12-05T09:00:00+07:00');
        $manager = $this->person('manager');
        $foreign = Position::create(['name' => 'Other position', 'code' => 'OTHER', 'base_salary' => 8700000, 'hourly_rate' => 44000]);
        $this->getJson('/api/positions?sort=base_salary')->assertOk()->assertJsonPath('data.0.base_salary', '4000000');
        $this->getJson('/api/employees/'.$this->worker->employee->id)->assertOk()->assertJsonPath('data.position.hourly_rate', '20000');

        $this->actingAs($manager);
        $this->getJson('/api/positions')->assertOk()->assertJsonMissingPath('data.0.base_salary')->assertJsonMissingPath('data.0.hourly_rate');
        $this->getJson('/api/positions/'.$foreign->id)->assertOk()->assertJsonMissingPath('data.base_salary')->assertJsonMissingPath('data.hourly_rate');
        $this->getJson('/api/employees')->assertOk()->assertJsonMissingPath('data.0.position.base_salary')->assertJsonMissingPath('data.0.position.hourly_rate');
        $this->getJson('/api/employees/'.$this->worker->employee->id)->assertOk()
            ->assertJsonPath('data.position.id', $this->position->id)->assertJsonMissingPath('data.position.base_salary')->assertJsonMissingPath('data.position.hourly_rate');
        foreach (['sort=base_salary', 'sort=hourly_rate', 'hourly_rate=25000', 'base_salary=4000000'] as $query) {
            $this->getJson('/api/positions?'.$query)->assertUnprocessable();
        }
        $this->getJson('/api/positions?search=44000')->assertOk()->assertJsonPath('meta.total', 0);
        $this->getJson('/api/positions?search=Other')->assertOk()->assertJsonPath('data.0.id', $foreign->id);
        $this->getJson('/api/employees?sort=hourly_rate')->assertUnprocessable();
        $this->getJson('/api/employees?base_salary=4000000')->assertUnprocessable();
        $this->getJson('/api/profile')->assertOk()->assertJsonMissingPath('data.employee.position.hourly_rate');
        $this->getJson('/api/auth/user')->assertOk()->assertJsonMissingPath('user.employee.position.base_salary');
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => 5])->assertForbidden();
        $this->patchJson('/api/employees/'.$this->worker->employee->id, ['pay_basis' => 'fixed'])->assertForbidden();
        $this->getJson('/api/reports/stats?start_date=2026-11-01&end_date=2026-11-30')->assertOk()->assertJsonPath('data.payroll', null);

        $this->actingAs($this->admin);
        $draft = $this->draft($this->period())->assertCreated()->json('data');
        $this->actingAs($this->worker)->getJson('/api/positions/'.$this->position->id)->assertForbidden();
        $this->getJson('/api/profile')->assertOk()->assertJsonMissingPath('data.employee.position.base_salary');
        $this->getJson('/api/payrolls/'.$draft['id'])->assertNotFound();
        $this->actingAs($this->admin);
        $this->confirm($draft)->assertOk();
        $this->actingAs($this->worker)->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.status', 'confirmed');
        $this->actingAs($this->admin)->patchJson('/api/payrolls/'.$draft['id'], ['status' => 'paid'])->assertOk();
        $this->actingAs($this->worker)->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.status', 'paid');
    }

    public function test_original_future_shift_stays_draft_until_vietnam_period_boundary_and_then_pays_completed_hours(): void
    {
        $this->establishHistory('hourly', 20000);
        $this->at('2026-12-05T09:00:00+07:00');
        $this->at('2026-11-15T08:00:00+07:00');
        $period = $this->period();
        $slot = $this->schedule('2026-11-19');
        $draft = $this->draft($period)->assertCreated()->assertJsonPath('data.actual_work_seconds', 0)->json('data');
        $this->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.confirmation_blocker', 'payroll_period_open');
        $this->confirm($draft)->assertUnprocessable()->assertJsonPath('message', 'Kỳ lương chưa kết thúc theo giờ Việt Nam.');

        $this->at('2026-11-19T08:00:00+07:00');
        $this->actingAs($this->worker)->postJson("/api/attendances/schedules/$slot->id/check-in", [])->assertOk();
        $this->at('2026-11-19T12:00:00+07:00');
        $this->postJson("/api/attendances/schedules/$slot->id/check-out", [])->assertOk();
        $this->actingAs($this->admin);
        $draft = $this->draft($period)->assertOk()->assertJsonPath('data.actual_work_seconds', 14400)->json('data');
        $this->at('2026-11-30T23:59:59+07:00');
        $this->confirm($draft)->assertUnprocessable();
        $this->at('2026-12-01T00:00:00+07:00');
        $this->confirm($draft)->assertOk()->assertJsonPath('data.total_salary', '80000');
        $this->assertDatabaseHas('payroll_attendance_allocations', ['attendance_id' => $slot->attendance()->value('id'), 'payroll_id' => $draft['id']]);
    }

    public function test_overnight_checkout_window_and_missing_checkout_block_manual_confirmation(): void
    {
        $period = $this->period();
        $slot = $this->schedule('2026-11-30', '22:00:00', '06:00:00');
        $this->at('2026-11-30T21:00:00+07:00');
        $draft = $this->draft($period, $this->manual())->assertCreated()->json('data');
        $this->confirm($draft)->assertUnprocessable()->assertJsonPath('message', 'Kỳ lương chưa kết thúc theo giờ Việt Nam.');
        $this->at('2026-12-01T00:00:00+07:00');
        $this->confirm($draft)->assertUnprocessable()
            ->assertJsonPath('message', 'Ca làm chưa kết thúc hoặc vẫn còn thời gian chấm công ra, kể cả ca qua đêm.');

        Attendance::factory()->for($this->worker->employee)->for($slot)->for($slot->shift)->create([
            'check_in_at' => '2026-11-30 15:00:00', 'check_out_at' => null,
        ]);
        $this->at('2026-12-02T08:00:00+07:00');
        $draft = $this->draft($period, $this->manual())->assertOk()->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->confirm($draft)->assertUnprocessable();
        $this->assertDatabaseHas('payrolls', ['id' => $draft['id'], 'status' => 'draft']);
        $this->assertDatabaseCount('payroll_attendance_allocations', 0);
    }

    public function test_elapsed_absence_cancelled_shift_and_approved_leave_allow_legitimate_zero(): void
    {
        $this->establishHistory('hourly', 20000);
        $this->at('2026-12-05T09:00:00+07:00');
        $period = $this->period();
        $this->schedule('2026-11-15');
        $this->schedule('2026-11-16')->update(['status' => 'cancelled']);
        LeaveRequest::create([
            'employee_id' => $this->worker->employee->id, 'store_id' => $this->store->id, 'status' => 'approved',
            'start_date' => '2026-11-16', 'end_date' => '2026-11-16', 'leave_type' => 'annual', 'reason' => 'Nghỉ', 'total_days' => 1,
        ]);
        $draft = $this->draft($period)->assertCreated()->assertJsonPath('data.reconciliation_count', 0)->json('data');
        $this->confirm($draft)->assertOk()->assertJsonPath('data.total_salary', '0');
        $this->assertDatabaseCount('payroll_attendance_allocations', 0);
    }

    public function test_rate_changes_before_first_fixed_draft_require_manual_amount_and_record_evidence(): void
    {
        $this->establishHistory('fixed');
        $this->at('2026-11-15T12:00:00+07:00');
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => 6000000])->assertOk();
        $this->at('2026-11-22T12:00:00+07:00');
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => 5000000])->assertOk();
        $this->at('2026-12-02T12:00:00+07:00');
        $period = $this->period();
        $draft = $this->draft($period, ['pay_basis' => 'fixed', 'period_rate' => 5000000])
            ->assertCreated()->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->getJson('/api/payrolls/'.$draft['id'])->assertOk()
            ->assertJsonPath('data.calculation_inputs.compensation_change_seen', true)
            ->assertJsonCount(2, 'data.calculation_inputs.compensation_history.position_rates.changes')
            ->assertJsonPath('data.calculation_inputs.compensation_history.position_rates.changes.0.actor_id', $this->admin->id);
        $this->confirm($draft)->assertUnprocessable();
        $this->draft($period, ['compensation_reason' => null] + $this->manual())->assertUnprocessable();
        $manual = $this->draft($period, $this->manual())->assertOk()->assertJsonPath('data.reconciliation_count', 0)->json('data');
        $this->confirm($manual)->assertOk()->assertJsonPath('data.total_salary', '4700000');
        $confirmed = Payroll::findOrFail($manual['id']);
        self::assertSame('4700000', $confirmed->calculation_inputs['manual_fixed_amount']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'payrolls.confirmed', 'record_id' => $confirmed->id, 'user_id' => $this->admin->id]);
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => 8000000])->assertOk();
        $this->getJson('/api/payrolls/'.$confirmed->id)->assertOk()->assertJsonPath('data.source_changed', true)
            ->assertJsonPath('data.total_salary', '4700000');
    }

    public function test_legacy_fixed_rate_and_midmonth_position_change_require_manual_review(): void
    {
        $period = $this->period();
        $this->draft($period, ['pay_basis' => 'fixed', 'period_rate' => 4000000])
            ->assertCreated()->assertJsonPath('data.reconciliation_count', 1);
        $this->establishHistory('fixed');
        $this->at('2026-11-12T12:00:00+07:00');
        $other = Position::create(['name' => 'Other', 'code' => 'OTHERPOS', 'base_salary' => 4000000, 'hourly_rate' => 25000]);
        $this->patchJson('/api/employees/'.$this->worker->employee->id, ['position_id' => $other->id])->assertOk();
        $this->at('2026-12-02T12:00:00+07:00');
        $draft = $this->draft($period, ['pay_basis' => 'fixed', 'period_rate' => 4000000])
            ->assertOk()->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->confirm($draft)->assertUnprocessable();
        $this->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.calculation_inputs.compensation_history.changed', true);
    }

    public function test_uniform_historical_rate_can_be_derived_and_midmonth_basis_change_needs_review(): void
    {
        $this->establishHistory('fixed');
        $peer = $this->person('employee');
        $this->patchJson('/api/employees/'.$peer->employee->id, ['pay_basis' => 'fixed'])->assertOk();
        $this->at('2026-11-12T12:00:00+07:00');
        $this->patchJson('/api/employees/'.$peer->employee->id, ['pay_basis' => 'hourly'])->assertOk();
        $this->at('2026-12-02T12:00:00+07:00');
        $period = $this->period();
        $uniform = $this->draft($period, [
            'pay_basis' => 'fixed', 'period_rate' => null, 'compensation_reason' => null,
        ])->assertCreated()->assertJsonPath('data.total_salary', '4000000')->assertJsonPath('data.reconciliation_count', 0)->json('data');
        $this->confirm($uniform)->assertOk();
        $changed = $this->draft($period, [
            'employee_id' => $peer->employee->id, 'pay_basis' => 'fixed', 'period_rate' => 4000000,
        ])->assertCreated()->assertJsonPath('data.reconciliation_count', 1)->json('data');
        $this->getJson('/api/payrolls/'.$changed['id'])->assertOk()->assertJsonPath('data.calculation_inputs.compensation_change_seen', true);
        $this->confirm($changed)->assertUnprocessable();
    }

    public function test_multiple_hourly_rates_block_a_single_period_rate(): void
    {
        $this->establishHistory('hourly');
        $this->at('2026-11-15T12:00:00+07:00');
        $this->patchJson('/api/positions/'.$this->position->id, ['hourly_rate' => 30000])->assertOk();
        $this->at('2026-12-02T12:00:00+07:00');
        $draft = $this->draft($this->period(), ['period_rate' => 30000])->assertCreated()->json('data');
        $this->getJson('/api/payrolls/'.$draft['id'])->assertOk()->assertJsonPath('data.calculation_inputs.issues.0.reason', 'hourly_history_ambiguous');
        $this->confirm($draft)->assertUnprocessable();
    }

    #[DataProvider('malformedVnd')]
    public function test_invalid_monetary_inputs_are_rejected_without_creating_payroll(mixed $value): void
    {
        $period = $this->period();
        foreach (['period_rate', 'manual_fixed_amount', 'allowances', 'deductions'] as $field) {
            $this->draft($period, [$field => $value, 'pay_basis' => 'fixed'])
                ->assertUnprocessable()->assertJsonValidationErrors($field);
        }
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => $value, 'hourly_rate' => $value])
            ->assertUnprocessable()->assertJsonValidationErrors(['base_salary', 'hourly_rate']);
        $this->assertDatabaseCount('payrolls', 0);
        $this->assertDatabaseHas('positions', ['id' => $this->position->id, 'base_salary' => 4000000, 'hourly_rate' => 25000]);
    }

    public static function malformedVnd(): array
    {
        return array_map(fn ($value) => [$value], [true, false, '-0', -1, 1.5, '1e3', '1.0', '+1', '1x', '', ' 1 ', [], ['bad' => 1], '1000000000000000']);
    }

    public function test_monetary_zero_normalization_null_and_cap(): void
    {
        $period = $this->period();
        $draft = $this->draft($period, ['period_rate' => null, 'compensation_reason' => null])
            ->assertCreated()->assertJsonPath('data.hourly_rate', null)->assertJsonPath('data.zero_rate', false)->json('data');
        $this->confirm($draft)->assertUnprocessable();
        $this->establishHistory('hourly', 0);
        $this->at('2026-12-05T09:00:00+07:00');
        foreach ([0, '0', '000'] as $zero) {
            $this->draft($period, ['period_rate' => $zero])->assertOk()->assertJsonPath('data.hourly_rate', '0')->assertJsonPath('data.zero_rate', true);
        }
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => '000999999999999999', 'hourly_rate' => '000'])
            ->assertOk()->assertJsonPath('data.base_salary', '999999999999999')->assertJsonPath('data.hourly_rate', '0');
        $this->patchJson('/api/positions/'.$this->position->id, ['hourly_rate' => null])->assertUnprocessable();
        $this->assertDatabaseHas('positions', ['id' => $this->position->id, 'base_salary' => 999999999999999, 'hourly_rate' => 0]);

        $this->at('2026-10-03T08:00:00+07:00');
        $capWorker = $this->person('employee');
        $capPosition = $this->postJson('/api/positions', [
            'name' => 'Giới hạn', 'code' => 'CAPRATE', 'base_salary' => 0, 'hourly_rate' => '999999999999999',
        ])->assertCreated()->json('data.id');
        $this->patchJson('/api/employees/'.$capWorker->employee->id, ['position_id' => $capPosition, 'pay_basis' => 'hourly'])->assertOk();
        $this->at('2026-12-05T09:00:00+07:00');
        $slot = $this->schedule('2026-11-19');
        $slot->update(['employee_id' => $capWorker->employee->id]);
        Attendance::factory()->for($capWorker->employee)->for($slot)->for($slot->shift)->create([
            'check_in_at' => '2026-11-19 01:00:00', 'check_out_at' => '2026-11-19 02:00:00',
        ]);
        $this->draft($period, ['employee_id' => $capWorker->employee->id, 'period_rate' => '999999999999999'])
            ->assertCreated()->assertJsonPath('data.total_salary', '999999999999999');
        $this->draft($period, ['allowances' => null])->assertUnprocessable();
    }

    public function test_raw_json_integral_float_and_exponent_are_rejected(): void
    {
        foreach (['1.0', '1e3'] as $numericToken) {
            $response = $this->call('PATCH', '/api/positions/'.$this->position->id, [], [], [],
                ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
                '{"hourly_rate":'.$numericToken.'}');
            $response->assertUnprocessable()->assertJsonValidationErrors('hourly_rate');
        }
    }

    private function establishHistory(string $basis, int $rate = 25000): void
    {
        $this->at('2026-10-10T08:00:00+07:00');
        $this->patchJson('/api/positions/'.$this->position->id, ['base_salary' => 4000000, 'hourly_rate' => $rate])->assertOk();
        $this->patchJson('/api/employees/'.$this->worker->employee->id, ['pay_basis' => $basis])->assertOk();
    }

    private function person(string $slug): User
    {
        $user = User::factory()->for(Role::firstOrCreate(['slug' => $slug], ['name' => $slug]))->create();
        Employee::factory()->for($user)->for($this->store)->for($this->position)
            ->create(['hire_date' => '2025-09-01', 'is_active' => true]);

        return $user;
    }

    private function at(string $date): void
    {
        $this->travelTo(now()->parse($date));
    }

    private function period(): int
    {
        return $this->postJson('/api/payroll-periods', ['name' => 'November', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30'])
            ->assertCreated()->json('data.id');
    }

    private function schedule(string $date, string $start = '08:00:00', string $end = '12:00:00'): WorkSchedule
    {
        $shift = Shift::factory()->for($this->store)->for($this->position)
            ->create(['start_time' => $start, 'end_time' => $end, 'is_active' => true]);

        return WorkSchedule::factory()->for($this->worker->employee)->for($this->store)->for($shift)
            ->create(['work_date' => $date, 'status' => 'scheduled']);
    }

    private function draft(int $period, array $data = []): TestResponse
    {
        return $this->postJson('/api/payrolls', $data + [
            'employee_id' => $this->worker->employee->id, 'payroll_store_id' => $this->store->id,
            'payroll_period_id' => $period, 'pay_basis' => 'hourly', 'period_rate' => '20000',
            'compensation_reason' => 'Đã xác minh mức lương cho kỳ',
        ]);
    }

    private function manual(): array
    {
        return ['pay_basis' => 'fixed', 'period_rate' => null, 'manual_fixed_amount' => '4700000'];
    }

    private function confirm(array $draft): TestResponse
    {
        return $this->patchJson('/api/payrolls/'.$draft['id'], ['status' => 'confirmed', 'review_version' => $draft['review_version']]);
    }
}

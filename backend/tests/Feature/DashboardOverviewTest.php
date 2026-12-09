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
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_only_the_role_appropriate_schedule_and_payroll_summary(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09T08:00:00+07:00'));
        $store = Store::factory()->create();
        $otherStore = Store::factory()->create();
        $admin = User::factory()->for(Role::factory()->create(['slug' => 'admin', 'name' => 'Admin']))->create();
        $manager = User::factory()->for(Role::factory()->create(['slug' => 'manager', 'name' => 'Manager']))->create();
        $employeeRole = Role::factory()->create(['slug' => 'employee', 'name' => 'Employee']);
        Employee::factory()->for($manager)->for($store)->create(['is_active' => true]);
        $employee = Employee::factory()->for(User::factory()->for($employeeRole))->for($store)->create(['is_active' => true]);
        $other = Employee::factory()->for(User::factory()->for($employeeRole))->for($otherStore)->create(['is_active' => true]);
        $shift = Shift::factory()->for($store)->create(['start_time' => '22:00:00', 'end_time' => '06:00:00']);
        $date = '2026-12-09';
        $visible = WorkSchedule::factory()->for($employee)->for($shift)->for($store)->create(['work_date' => $date, 'status' => 'scheduled']);
        $remote = WorkSchedule::factory()->for($other)->for($otherStore)->for(Shift::factory()->for($otherStore)->state(['start_time' => '14:00:00', 'end_time' => '22:00:00']))
            ->create(['work_date' => $date, 'status' => 'scheduled']);
        $endpoint = '/api/dashboard?date='.$date;

        $this->actingAs($admin)->getJson($endpoint)->assertOk()
            ->assertJsonPath('data.schedules', 2)
            ->assertJsonCount(7, 'data.attendance_trend')
            ->assertJsonPath('data.payroll_period', null);

        $this->actingAs($manager)->getJson($endpoint)->assertOk()
            ->assertJsonPath('data.schedules', 1)
            ->assertJsonPath('data.upcoming.0.id', $visible->id)
            ->assertJsonPath('data.upcoming.0.overnight', true)
            ->assertJsonMissingPath('data.payroll_period')
            ->assertJsonMissingPath('data.latest_payslip');

        $this->actingAs($other->user)->getJson($endpoint)->assertOk()
            ->assertJsonPath('data.upcoming.0.id', $remote->id)
            ->assertJsonPath('data.upcoming.0.employee', null)
            ->assertJsonPath('data.latest_payslip', null)
            ->assertJsonMissingPath('data.employees');
    }

    public function test_ended_shifts_do_not_fill_the_manager_preview(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-12-09T15:00:00+07:00'));
        $store = Store::factory()->create();
        $manager = $this->managerAt($store);

        for ($index = 0; $index < 6; $index++) {
            $this->schedule($store, '2026-12-09', '06:00:00', '14:00:00');
        }
        $this->schedule($store, '2026-12-09', '07:00:00', '15:00:00');
        $ongoing = $this->schedule($store, '2026-12-09', '14:00:00', '20:00:00');
        $night = $this->schedule($store, '2026-12-09', '22:00:00', '06:00:00');
        $this->schedule($store, '2026-12-09', '18:00:00', '21:00:00', 'cancelled');
        $this->schedule(Store::factory()->create(), '2026-12-09', '15:30:00', '19:00:00');
        $later = collect(range(1, 5))->map(fn () => $this->schedule($store, '2026-12-10', '08:00:00', '14:00:00'));

        $response = $this->actingAs($manager)->getJson('/api/dashboard?date=2026-12-09')->assertOk()
            ->assertJsonPath('data.schedules', 9)
            ->assertJsonCount(6, 'data.upcoming')
            ->assertJsonPath('data.upcoming.1.overnight', true);
        self::assertSame(
            [$ongoing->id, $night->id, ...$later->take(4)->pluck('id')],
            array_column($response->json('data.upcoming'), 'id'),
        );
    }

    public function test_carry_in_uses_matching_schedule_snapshots_and_excludes_the_exact_end(): void
    {
        $store = Store::factory()->create();
        $manager = $this->managerAt($store);
        $carryIn = $this->schedule($store, '2026-12-08', '22:00:00', '04:00:00', 'completed');
        Attendance::factory()->for($carryIn)->for($carryIn->employee)->for($carryIn->shift)->create([
            'scheduled_start_at' => '2026-12-08 14:00:00',
            'scheduled_end_at' => '2026-12-08 23:00:00',
        ]);
        $day = $this->schedule($store, '2026-12-09', '06:00:00', '14:00:00');

        $this->travelTo(CarbonImmutable::parse('2026-12-09T05:59:59+07:00'));
        $this->actingAs($manager)->getJson('/api/dashboard?date=2026-12-09')->assertOk()
            ->assertJsonCount(2, 'data.upcoming')
            ->assertJsonPath('data.upcoming.0.id', $carryIn->id)
            ->assertJsonPath('data.upcoming.0.date', '2026-12-08')
            ->assertJsonPath('data.upcoming.0.starts_at', '21:00')
            ->assertJsonPath('data.upcoming.0.ends_at', '06:00')
            ->assertJsonPath('data.upcoming.0.overnight', true);

        $this->travelTo(CarbonImmutable::parse('2026-12-09T06:00:00+07:00'));
        $this->getJson('/api/dashboard?date=2026-12-09')->assertOk()
            ->assertJsonCount(1, 'data.upcoming')
            ->assertJsonPath('data.upcoming.0.id', $day->id);
    }

    private function managerAt(Store $store): User
    {
        $manager = User::factory()->for(Role::factory()->create(['slug' => 'manager', 'name' => 'Manager']))->create();
        Employee::factory()->for($manager)->for($store)->create();

        return $manager;
    }

    private function schedule(Store $store, string $date, string $start, string $end, string $status = 'scheduled'): WorkSchedule
    {
        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Employee']);
        $position = Position::firstOrCreate(['code' => 'PREVIEW'], ['name' => 'Preview staff']);
        $employee = Employee::factory()->for(User::factory()->for($role))->for($store)->for($position)->create();
        $shift = Shift::factory()->for($store)->for($employee->position)->create(['start_time' => $start, 'end_time' => $end]);

        return WorkSchedule::factory()->for($store)->for($employee)->for($shift)
            ->create(['work_date' => $date, 'status' => $status]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Employee;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DashboardOverviewTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_shows_only_the_role_appropriate_schedule_and_payroll_summary(): void
    {
        $this->travelTo(now()->setDate(2026, 12, 9)->setTime(8, 0));
        $store = Store::factory()->create();
        $otherStore = Store::factory()->create();
        $admin = User::factory()->for(Role::factory()->create(['slug' => 'admin']))->create();
        $manager = User::factory()->for(Role::factory()->create(['slug' => 'manager']))->create();
        $employeeRole = Role::factory()->create(['slug' => 'employee']);
        Employee::factory()->for($manager)->for($store)->create(['is_active' => true]);
        $employee = Employee::factory()->for(User::factory()->for($employeeRole))->for($store)->create(['is_active' => true]);
        $other = Employee::factory()->for(User::factory()->for($employeeRole))->for($otherStore)->create(['is_active' => true]);
        $shift = Shift::factory()->for($store)->create(['start_time' => '22:00:00', 'end_time' => '06:00:00']);
        $date = '2026-12-09';
        $visible = WorkSchedule::factory()->for($employee)->for($shift)->for($store)->create(['work_date' => $date, 'status' => 'scheduled']);
        $remote = WorkSchedule::factory()->for($other)->for($otherStore)->for(Shift::factory()->for($otherStore))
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
}

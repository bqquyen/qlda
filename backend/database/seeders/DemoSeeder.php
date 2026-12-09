<?php

namespace Database\Seeders;

use App\Http\Controllers\Api\V1\PayrollController;
use App\Http\Controllers\Api\V1\PayrollPeriodController;
use App\Http\Controllers\Api\V1\WorkScheduleController;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Services\AttendanceService;
use App\Services\CompensationHistory;
use App\Services\PayrollInputs;
use App\Services\WorkforceRequests;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use LogicException;

class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->validateDatabase();

        $now = CarbonImmutable::now(config('attendance.timezone'));
        $previousClock = CarbonImmutable::getTestNow();
        try {
            DB::transaction(fn () => $this->seedDemo($now));
        } finally {
            CarbonImmutable::setTestNow($previousClock);
        }
    }

    protected function validateDatabase(): void
    {
        $database = DB::connection()->getDatabaseName();
        if (! app()->environment('local', 'testing') || DB::connection()->getDriverName() !== 'sqlite'
            || ! preg_match('~^/tmp/qlda-phase6-demo\.[a-zA-Z0-9]+/demo\.sqlite$~', realpath($database) ?: '')
            || User::query()->exists()) {
            throw new LogicException('Use a freshly migrated disposable SQLite database as described in docs/demo.md.');
        }
    }

    protected function seedDemo(CarbonImmutable $now): void
    {
        $month = $now->startOfMonth()->subMonth();
        CarbonImmutable::setTestNow($month->subDay()->setTime(12, 0));
        $this->call(DatabaseSeeder::class);

        $admin = User::where('email', 'admin@achoen.com')->firstOrFail();
        $manager = User::where('email', 'manager@achoen.com')->firstOrFail();
        $worker = User::where('email', 'employee@achoen.com')->firstOrFail();
        $this->name($admin, 'Nguyễn Minh Anh');
        $this->name($manager, 'Trần Hoàng Nam');
        $this->name($worker, 'Lê Thu Hà');

        $employee = $worker->employee;
        $employee->store->update(['name' => 'A Choén Cầu Giấy']);
        $employee->update(['pay_basis' => 'hourly', 'hire_date' => $month->subMonth()->toDateString()]);
        $peer = User::factory()->create([
            'name' => 'Phạm Đức Huy',
            'email' => 'peer@achoen.com',
            'role_id' => $worker->role_id,
            'password' => $worker->getAuthPassword(),
        ]);
        $partner = Employee::factory()->for($peer)->for($employee->store)->for($employee->position)
            ->create(['is_active' => true, 'hire_date' => $month->subMonth()->toDateString()]);
        $history = app(CompensationHistory::class);
        $history->position($employee->position, $this->request($admin));
        $history->employee($employee, $this->request($admin));

        $morning = Shift::where('store_id', $employee->store_id)->where('name', 'Ca sáng')->firstOrFail();
        $evening = Shift::where('store_id', $employee->store_id)->where('name', 'Ca tối')->firstOrFail();
        $firstWorkDay = $month->addDays(3);
        $schedule = $this->assign($admin, $employee, $evening, $firstWorkDay);
        $attendance = app(AttendanceService::class);
        CarbonImmutable::setTestNow($firstWorkDay->setTime(22, 0));
        $attendance->punch($worker, $schedule, false);
        CarbonImmutable::setTestNow($firstWorkDay->addDay()->setTime(6, 0));
        $attendance->punch($worker, $schedule, true);

        CarbonImmutable::setTestNow($now);
        $periods = app(PayrollPeriodController::class);
        $period = $periods->store($this->request($admin, [
            'name' => 'Kỳ lương tháng '.$month->format('m/Y'),
            'start_date' => $month->toDateString(),
            'end_date' => $month->endOfMonth()->toDateString(),
        ]))->getData(true)['data'];
        $payroll = app(PayrollController::class);
        $inputs = app(PayrollInputs::class);
        $draft = $payroll->store($this->request($admin, [
            'payroll_period_id' => $period['id'],
            'employee_id' => $employee->id,
            'payroll_store_id' => $employee->store_id,
            'pay_basis' => 'hourly',
        ]), $inputs)->getData(true)['data'];
        $payroll->update($this->request($admin, [
            'status' => 'confirmed', 'review_version' => $draft['review_version'],
        ]), $draft['id'], $inputs);
        $periods->update($this->request($admin, ['status' => 'closed']), $period['id']);
        $payroll->update($this->request($admin, ['status' => 'paid']), $draft['id'], $inputs);
        $periods->update($this->request($admin, ['status' => 'locked']), $period['id']);

        $this->assign($admin, $employee, $morning, $now);
        $leaveDay = $now->addDays(2);
        $this->assign($admin, $employee, $morning, $leaveDay);
        $workforce = app(WorkforceRequests::class);
        $workforce->leave($worker, [
            'leave_type' => 'personal', 'start_date' => $leaveDay->toDateString(),
            'end_date' => $leaveDay->toDateString(), 'reason' => 'Giải quyết việc gia đình',
        ]);
        $workforce->exchange($worker, [
            'work_schedule_id' => $this->assign($admin, $employee, $evening, $now->addDays(4)),
            'target_schedule_id' => $this->assign($admin, $partner, $morning, $now->addDays(5)),
            'reason' => 'Đổi ca để tham gia lớp học',
        ]);
    }

    private function name(User $user, string $name): void
    {
        $user->update(['name' => $name]);
    }

    private function assign(User $admin, Employee $employee, Shift $shift, CarbonImmutable $date): int
    {
        $request = $this->request($admin, [
            'employee_id' => $employee->id,
            'shift_id' => $shift->id,
            'store_id' => $employee->store_id,
            'work_date' => $date->toDateString(),
        ]);

        return app(WorkScheduleController::class)->store($request)->getData(true)['data']['id'];
    }

    private function request(User $actor, array $values = []): Request
    {
        app('auth')->setUser($actor);

        return Request::create('/', 'POST', $values)->setUserResolver(fn () => $actor);
    }
}

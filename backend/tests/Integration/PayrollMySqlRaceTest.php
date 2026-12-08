<?php

namespace Tests\Integration;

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
use App\Services\AttendanceClock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class PayrollMySqlRaceTest extends TestCase
{
    public function test_payroll_transactions_serialize_with_workforce_and_compensation_changes(): void
    {
        if (getenv('PAYROLL_MYSQL_RACE') !== '1' || ! function_exists('pcntl_fork')) {
            self::markTestSkipped('Use the disposable MySQL 8 schema and pcntl.');
        }
        self::assertSame('mysql', DB::getDriverName());
        self::assertSame('qlda_phase5_acceptance', DB::connection()->getDatabaseName());
        self::assertStringStartsWith('8.', (string) DB::scalar('select version()'));

        $firstDay = CarbonImmutable::parse(PayrollPeriod::max('end_date') ?? '2027-01-01')->addMonthNoOverflow()->startOfMonth();
        $start = $firstDay->toDateString();
        $finish = $firstDay->endOfMonth()->toDateString();
        $this->travelTo($firstDay->addMonths(10));
        $admin = User::factory()->for(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']))->create();
        $employeeRole = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Employee']);
        $store = Store::factory()->create();
        $destination = Store::factory()->create();
        $newPeriod = fn (array $data) => $this->send($admin->id, 'POST', '/api/payroll-periods', $data);

        foreach ([false, true] as $reverse) {
            $offset = $reverse ? 8 : 0;
            $left = ['name' => 'Left', 'start_date' => $firstDay->addDays($offset)->toDateString(), 'end_date' => $firstDay->addDays($offset + 3)->toDateString()];
            $right = ['name' => 'Right', 'start_date' => $firstDay->addDays($offset + 3)->toDateString(), 'end_date' => $firstDay->addDays($offset + 6)->toDateString()];
            $this->race('overlapping periods', fn () => $newPeriod($reverse ? $right : $left),
                fn () => $newPeriod($reverse ? $left : $right), 201, 422);
            self::assertSame(1, PayrollPeriod::whereBetween('start_date', [$left['start_date'], $right['start_date']])->count());
        }
        $period = PayrollPeriod::create(['name' => 'Race', 'start_date' => $firstDay->addMonth()->toDateString(),
            'end_date' => $firstDay->addMonth()->endOfMonth()->toDateString(), 'status' => 'open']);
        $newPosition = fn () => Position::create(['name' => 'Payroll '.uniqid(), 'code' => uniqid(), 'hourly_rate' => 25000]);
        $position = $newPosition();
        $person = Employee::factory()->for(User::factory()->for($employeeRole))->for($store)->for($position)
            ->create(['hire_date' => $start]);
        $payload = ['employee_id' => $person->id, 'payroll_store_id' => $store->id, 'payroll_period_id' => $period->id,
            'pay_basis' => 'hourly', 'period_rate' => 20000, 'compensation_reason' => 'Kiểm thử'];
        $generate = fn () => $this->send($admin->id, 'POST', '/api/payrolls', $payload);
        $this->race('duplicate generation', $generate, $generate, 201, 200);
        $row = Payroll::where('employee_id', $person->id)->sole();
        self::assertSame('0', $row->total_salary);
        self::assertSame(1, AuditLog::where('record_id', $row->id)->where('action', 'payrolls.calculated')->count());
        $confirm = fn () => $this->send($admin->id, 'PATCH', '/api/payrolls/'.$row->id, ['status' => 'confirmed', 'review_version' => $row->review_version]);
        $this->race('duplicate confirmation', $confirm, $confirm, 200, 200);
        $pay = fn () => $this->send($admin->id, 'PATCH', '/api/payrolls/'.$row->id, ['status' => 'paid']);
        $this->race('duplicate payment recording', $pay, $pay, 200, 200);
        self::assertSame('paid', $row->refresh()->status);
        $this->assertAudit($row, 'confirmed', 1);
        $this->assertAudit($row, 'paid', 1);

        foreach (['correction', 'leave', 'salary', 'transfer'] as $change) {
            foreach ([true, false] as $changeFirst) {
                $position = $newPosition();
                $employee = Employee::factory()->for(User::factory()->for($employeeRole))->for($store)->for($position)
                    ->create(['hire_date' => $finish]);
                $day = $period->start_date->toDateString();
                $shift = Shift::factory()->for($store)->for($position)->create(['start_time' => '08:00:00', 'end_time' => '12:00:00']);
                $schedule = WorkSchedule::factory()->for($employee)->for($shift)->for($store)->create(['work_date' => $day, 'status' => 'completed']);
                $attendance = Attendance::factory()->for($employee)->for($schedule)->for($shift)->create([
                    'check_in_at' => "$day 01:00:00", 'check_out_at' => "$day 02:00:00",
                ]);
                $row = $this->actingAs($admin)->postJson('/api/payrolls', array_replace($payload, ['employee_id' => $employee->id]))
                    ->assertCreated()->assertJsonPath('data.total_salary', '20000')->json('data');
                $confirm = fn () => $this->send($admin->id, 'PATCH', '/api/payrolls/'.$row['id'], [
                    'status' => 'confirmed', 'review_version' => $row['review_version'],
                ]);

                $leave = LeaveRequest::create([
                    'employee_id' => $employee->id, 'store_id' => $store->id,
                    'start_date' => $period->start_date->copy()->addDay(), 'end_date' => $period->start_date->copy()->addDay(),
                    'total_days' => 1, 'reason' => 'Kiểm thử', 'leave_type' => 'personal', 'status' => 'pending',
                ]);
                $version = $this->actingAs($admin)->getJson("/api/leave-requests/$leave->id")->assertOk()->json('data.version');
                $attendanceVersion = app(AttendanceClock::class)->scheduleVersion($schedule);
                $mutation = match ($change) {
                    'correction' => fn () => $this->send($admin->id, 'PATCH', "/api/attendances/schedules/$schedule->id/correction", [
                        'check_in_at' => $day.'T08:00:00+07:00', 'check_out_at' => $day.'T10:00:00+07:00',
                        'schedule_version' => $attendanceVersion, 'revision' => $attendance->refresh()->revision, 'reason' => 'Kiểm thử',
                    ]),
                    'leave' => fn () => $this->send($admin->id, 'PATCH', "/api/leave-requests/$leave->id/decision", [
                        'action' => 'approve', 'version' => $version, 'reason' => 'Kiểm thử',
                    ]),
                    'salary' => fn () => $this->send($admin->id, 'PATCH', "/api/positions/$position->id", ['hourly_rate' => 30000]),
                    'transfer' => fn () => $this->send($admin->id, 'PATCH', "/api/employees/$employee->id", ['store_id' => $destination->id]),
                };

                $this->race($change, $changeFirst ? $mutation : $confirm, $changeFirst ? $confirm : $mutation, 200, $changeFirst ? 409 : 200);
                $persisted = Payroll::findOrFail($row['id']);
                self::assertSame($changeFirst ? 'draft' : 'confirmed', $persisted->status);
                self::assertSame('20000', $persisted->total_salary);
                self::assertSame(3600, $persisted->calculation_inputs['attendance'][0]['seconds']);
                self::assertSame($store->id, $persisted->store_id);
                $this->assertAudit($persisted, 'confirmed', $changeFirst ? 0 : 1);
                self::assertSame(! $changeFirst, DB::table('payroll_attendance_allocations')->where('payroll_id', $persisted->id)->exists());
                $this->actingAs($admin)->getJson('/api/payrolls/'.$persisted->id)->assertOk()->assertJsonPath('data.source_changed', true);
                if ($change === 'correction') {
                    self::assertSame(7200, $attendance->refresh()->actual_work_seconds);
                    self::assertSame(1, AuditLog::where('record_id', $attendance->id)->where('action', 'attendance.corrected')->count());
                }
                if ($change === 'leave') {
                    self::assertSame('approved', $leave->refresh()->status);
                    self::assertSame(1, AuditLog::where('record_id', $leave->id)->where('action', 'leave_requests.approved')->count());
                }
            }
        }
    }

    private function assertAudit(Payroll $row, string $status, int $count): void
    {
        self::assertSame($count, AuditLog::where('record_id', $row->id)->where('action', 'payrolls.'.$status)->count());
    }

    private function send(int $userId, string $method, string $url, array $data): int
    {
        $response = $this->actingAs(User::findOrFail($userId))->json($method, $url, $data);
        if ($response->status() >= 400) {
            fprintf(STDOUT, "%s %s: %s\n", $method, $url, $response->json('message') ?? '');
        }

        return $response->status();
    }

    private function race(string $case, callable $first, callable $second, int $firstStatus, int $secondStatus): void
    {
        DB::purge();
        [$lead, $follow] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        stream_set_timeout($lead, 15);
        stream_set_timeout($follow, 15);
        $firstPid = pcntl_fork();
        self::assertGreaterThanOrEqual(0, $firstPid);
        if ($firstPid === 0) {
            fclose($follow);
            DB::beginTransaction();
            $status = $first();
            fwrite($lead, "ready\n");
            if (fgets($lead) !== "calling\n") {
                exit(2);
            }
            usleep(300000);
            DB::commit();
            exit($status === $firstStatus ? 0 : 3);
        }

        $secondPid = pcntl_fork();
        self::assertGreaterThanOrEqual(0, $secondPid);
        if ($secondPid === 0) {
            fclose($lead);
            if (fgets($follow) !== "ready\n") {
                exit(4);
            }
            fwrite($follow, "calling\n");
            exit($second() === $secondStatus ? 0 : 5);
        }

        fclose($lead);
        fclose($follow);
        pcntl_waitpid($firstPid, $firstExit);
        pcntl_waitpid($secondPid, $secondExit);
        self::assertSame(0, $firstExit, "$case first transaction");
        self::assertSame(0, $secondExit, "$case second transaction");
    }
}

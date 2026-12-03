<?php

namespace Tests\Integration;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AttendanceMySqlRaceTest extends TestCase
{
    public function test_parallel_punches_serialize_in_mysql(): void
    {
        $this->migrateIsolated();

        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Nhân viên']);
        $user = User::factory()->for($role)->create();
        $store = Store::factory()->create();
        $position = Position::factory()->create(['name' => 'Race '.uniqid(), 'code' => 'R'.uniqid()]);
        $employee = Employee::factory()->for($store)->for($user)->for($position)->create();
        $shift = Shift::factory()->for($store)->for($position)->create(['code' => 'N'.uniqid(), 'start_time' => '22:00:00', 'end_time' => '06:00:00']);
        $schedule = WorkSchedule::factory()->for($store)->for($employee)->for($shift)->create(['work_date' => '2026-12-03']);

        $this->travelTo(now()->parse('2026-12-03 22:07:00 Asia/Ho_Chi_Minh'));
        $this->race($user->id, $schedule->id, 'check-in');
        self::assertSame('in_progress', $schedule->refresh()->status);
        self::assertSame(1, $schedule->attendance()->sole()->revision);

        $this->travelTo(now()->parse('2026-12-04 06:04:00 Asia/Ho_Chi_Minh'));
        $this->race($user->id, $schedule->id, 'check-out');
        $record = Attendance::where('work_schedule_id', $schedule->id)->sole();
        self::assertSame(2, $record->revision);
        self::assertSame(28620, $record->actual_work_seconds);
        self::assertSame('completed', $schedule->refresh()->status);

        $this->actingAs($user->fresh())->getJson('/api/attendances?status=completed')
            ->assertOk()->assertJsonPath('data.0.id', $record->id);
        $this->getJson('/api/attendances?status=absent')->assertOk();
    }

    public function test_mixed_attendance_writes_serialize_on_shared_rows(): void
    {
        $this->migrateIsolated();
        $position = Position::factory()->create(['name' => 'Race '.uniqid(), 'code' => 'R'.uniqid()]);
        $admin = User::factory()->for(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']))->create();
        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Nhân viên']);
        $store = Store::factory()->create();
        $destination = Store::factory()->create();
        $night = Shift::factory()->for($store)->for($position)->create([
            'code' => 'N'.uniqid(), 'start_time' => '22:00:00', 'end_time' => '06:00:00',
        ]);
        $day = Shift::factory()->for($store)->for($position)->create([
            'code' => 'D'.uniqid(), 'start_time' => '06:00:00', 'end_time' => '14:00:00',
        ]);
        $newEmployee = function () use ($role, $store, $position) {
            $user = User::factory()->for($role)->create();

            return Employee::factory()->for($user)->for($store)->for($position)->create();
        };
        $createSchedule = fn ($employee, $shift, $date) => WorkSchedule::factory()
            ->for($employee)->for($shift)->for($store)->create(['work_date' => $date]);

        $employee = $newEmployee();
        $first = $createSchedule($employee, $night, '2026-12-03');
        $next = $createSchedule($employee, $day, '2026-12-04');
        $this->travelTo(now()->parse('2026-12-04 05:30:00 Asia/Ho_Chi_Minh'));
        $this->compete('different schedules', function () use ($first, $employee) {
            WorkSchedule::lockForUpdate()->findOrFail($first->id);
            Employee::lockForUpdate()->findOrFail($employee->id);
        }, fn () => $this->requestPunch($employee->user_id, $first->id, 'check-in'),
            fn () => $this->requestPunch($employee->user_id, $next->id, 'check-in'), 200, 422);
        self::assertSame(1, Attendance::where('employee_id', $employee->id)->count());

        foreach ([
            'reassignment first', 'correction first', 'two corrections', 'transfer first', 'checkout before transfer',
            'deactivation first', 'checkout before deactivation', 'cancel first', 'check-in first', 'account deactivation first',
        ] as $case) {
            $employee = $newEmployee();
            // Isolate shift deactivation per test so earlier schedules do not affect it.
            $shift = $night->replicate();
            $shift->code = 'N'.uniqid();
            $shift->save();
            $schedule = $createSchedule($employee, $shift, '2026-12-03');
            $url = "/api/work-schedules/$schedule->id";
            $attendanceUrl = "/api/attendances/schedules/$schedule->id";
            $lockSchedule = fn () => WorkSchedule::lockForUpdate()->findOrFail($schedule->id);
            $lockEmployee = fn () => Employee::lockForUpdate()->findOrFail($employee->id);
            $lockShift = fn () => Shift::lockForUpdate()->findOrFail($shift->id);
            $punch = fn () => $this->requestPunch($employee->user_id, $schedule->id, 'check-in');
            $checkout = fn () => $this->requestPunch($employee->user_id, $schedule->id, 'check-out');
            $managerRequest = fn ($method, $path, $data = []) => $this->actingAs(User::findOrFail($admin->id))
                ->json($method, $path, $data)->status();
            $transfer = fn () => $managerRequest('PUT', "/api/employees/$employee->id", ['store_id' => $destination->id]);
            $deactivateAccount = fn () => $managerRequest('PUT', "/api/employees/$employee->id", ['is_active' => false]);
            $deactivate = fn () => $managerRequest('POST', "/api/shifts/$shift->id/deactivate");
            $cancel = fn () => $managerRequest('DELETE', $url);
            $replacement = $newEmployee();
            $reassign = fn () => $managerRequest('PUT', $url, ['employee_id' => $replacement->id]);

            $this->travelTo(now()->parse('2026-12-03 22:10:00 Asia/Ho_Chi_Minh'));
            if (in_array($case, ['transfer first', 'checkout before transfer', 'deactivation first', 'checkout before deactivation'], true)) {
                self::assertSame(200, $punch());
            }
            if (! in_array($case, ['cancel first', 'check-in first', 'account deactivation first'], true)) {
                $this->travelTo(now()->parse('2026-12-04 06:05:00 Asia/Ho_Chi_Minh'));
            }
            $snapshot = $this->actingAs($admin)->getJson($attendanceUrl)->assertOk()->json('data.attendance');
            $correction = fn () => $managerRequest('PATCH', $attendanceUrl.'/correction', [
                'schedule_version' => $snapshot['schedule_version'], 'revision' => $snapshot['revision'],
                'check_in_at' => '2026-12-03T22:04:00+07:00', 'check_out_at' => '2026-12-04T06:00:00+07:00',
                'reason' => 'Race correction',
            ]);

            $this->compete($case, ...match ($case) {
                'reassignment first' => [$lockSchedule, $reassign, $correction, 200, 409],
                'correction first' => [$lockSchedule, $correction, $reassign, 200, 422],
                'two corrections' => [$lockSchedule, $correction, $correction, 200, 409],
                'transfer first' => [$lockEmployee, $transfer, $checkout, 422, 200],
                'checkout before transfer' => [$lockEmployee, $checkout, $transfer, 200, 200],
                'deactivation first' => [$lockShift, $deactivate, $checkout, 422, 200],
                'checkout before deactivation' => [$lockShift, $checkout, $deactivate, 200, 200],
                'cancel first' => [$lockSchedule, $cancel, $punch, 200, 422],
                'check-in first' => [$lockSchedule, $punch, $cancel, 200, 422],
                'account deactivation first' => [$lockEmployee, $deactivateAccount, $punch, 200, 403],
            });

            if ($case === 'reassignment first' || $case === 'account deactivation first') {
                self::assertFalse($schedule->attendance()->exists());
            }
            if (in_array($case, ['correction first', 'two corrections'], true)) {
                $record = $schedule->attendance()->sole();
                self::assertSame($employee->id, $record->employee_id);
                self::assertSame(1, AuditLog::where('record_id', $record->id)->where('action', 'attendance.corrected')->count());
            }
        }
    }

    private function migrateIsolated(): void
    {
        if (getenv('ATTENDANCE_MYSQL_RACE') !== '1' || ! function_exists('pcntl_fork')) {
            self::markTestSkipped('Run explicitly on a disposable MySQL database with pcntl.');
        }

        $connection = DB::connection();
        self::assertSame('mysql', $connection->getDriverName());
        self::assertMatchesRegularExpression('/^qlda_phase4b_test(?:_[a-z0-9]+)?$/', $connection->getDatabaseName());
        self::assertStringStartsWith('8.', (string) DB::scalar('select version()'));
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));

    }

    private function race(int $userId, int $scheduleId, string $action): void
    {
        $request = fn () => $this->requestPunch($userId, $scheduleId, $action);
        $this->compete($action, fn () => WorkSchedule::lockForUpdate()->findOrFail($scheduleId), $request, $request, 200, 422);
    }

    private function compete(string $action, callable $lock, callable $firstRequest, callable $secondRequest, int $firstCode, int $secondCode): void
    {
        DB::purge();
        [$holder, $contender] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        stream_set_timeout($holder, 15);
        stream_set_timeout($contender, 15);

        $first = pcntl_fork();
        self::assertNotSame(-1, $first);
        if ($first === 0) {
            fclose($contender);
            try {
                DB::beginTransaction();
                $lock();
                fwrite($holder, "locked\n");
                if (fgets($holder) !== "contending\n") {
                    throw new \RuntimeException('Second request did not start.');
                }
                usleep(750000);
                $status = $firstRequest();
                DB::commit();
                printf("MySQL %s: first HTTP %d\n", $action, $status);
                exit($status === $firstCode ? 0 : 1);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage().PHP_EOL);
                exit(1);
            }
        }

        $second = pcntl_fork();
        self::assertNotSame(-1, $second);
        if ($second === 0) {
            fclose($holder);
            try {
                if (fgets($contender) !== "locked\n") {
                    throw new \RuntimeException('First request never took the row lock.');
                }
                $started = microtime(true);
                fwrite($contender, "contending\n");
                $status = $secondRequest();
                $elapsed = microtime(true) - $started;
                printf("MySQL concurrent %s: second HTTP %d after %.2fs\n", $action, $status, $elapsed);
                exit($status === $secondCode && $elapsed >= .65 ? 0 : 1);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage().PHP_EOL);
                exit(1);
            }
        }

        fclose($holder);
        fclose($contender);
        pcntl_waitpid($first, $firstStatus);
        pcntl_waitpid($second, $secondStatus);
        self::assertSame(0, $firstStatus, "First $action request must succeed.");
        self::assertSame(0, $secondStatus, "Second $action request must wait and return its expected status.");
    }

    private function requestPunch(int $userId, int $scheduleId, string $action): int
    {
        return $this->actingAs(User::findOrFail($userId))
            ->postJson("/api/attendances/schedules/$scheduleId/$action")->getStatusCode();
    }
}

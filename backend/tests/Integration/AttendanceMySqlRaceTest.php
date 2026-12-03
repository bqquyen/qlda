<?php

namespace Tests\Integration;

use App\Models\Attendance;
use App\Models\Employee;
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
        if (getenv('ATTENDANCE_MYSQL_RACE') !== '1' || ! function_exists('pcntl_fork')) {
            self::markTestSkipped('Run explicitly on a disposable MySQL database with pcntl.');
        }

        $connection = DB::connection();
        self::assertSame('mysql', $connection->getDriverName());
        self::assertMatchesRegularExpression('/^qlda_phase4b_test(?:_[a-z0-9]+)?$/', $connection->getDatabaseName());
        self::assertStringStartsWith('8.', (string) DB::scalar('select version()'));
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));

        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Nhân viên']);
        $user = User::factory()->for($role)->create();
        $store = Store::factory()->create();
        $employee = Employee::factory()->for($store)->for($user)->create();
        $shift = Shift::factory()->for($store)->create(['start_time' => '22:00:00', 'end_time' => '06:00:00']);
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

    private function race(int $userId, int $scheduleId, string $action): void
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
                WorkSchedule::lockForUpdate()->findOrFail($scheduleId);
                fwrite($holder, "locked\n");
                if (fgets($holder) !== "contending\n") {
                    throw new \RuntimeException('Second request did not start.');
                }
                usleep(750000);
                $status = $this->requestPunch($userId, $scheduleId, $action);
                DB::commit();
                exit($status === 200 ? 0 : 1);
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
                $status = $this->requestPunch($userId, $scheduleId, $action);
                $elapsed = microtime(true) - $started;
                printf("MySQL concurrent %s: second HTTP %d after %.2fs\n", $action, $status, $elapsed);
                exit($status === 422 && $elapsed >= .65 ? 0 : 1);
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
        self::assertSame(0, $secondStatus, "Second $action request must wait and fail.");
    }

    private function requestPunch(int $userId, int $scheduleId, string $action): int
    {
        return $this->actingAs(User::findOrFail($userId))
            ->postJson("/api/attendances/schedules/$scheduleId/$action")->getStatusCode();
    }
}

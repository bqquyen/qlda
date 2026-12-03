<?php

namespace Tests\Integration;

use App\Models\Attendance;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\WorkSchedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AttendanceMigrationTest extends TestCase
{
    public function test_schedule_version_migration_preserves_populated_attendance(): void
    {
        if (getenv('ATTENDANCE_MYSQL_MIGRATION') !== '1') {
            self::markTestSkipped('Run on an empty disposable MySQL schema.');
        }

        self::assertSame('mysql', DB::getDriverName());
        self::assertSame('qlda_phase4b_test_migration', DB::connection()->getDatabaseName());
        self::assertFalse(Schema::hasTable('work_schedules'), 'This test requires an empty isolated schema.');
        $increment = 'database/migrations/2026_12_03_000003_add_attendance_schedule_version.php';
        $baseline = array_values(array_diff(glob('database/migrations/*.php'), [$increment]));
        self::assertSame(0, Artisan::call('migrate', ['--path' => $baseline, '--force' => true]));

        $employee = Employee::factory()->create();
        $shift = Shift::factory()->for($employee->store)->for($employee->position)->create();
        $schedule = WorkSchedule::factory()->for($employee)->for($shift)->for($employee->store)->create();
        Attendance::factory()->for($employee)->for($schedule)->for($shift)->create([
            'check_in_at' => '2026-12-03 15:00:00', 'check_out_at' => '2026-12-03 23:00:00',
            'scheduled_start_at' => '2026-12-03 15:00:00', 'scheduled_end_at' => '2026-12-03 23:00:00',
            'actual_work_seconds' => 28800, 'revision' => 4,
        ]);
        Attendance::factory()->for($employee)->for($shift)->create(['work_schedule_id' => null]);
        $records = DB::table('attendances')->orderBy('id')->get()->toJson();

        self::assertSame(0, Artisan::call('migrate', ['--path' => [$increment], '--force' => true]));
        self::assertSame(0, $schedule->fresh()->attendance_version);
        self::assertSame($records, DB::table('attendances')->orderBy('id')->get()->toJson());
        $schedule->update(['status' => 'cancelled']);
        self::assertSame(1, $schedule->fresh()->attendance_version);
        self::assertSame(0, Artisan::call('migrate:rollback', ['--path' => [$increment], '--step' => 1, '--force' => true]));
        self::assertFalse(Schema::hasColumn('work_schedules', 'attendance_version'));
        self::assertSame($records, DB::table('attendances')->orderBy('id')->get()->toJson());
        self::assertSame(0, Artisan::call('migrate', ['--path' => [$increment], '--force' => true]));
        self::assertSame(0, $schedule->fresh()->attendance_version);
    }
}

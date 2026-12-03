<?php

use App\Models\Employee;
use App\Models\Shift;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require 'vendor/autoload.php';
$app = require 'bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
$directory = realpath((string) getenv('ATTENDANCE_BROWSER_FIXTURE_DIR'));
if (! $directory || ! str_starts_with($directory, '/tmp/')
    || DB::getDriverName() !== 'sqlite' || realpath(DB::connection()->getDatabaseName()) !== $directory.'/browser.sqlite') {
    fwrite(STDERR, 'Use a seeded temporary SQLite fixture database in /tmp.'.PHP_EOL);
    exit(2);
}
$worker = User::where('email', 'employee@achoen.com')->firstOrFail()->employee;
$other = Employee::factory()->for($worker->store)->for($worker->position)
    ->for(User::factory()->for($worker->user->role)->state(['name' => 'Nhân Viên Thay Ca']))->create();
$night = Shift::where('store_id', $worker->store_id)->where('name', 'Ca tối')->firstOrFail();
$day = Shift::where('store_id', $worker->store_id)->where('name', 'Ca sáng')->firstOrFail();
foreach ([
    [$worker, $night, '2026-12-03'], [$worker, $day, '2026-12-04'], [$worker, $night, '2026-12-02'],
] as [$person, $shift, $date]) {
    $schedule = WorkSchedule::firstOrCreate(['employee_id' => $person->id, 'work_date' => $date], [
        'shift_id' => $shift->id, 'store_id' => $person->store_id, 'status' => 'scheduled',
    ]);
    $ids[] = $schedule->id;
}
echo json_encode(['night' => $ids[0], 'day' => $ids[1], 'stale' => $ids[2], 'replacement' => $other->id]);

<?php

namespace Tests\Integration;

use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Position;
use App\Models\Role;
use App\Models\Shift;
use App\Models\ShiftExchangeRequest;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class WorkforceMySqlRaceTest extends TestCase
{
    public function test_phase4c_mutations_serialize_and_keep_the_persisted_state_consistent(): void
    {
        if (getenv('WORKFORCE_MYSQL_RACE') !== '1' || ! function_exists('pcntl_fork')) {
            self::markTestSkipped('Run explicitly on the disposable MySQL schema with pcntl.');
        }

        self::assertSame('mysql', DB::getDriverName());
        self::assertSame('qlda_phase4c_test', DB::connection()->getDatabaseName());
        self::assertStringStartsWith('8.', (string) DB::scalar('select version()'));
        self::assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->travelTo(now()->parse('2026-12-03T09:00:00+07:00'));
        $store = Store::factory()->create();
        $destination = Store::factory()->create();
        $position = Position::factory()->create(['name' => 'WF race '.uniqid(), 'code' => 'WF'.uniqid()]);
        $shift = Shift::factory()->for($store)->for($position)->create(['code' => 'WFS'.uniqid(), 'start_time' => '09:10:00', 'end_time' => '16:00:00']);
        $admin = User::factory()->for(Role::firstOrCreate(['slug' => 'admin'], ['name' => 'Admin']))->create();
        $role = Role::firstOrCreate(['slug' => 'employee'], ['name' => 'Employee']);
        $person = fn () => Employee::factory()->for(User::factory()->for($role))->for($store)->for($position)->create();
        $slot = fn ($employee, $date) => WorkSchedule::factory()->for($employee)->for($store)->for($shift)->create(['work_date' => $date]);

        foreach ([
            ['approval twice', true, 200, 422],
            ['approval then assignment', true, 200, 422], ['assignment then approval', false, 201, 409],
            ['approval then punch', true, 200, 422], ['punch then approval', false, 200, 409],
            ['approval then cancel', true, 200, 422], ['cancel then approval', false, 200, 422],
        ] as [$case, $approvalFirst, $firstCode, $secondCode]) {
            $employee = $person();
            $schedule = str_contains($case, 'punch') ? $slot($employee, '2026-12-03') : null;
            $id = $this->actingAs($employee->user)->postJson('/api/leave-requests', [
                'start_date' => '2026-12-03', 'end_date' => '2026-12-03', 'leave_type' => 'personal', 'reason' => 'Kiểm thử',
            ])->assertCreated()->json('data.id');
            $url = "/api/leave-requests/$id";
            $version = $this->actingAs($admin)->getJson($url)->assertOk()->json('data.version');
            $approval = fn () => $this->requestAs($admin->id, 'PATCH', "$url/decision", ['action' => 'approve', 'version' => $version, 'reason' => 'Kiểm thử']);
            $other = match (true) {
                str_contains($case, 'assignment') => fn () => $this->requestAs($admin->id, 'POST', '/api/work-schedules', [
                    'employee_id' => $employee->id, 'shift_id' => $shift->id, 'work_date' => '2026-12-03',
                ]),
                str_contains($case, 'punch') => fn () => $this->requestAs($employee->user_id, 'POST', "/api/attendances/schedules/$schedule->id/check-in"),
                str_contains($case, 'cancel') => fn () => $this->requestAs($employee->user_id, 'PATCH', "$url/decision", ['action' => 'cancel']),
                default => $approval,
            };
            $this->race($case, $approvalFirst ? $approval : $other, $approvalFirst ? $other : $approval, $firstCode, $secondCode);
            self::assertSame($approvalFirst ? 'approved' : (str_contains($case, 'cancel') ? 'cancelled' : 'pending'), LeaveRequest::findOrFail($id)->status);
            self::assertSame($approvalFirst ? 1 : 0, AuditLog::where('record_id', $id)->where('action', 'leave_requests.approved')->count());
            if (str_contains($case, 'assignment')) {
                self::assertSame($approvalFirst ? 0 : 1, $employee->workSchedules()->count());
            }
            if ($schedule) {
                self::assertSame($approvalFirst ? 'cancelled' : 'in_progress', $schedule->refresh()->status);
                self::assertSame(! $approvalFirst, $schedule->attendance()->exists());
            }
        }

        foreach ([
            ['two approvals', true, 200, 409],
            ['exchange then punch', true, 200, 422], ['punch then exchange', false, 200, 409],
            ['exchange then schedule edit', true, 200, 200], ['schedule edit then exchange', false, 200, 409],
            ['exchange then account deactivation', true, 200, 200], ['account deactivation then exchange', false, 200, 422],
            ['exchange then transfer', true, 200, 422], ['transfer then exchange', false, 422, 200],
            ['exchange then cancel', true, 200, 422], ['cancel then exchange', false, 200, 422],
        ] as [$case, $approvalFirst, $firstCode, $secondCode]) {
            $first = $person();
            $second = $person();
            $left = $slot($first, '2026-12-03');
            $right = $slot($second, '2026-12-04');
            $url = '/api/shift-exchange-requests';
            $id = $this->actingAs($first->user)->postJson($url, [
                'work_schedule_id' => $left->id, 'target_schedule_id' => $right->id, 'reason' => 'Kiểm thử',
            ])->assertCreated()->json('data.id');
            $version = $this->actingAs($second->user)->getJson("$url/$id")->assertOk()->json('data.version');
            $this->patchJson("$url/$id/decision", ['action' => 'accept', 'version' => $version])->assertOk();
            $version = $this->actingAs($admin)->getJson("$url/$id")->assertOk()->json('data.version');
            $approval = fn () => $this->requestAs($admin->id, 'PATCH', "$url/$id/decision", ['action' => 'approve', 'version' => $version, 'reason' => 'Kiểm thử']);
            if ($case === 'two approvals') {
                // A conflicting accepted row simulates pre-existing duplicate data.
                $clone = ShiftExchangeRequest::findOrFail($id)->replicate();
                $clone->save();
                $clonedVersion = $this->getJson("$url/$clone->id")->assertOk()->json('data.version');
                $other = fn () => $this->requestAs($admin->id, 'PATCH', "$url/$clone->id/decision", ['action' => 'approve', 'version' => $clonedVersion, 'reason' => 'Kiểm thử']);
            } else {
                $other = match (true) {
                    str_contains($case, 'punch') => fn () => $this->requestAs($first->user_id, 'POST', "/api/attendances/schedules/$left->id/check-in"),
                    str_contains($case, 'schedule edit') => fn () => $this->requestAs($admin->id, 'PUT', "/api/work-schedules/$left->id", ['status' => 'cancelled']),
                    str_contains($case, 'deactivation') => fn () => $this->requestAs($admin->id, 'PUT', "/api/employees/$first->id", ['is_active' => false]),
                    str_contains($case, 'transfer') => fn () => $this->requestAs($admin->id, 'PUT', "/api/employees/$first->id", ['store_id' => $destination->id]),
                    default => fn () => $this->requestAs($first->user_id, 'PATCH', "$url/$id/decision", ['action' => 'cancel']),
                };
            }
            $this->race($case, $approvalFirst ? $approval : $other, $approvalFirst ? $other : $approval, $firstCode, $secondCode);
            $approved = $approvalFirst || str_contains($case, 'transfer');
            self::assertSame($approved ? 'approved' : (str_contains($case, 'cancel') ? 'cancelled' : 'accepted'), ShiftExchangeRequest::findOrFail($id)->status);
            self::assertSame($approved ? '2026-12-04' : '2026-12-03', $left->refresh()->work_date->toDateString());
            self::assertSame($approved ? '2026-12-03' : '2026-12-04', $right->refresh()->work_date->toDateString());
            self::assertSame($approved ? 1 : 0, AuditLog::where('record_id', $id)->where('action', 'shift_exchange_requests.approved')->count());
            if (str_contains($case, 'punch')) {
                self::assertSame(! $approvalFirst, Attendance::where('work_schedule_id', $left->id)->exists());
            }
            if ($case === 'two approvals') {
                self::assertSame('accepted', $clone->refresh()->status);
            }
        }

        foreach (['early check-in', 'late checkout', 'correction', 'schedule move'] as $case) {
            foreach ([true, false] as $approvalFirst) {
                $employee = $person();
                $boundaryShift = $shift->replicate()->fill([
                    'code' => 'WFB'.uniqid(),
                    'start_time' => $case === 'early check-in' ? '00:10:00' : '16:00:00',
                    'end_time' => $case === 'early check-in' ? '08:00:00' : '00:00:00',
                ]);
                $boundaryShift->save();
                $schedule = WorkSchedule::factory()->for($employee)->for($store)->for($boundaryShift)->create([
                    'work_date' => $case === 'early check-in' ? '2026-12-07' : '2026-12-05',
                ]);
                $attendanceUrl = "/api/attendances/schedules/$schedule->id";
                $this->travelTo(now()->parse('2026-12-05T16:00:00+07:00'));
                $id = $this->actingAs($employee->user)->postJson('/api/leave-requests', [
                    'start_date' => '2026-12-06', 'end_date' => '2026-12-06', 'leave_type' => 'personal', 'reason' => 'Kiểm thử',
                ])->assertCreated()->json('data.id');
                if ($case === 'late checkout') {
                    $this->postJson("$attendanceUrl/check-in")->assertOk();
                }
                $this->travelTo(now()->parse($case === 'early check-in' ? '2026-12-06T23:50:00+07:00' : '2026-12-06T00:15:00+07:00'));
                $url = "/api/leave-requests/$id";
                $version = $this->actingAs($admin)->getJson($url)->assertOk()->json('data.version');
                $attendance = $this->getJson($attendanceUrl)->assertOk()->json('data.attendance');
                $approval = fn () => $this->requestAs($admin->id, 'PATCH', "$url/decision", ['action' => 'approve', 'version' => $version, 'reason' => 'Kiểm thử']);
                $other = match ($case) {
                    'early check-in' => fn () => $this->requestAs($employee->user_id, 'POST', "$attendanceUrl/check-in"),
                    'late checkout' => fn () => $this->requestAs($employee->user_id, 'POST', "$attendanceUrl/check-out"),
                    'correction' => fn () => $this->requestAs($admin->id, 'PATCH', "$attendanceUrl/correction", [
                        'schedule_version' => $attendance['schedule_version'], 'revision' => $attendance['revision'],
                        'check_in_at' => '2026-12-05T16:00:00+07:00', 'check_out_at' => '2026-12-06T00:15:00+07:00', 'reason' => 'Kiểm thử',
                    ]),
                    'schedule move' => fn () => $this->requestAs($admin->id, 'PUT', "/api/work-schedules/$schedule->id", ['work_date' => '2026-12-06']),
                };
                $secondCode = $approvalFirst && $case === 'late checkout' ? 200
                    : (! $approvalFirst && $case === 'schedule move' ? 409 : 422);
                $this->race($case, $approvalFirst ? $approval : $other, $approvalFirst ? $other : $approval, 200, $secondCode);
                self::assertSame($approvalFirst ? 'approved' : 'pending', LeaveRequest::findOrFail($id)->status);
                self::assertSame($approvalFirst ? 1 : 0, AuditLog::where('record_id', $id)->where('action', 'leave_requests.approved')->count());
                $record = $schedule->refresh()->attendance;
                $persisted = $case === 'late checkout' || (! $approvalFirst && $case !== 'schedule move');
                $completed = $case === 'late checkout' || (! $approvalFirst && $case === 'correction');
                self::assertSame($persisted, $record !== null);
                self::assertSame($completed ? 'completed' : ($persisted ? 'in_progress' : 'scheduled'), $schedule->status);
                if ($completed) {
                    self::assertSame('2026-12-05 17:15:00', $record->check_out_at->toDateTimeString());
                    self::assertSame(! $approvalFirst, app(\App\Services\AttendanceClock::class)
                        ->applyPayrollEligibility(Attendance::whereKey($record->id))->exists());
                }
                if ($case === 'correction' && $record) {
                    self::assertSame(1, AuditLog::where('record_id', $record->id)->where('action', 'attendance.corrected')->count());
                }
                if ($case === 'schedule move') {
                    self::assertSame($approvalFirst ? '2026-12-05' : '2026-12-06', $schedule->work_date->toDateString());
                }
            }
        }

        $shared = $person();
        $colleagueOne = $person();
        $colleagueTwo = $person();
        $this->travelTo(now()->parse('2026-12-03T09:00:00+07:00'));
        $url = '/api/shift-exchange-requests';
        $exchanges = [];
        foreach ([[$colleagueOne, '2026-12-07', '2026-12-08'], [$colleagueTwo, '2026-12-14', '2026-12-15']] as [$peer, $from, $to]) {
            $left = $slot($shared, $from);
            $right = $slot($peer, $to);
            $id = $this->actingAs($shared->user)->postJson($url, [
                'work_schedule_id' => $left->id, 'target_schedule_id' => $right->id, 'reason' => 'Kiểm thử',
            ])->assertCreated()->json('data.id');
            $version = $this->actingAs($peer->user)->getJson("$url/$id")->assertOk()->json('data.version');
            $this->patchJson("$url/$id/decision", ['action' => 'accept', 'version' => $version])->assertOk();
            $version = $this->actingAs($admin)->getJson("$url/$id")->assertOk()->json('data.version');
            $exchanges[] = [$id, $left, $right, $from, $to, $version];
        }
        $approve = fn ($entry) => $this->requestAs($admin->id, 'PATCH', "$url/{$entry[0]}/decision", [
            'action' => 'approve', 'version' => $entry[5], 'reason' => 'Kiểm thử',
        ]);
        $this->race('two exchanges with one employee and disjoint schedules', fn () => $approve($exchanges[0]), fn () => $approve($exchanges[1]), 200, 200);
        foreach ($exchanges as [$id, $left, $right, $from, $to]) {
            self::assertSame('approved', ShiftExchangeRequest::findOrFail($id)->status);
            self::assertSame($to, $left->refresh()->work_date->toDateString());
            self::assertSame($from, $right->refresh()->work_date->toDateString());
            self::assertFalse(Attendance::whereIn('work_schedule_id', [$left->id, $right->id])->exists());
            self::assertSame(1, AuditLog::where('record_id', $id)->where('action', 'shift_exchange_requests.approved')->count());
        }
    }

    private function requestAs(int $user, string $method, string $url, array $data = []): int
    {
        return $this->actingAs(User::findOrFail($user))->json($method, $url, $data)->status();
    }

    private function race(string $case, callable $first, callable $second, int $firstCode, int $secondCode): void
    {
        DB::purge();
        [$lead, $follow] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
        stream_set_timeout($lead, 15);
        stream_set_timeout($follow, 15);
        $firstPid = pcntl_fork();
        self::assertNotSame(-1, $firstPid);
        if ($firstPid === 0) {
            fclose($follow);
            try {
                DB::beginTransaction();
                $status = $first();
                fwrite($lead, "ready\n");
                if (fgets($lead) !== "calling\n") {
                    exit(2);
                }
                usleep(600000);
                DB::commit();
                printf("%s: first HTTP %d\n", $case, $status);
                exit($status === $firstCode ? 0 : 3);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage().PHP_EOL);
                exit(4);
            }
        }
        $secondPid = pcntl_fork();
        self::assertNotSame(-1, $secondPid);
        if ($secondPid === 0) {
            fclose($lead);
            try {
                if (fgets($follow) !== "ready\n") {
                    exit(5);
                }
                fwrite($follow, "calling\n");
                $status = $second();
                printf("%s: second HTTP %d\n", $case, $status);
                exit($status === $secondCode ? 0 : 6);
            } catch (\Throwable $error) {
                fwrite(STDERR, $error->getMessage().PHP_EOL);
                exit(7);
            }
        }
        fclose($lead);
        fclose($follow);
        pcntl_waitpid($firstPid,$a);
        pcntl_waitpid($secondPid,$b);
        self::assertSame(0,$a,"$case: first child");
        self::assertSame(0,$b,"$case: second child");
    }
}

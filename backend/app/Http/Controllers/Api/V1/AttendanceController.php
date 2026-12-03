<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\AttendanceCorrectionRequest;
use App\Http\Requests\Api\V1\AttendanceListRequest;
use App\Http\Resources\AttendanceResource;
use App\Models\Store;
use App\Models\User;
use App\Models\WorkSchedule;
use App\Policies\AttendancePolicy;
use App\Services\AttendanceClock;
use App\Services\AttendanceService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

class AttendanceController extends BaseController
{
    public function __construct(
        private AttendancePolicy $policy,
        private AttendanceClock $clock,
        private AttendanceService $service,
    ) {}

    private function relations(): array
    {
        return [
            'attendance' => fn ($query) => $query->select('attendances.*')
                ->selectSub($this->clock->overlappingIntervals()->limit(1), 'has_actual_overlap')
                ->selectSub($this->clock->overlappingApprovedLeave()->limit(1), 'has_approved_leave_overlap'),
            'shift',
            'store' => fn ($query) => $query->withTrashed()->select(['id', 'name', 'is_active', 'deleted_at']),
            'employee' => fn ($query) => $query->withTrashed()->select(['id', 'user_id', 'store_id', 'employee_code', 'is_active', 'deleted_at']),
            'employee.user' => fn ($query) => $query->withTrashed()->select(['id', 'name']),
        ];
    }

    public function index(AttendanceListRequest $request)
    {
        $user = $request->user();
        $filters = $request->validated();
        $now = $this->clock->now();
        $end = $now->setTimezone(config('attendance.timezone'));
        $query = $this->scoped($user)
            ->whereBetween('work_schedules.work_date', [
                $filters['start_date'] ?? $end->subDays(29)->toDateString(),
                $filters['end_date'] ?? $end->toDateString(),
            ]);

        if (! empty($filters['store_id'])) {
            $query->where('work_schedules.store_id', $filters['store_id']);
        }
        if (! empty($filters['status'])) {
            $this->clock->applyStatus($query, $filters['status'], $now);
        }
        $direction = $filters['direction'] ?? 'desc';
        if (! empty($filters['search']) || ($filters['sort'] ?? null) === 'employee_code') {
            $query->join('employees', 'employees.id', '=', 'work_schedules.employee_id');
            if (! empty($filters['search'])) {
                $term = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
                $query->join('users', 'users.id', '=', 'employees.user_id')
                    ->where(fn (Builder $builder) => $builder
                        ->whereRaw("employees.employee_code LIKE ? ESCAPE '!'", [$term])
                        ->orWhereRaw("users.name LIKE ? ESCAPE '!'", [$term]));
            }
            if (($filters['sort'] ?? null) === 'employee_code') {
                $query->orderBy('employees.employee_code', $direction);
            }
        }

        $page = $query->orderBy('work_schedules.work_date', $direction)->orderBy('work_schedules.id', $direction)
            ->paginate($filters['per_page'] ?? 15)->withQueryString();

        return $this->paginatedResponse($page, fn (WorkSchedule $schedule) => new AttendanceResource($schedule, $now));
    }

    public function stores(Request $request)
    {
        $user = $request->user();
        abort_unless($this->policy->viewAny($user) && ($user->isAdmin() || $user->isManager()), 403);

        return $this->successResponse(Store::withTrashed()
            ->when($user->isManager(), fn (Builder $query) => $query->whereKey($user->employee->store_id))
            ->orderBy('name')->get(['id', 'name']));
    }

    public function show(Request $request, WorkSchedule $schedule)
    {
        abort_unless($this->policy->view($request->user(), $schedule), 403);
        abort_if($schedule->status === 'cancelled', 404);
        $schedule->load($this->relations());
        $now = $this->clock->now();

        return $this->successResponse([
            'attendance' => new AttendanceResource($schedule, $now),
            'can_correct' => $this->policy->correct($request->user(), $schedule) && $this->service->canCorrect($schedule, $now),
        ]);
    }

    public function current(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isEmployee() && $this->policy->viewAny($user), 403);
        $now = $this->clock->now();
        $local = $now->setTimezone(config('attendance.timezone'));
        $today = $local->toDateString();
        $nearby = $this->scoped($user)->whereBetween('work_date', [
            $local->subDay()->toDateString(), $local->addDay()->toDateString(),
        ])->orderBy('work_date')->get();

        $schedule = $nearby->first(fn (WorkSchedule $row) => $this->service->canPunch($row, $now, true))
            ?? $nearby->first(fn (WorkSchedule $row) => $this->service->canPunch($row, $now, false))
            ?? $nearby->first(fn (WorkSchedule $row) => $this->clock->interval($row)[1]->gt($now))
            ?? $nearby->last(fn (WorkSchedule $row) => $row->work_date->toDateString() === $today)
            ?? $this->scoped($user)->where('work_date', '>', $today)->orderBy('work_date')->first()
            ?? $nearby->last(fn (WorkSchedule $row) => $this->clock->record($row)?->check_in_at !== null);

        return $this->successResponse([
            'server_time' => $now->toIso8601String(),
            'attendance' => $schedule ? new AttendanceResource($schedule, $now) : null,
            'can_check_in' => $schedule !== null && $this->service->canPunch($schedule, $now, false),
            'can_check_out' => $schedule !== null && $this->service->canPunch($schedule, $now, true),
            'check_in_opens_at' => $schedule ? $this->clock->opensAt($this->clock->interval($schedule)[0])->toIso8601String() : null,
            'check_out_closes_at' => $schedule ? $this->clock->closesAt($this->clock->interval($schedule)[1])->toIso8601String() : null,
        ]);
    }

    public function checkIn(Request $request, WorkSchedule $schedule)
    {
        return $this->punch($request, $schedule, false);
    }

    public function checkOut(Request $request, WorkSchedule $schedule)
    {
        return $this->punch($request, $schedule, true);
    }

    public function correct(AttendanceCorrectionRequest $request, WorkSchedule $schedule)
    {
        $updated = $this->service->correct($request->user(), $schedule->id, $request->validated(), $request->ip());

        return $this->successResponse(new AttendanceResource($updated->load($this->relations()), $this->clock->now()));
    }

    private function punch(Request $request, WorkSchedule $schedule, bool $checkout)
    {
        abort_unless($this->policy->punch($request->user(), $schedule), 403);
        abort_if($request->all() !== [], 422, 'Thao tác chấm công không nhận dữ liệu thời gian hoặc nhân viên.');
        $updated = $this->service->punch($request->user(), $schedule->id, $checkout);

        return $this->successResponse(new AttendanceResource($updated->load($this->relations()), $this->clock->now()));
    }

    private function scoped(User $user): Builder
    {
        abort_unless($this->policy->viewAny($user), 403);

        return WorkSchedule::query()->select('work_schedules.*')->with($this->relations())
            ->where('work_schedules.status', '!=', 'cancelled')
            ->when($user->isManager(), fn (Builder $query) => $query->where('work_schedules.store_id', $user->employee->store_id))
            ->when($user->isEmployee(), fn (Builder $query) => $query->where('work_schedules.employee_id', $user->employee->id));
    }
}

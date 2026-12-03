<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\ScheduleEmployeeResource;
use App\Support\AssignmentReferences;
use App\Models\Employee;
use App\Models\Shift;
use App\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkScheduleController extends BaseController
{
    private const CALENDAR_EVENT_LIMIT = 5000;

    public function index(Request $request)
    {
        Gate::authorize('viewAny', WorkSchedule::class);

        $query = WorkSchedule::query();
        if ($request->user()->isManager()) {
            $query->where('store_id', $request->user()->employee?->store_id);
        }

        return $this->listing($request, $query);
    }

    public function personal(Request $request)
    {
        abort_unless($request->user()->employee, 403);

        return $this->listing($request, WorkSchedule::where('employee_id', $request->user()->employee->id));
    }

    private function listing(Request $request, Builder $query)
    {
        $filters = $request->validate([
            'calendar' => ['sometimes', 'boolean'],
            'start_date' => [Rule::requiredIf(fn () => $request->boolean('calendar')), 'date_format:Y-m-d'],
            'end_date' => [Rule::requiredIf(fn () => $request->boolean('calendar')), 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'work_date' => ['sometimes', 'date_format:Y-m-d'],
            'employee_id' => ['sometimes', 'integer'],
            'store_id' => ['sometimes', 'integer'],
            'shift_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', 'string'],
            'sort' => ['sometimes', Rule::in(['work_date', 'created_at', 'status', 'id'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        foreach (['work_date', 'employee_id', 'store_id', 'shift_id', 'status'] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        $calendar = $request->boolean('calendar');
        if ($calendar) {
            $start = Carbon::parse($filters['start_date']);
            $end = Carbon::parse($filters['end_date']);
            if ($start->diffInDays($end) >= 42) {
                throw ValidationException::withMessages(['end_date' => 'Chỉ có thể xem tối đa 42 ngày trên lịch.']);
            }

            $query->where(function (Builder $dates) use ($start, $end) {
                $dates->whereBetween('work_date', [$start->toDateString(), $end->toDateString()])
                    ->orWhere(function (Builder $overnight) use ($start) {
                        $overnight->where('work_date', $start->copy()->subDay()->toDateString())
                            ->whereHas('shift', fn (Builder $shift) => $shift->whereColumn('end_time', '<', 'start_time')
                                ->where('end_time', '>', '00:00:00'));
                    });
            });
        } elseif (isset($filters['start_date'])) {
            $query->where('work_date', '>=', $filters['start_date']);
        }
        if (! $calendar && isset($filters['end_date'])) {
            $query->where('work_date', '<=', $filters['end_date']);
        }
        if ($request->boolean('only_active')) {
            $query->whereHas('employee', fn (Builder $employees) => $employees->where('is_active', true));
        }

        $query->with(['employee.user', 'shift', 'store'])
            ->orderBy($filters['sort'] ?? 'work_date', $filters['direction'] ?? 'asc')
            ->orderBy('id');

        if ($calendar) {
            $events = $query->limit(self::CALENDAR_EVENT_LIMIT + 1)->get();
            if ($events->count() > self::CALENDAR_EVENT_LIMIT) {
                throw ValidationException::withMessages(['calendar' => 'Quá nhiều ca làm. Hãy thu hẹp khoảng thời gian hoặc chọn bộ lọc.']);
            }

            return $this->successResponse($events->map($this->scheduleData(...)));
        }

        return $this->paginatedResponse($query->paginate($filters['per_page'] ?? 20)->withQueryString(), $this->scheduleData(...));
    }

    public function show(WorkSchedule $schedule)
    {
        Gate::authorize('view', $schedule);

        return $this->successResponse($this->scheduleData($schedule->load(['employee.user', 'shift', 'store'])));
    }

    public function store(Request $request)
    {
        Gate::authorize('create', WorkSchedule::class);
        $data = $request->validate($this->assignmentRules());

        $schedule = DB::transaction(fn () => $this->assign($request, $data), 3);

        return $this->successResponse($this->scheduleData($schedule), 201, 'Phân công ca làm thành công');
    }

    public function update(Request $request, WorkSchedule $schedule)
    {
        Gate::authorize('update', $schedule);
        $data = $request->validate($this->assignmentRules('sometimes'));

        $schedule = DB::transaction(function () use ($request, $schedule, $data) {
            $schedule = WorkSchedule::lockForUpdate()->findOrFail($schedule->id);
            Gate::authorize('update', $schedule);

            return $this->assign($request, $data, $schedule);
        }, 3);

        return $this->successResponse($this->scheduleData($schedule), message: 'Phân công ca làm đã được cập nhật');
    }

    public function destroy(WorkSchedule $schedule)
    {
        Gate::authorize('delete', $schedule);

        return DB::transaction(function () use ($schedule) {
            $schedule = WorkSchedule::lockForUpdate()->findOrFail($schedule->id);
            Gate::authorize('delete', $schedule);

            $this->assertEditable($schedule);
            $schedule->update(['status' => 'cancelled']);

            return $this->successResponse($schedule, message: 'Lịch làm việc đã được hủy');
        }, 3);
    }

    public function bulkStore(Request $request)
    {
        Gate::authorize('create', WorkSchedule::class);
        $rules = ['assignments' => ['required', 'array', 'max:100']];
        foreach ($this->assignmentRules() as $field => $fieldRules) {
            $rules['assignments.*.'.$field] = $fieldRules;
        }
        $assignments = $request->validate($rules)['assignments'];

        return DB::transaction(function () use ($request, $assignments) {
            $successes = [];
            $errors = [];
            foreach ($assignments as $assignment) {
                try {
                    $schedule = $this->assign($request, $assignment);
                    $successes[] = [...$assignment, 'schedule_id' => $schedule->id];
                } catch (ValidationException $exception) {
                    $errors[] = [...$assignment, 'message' => $exception->getMessage()];
                }
            }

            return $this->successResponse([
                'successes' => $successes,
                'errors' => $errors,
                'total' => count($assignments),
                'success_count' => count($successes),
                'error_count' => count($errors),
            ]);
        }, 3);
    }

    private function assignmentRules(string $presence = 'required'): array
    {
        return [
            'employee_id' => [$presence, 'integer', Rule::exists('employees', 'id')->whereNull('deleted_at')],
            'shift_id' => [$presence, 'integer', Rule::exists('shifts', 'id')->whereNull('deleted_at')],
            'work_date' => [$presence, 'date_format:Y-m-d'],
            'status' => ['sometimes', Rule::in(['scheduled', 'cancelled'])],
        ];
    }

    private function assertEditable(WorkSchedule $schedule): void
    {
        if (! in_array($schedule->status, ['scheduled', 'cancelled'], true)
            || $schedule->check_in_time !== null || $schedule->check_out_time !== null
            || $schedule->attendance()->exists()
            || DB::table('shift_exchange_requests')->where('work_schedule_id', $schedule->id)->exists()) {
            throw ValidationException::withMessages(['status' => 'Không thể thay đổi lịch đã có dữ liệu chấm công hoặc đổi ca.']);
        }
    }

    private function assign(Request $request, array $data, ?WorkSchedule $schedule = null): WorkSchedule
    {
        // Lock a stable row even when the employee has no assignments yet.
        $employee = Employee::lockForUpdate()->find($data['employee_id'] ?? $schedule?->employee_id);
        $shift = Shift::lockForUpdate()->find($data['shift_id'] ?? $schedule?->shift_id);
        $manager = $request->user()->isManager();

        if ($manager) {
            $storeId = $request->user()->employee?->store_id;
            abort_unless($storeId !== null && $employee?->store_id === $storeId && $shift?->store_id === $storeId, 403);
        }

        if (! $employee?->is_active) {
            throw ValidationException::withMessages(['employee_id' => 'Không thể phân công cho nhân viên không hoạt động']);
        }
        if (! $shift?->is_active) {
            throw ValidationException::withMessages(['shift_id' => 'Không thể phân công ca làm không hoạt động']);
        }
        if ($employee->store_id !== $shift->store_id) {
            throw ValidationException::withMessages(['employee_id' => 'Nhân viên không thuộc cửa hàng của ca làm này']);
        }

        if ($schedule) {
            $this->assertEditable($schedule);
        }

        AssignmentReferences::lockStore($shift->store_id);
        AssignmentReferences::lockPosition($shift->position_id);

        $date = Carbon::parse($data['work_date'] ?? $schedule?->work_date)->startOfDay();
        $day = $date->toDateString();
        $status = $data['status'] ?? $schedule?->status ?? 'scheduled';
        $existing = WorkSchedule::where('employee_id', $employee->id)
            ->whereBetween('work_date', [$date->copy()->subDay()->toDateString(), $date->copy()->addDay()->toDateString()])
            ->when($schedule, fn (Builder $query) => $query->whereKeyNot($schedule->id))
            ->lockForUpdate()->get();
        $existing->load('shift');

        [$start, $end] = $shift->intervalOn($day);
        foreach ($existing as $other) {
            $otherDay = $other->work_date->toDateString();
            if ($otherDay === $day && $other->shift_id === $shift->id) {
                throw ValidationException::withMessages(['work_date' => 'Nhân viên đã được phân công ca làm vào ngày này']);
            }
            if ($status !== 'cancelled' && $other->status !== 'cancelled' && $other->shift) {
                [$otherStart, $otherEnd] = $other->shift->intervalOn($otherDay);
                if ($start < $otherEnd && $otherStart < $end) {
                    throw ValidationException::withMessages(['work_date' => 'Ca làm trùng lặp với ca làm đã có: '.$other->shift->name]);
                }
            }
            if ($otherDay === $day) {
                throw ValidationException::withMessages(['work_date' => 'Nhân viên đã được phân công ca làm vào ngày này']);
            }
        }

        $schedule ??= new WorkSchedule;
        $schedule->fill([...$data, 'store_id' => $shift->store_id, 'work_date' => $day, 'status' => $status])->save();

        return $schedule->load(['employee.user', 'shift', 'store']);
    }

    private function scheduleData(WorkSchedule $schedule): array
    {
        return [
            ...$schedule->attributesToArray(),
            'work_date' => $schedule->work_date->toDateString(),
            'employee' => $schedule->employee ? new ScheduleEmployeeResource($schedule->employee) : null,
            'shift' => $schedule->shift,
            'store' => $schedule->store,
        ];
    }
}

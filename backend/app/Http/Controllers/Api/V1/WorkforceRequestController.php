<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\WorkforceActionRequest;
use App\Http\Resources\WorkforceRequestResource;
use App\Models\AuditLog;
use App\Models\LeaveRequest;
use App\Models\ShiftExchangeRequest;
use App\Models\Store;
use App\Models\WorkSchedule;
use App\Policies\WorkforceRequestPolicy;
use App\Services\WorkforceRequests;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

abstract class WorkforceRequestController extends BaseController
{
    protected const MODEL = LeaveRequest::class;

    public function __construct(protected WorkforceRequests $service, private WorkforceRequestPolicy $policy) {}

    public function index(Request $request)
    {
        $leave = static::MODEL === LeaveRequest::class;
        $filters = $request->validate([
            'status' => ['nullable', Rule::in(['pending', 'accepted', 'approved', 'rejected', 'declined', 'cancelled'])],
            'store_id' => ['nullable', 'integer', 'min:1'], 'search' => ['nullable', 'string', 'max:100'],
            'start_date' => ['nullable', 'date_format:Y-m-d'], 'end_date' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:start_date'],
            'leave_type' => ['nullable', 'in:annual,sick,personal,unpaid,other'],
            'direction' => ['nullable', 'in:incoming,outgoing'],
            'sort' => ['nullable', 'in:asc,desc'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]);
        $user = $request->user();
        $query = $this->policy->scope(static::MODEL::query(), $user)->with($this->relations());
        foreach (['status', 'store_id', ...($leave ? ['leave_type'] : [])] as $field) {
            if (isset($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }
        if (isset($filters['start_date'])) {
            $query->whereDate($leave ? 'end_date' : 'created_at', '>=', $filters['start_date']);
        }
        if (isset($filters['end_date'])) {
            $query->whereDate($leave ? 'start_date' : 'created_at', '<=', $filters['end_date']);
        }
        if (! $leave && $user->isEmployee() && isset($filters['direction'])) {
            $query->where($filters['direction'] === 'incoming' ? 'to_employee_id' : 'from_employee_id', $user->employee->id);
        }
        if (isset($filters['search'])) {
            $term = '%'.strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $person = fn (Builder $employee) => $employee->withTrashed()->where(fn (Builder $name) => $name
                ->whereRaw("employee_code LIKE ? ESCAPE '!'", [$term])
                ->orWhereHas('user', fn (Builder $account) => $account->withTrashed()->whereRaw("name LIKE ? ESCAPE '!'", [$term])));
            $query->where(fn (Builder $scope) => $leave ? $scope->whereHas('employee', $person)
                : $scope->whereHas('fromEmployee', $person)->orWhereHas('toEmployee', $person));
        }
        $sort = $filters['sort'] ?? 'desc';

        return $this->paginatedResponse($query->orderBy('created_at', $sort)->orderBy('id', $sort)
            ->paginate($filters['per_page'] ?? 15)->withQueryString(), fn ($row) => new WorkforceRequestResource($row));
    }

    public function stores(Request $request)
    {
        $user = $request->user();
        abort_unless($user->isAdmin() || $user->isManager(), 403);

        return $this->successResponse(Store::withTrashed()->when($user->isManager(),
            fn (Builder $query) => $query->whereKey($user->employee->store_id))->orderBy('name')->get(['id', 'name']));
    }

    public function store(WorkforceActionRequest $request)
    {
        $record = static::MODEL === LeaveRequest::class
            ? $this->service->leave($request->user(), $request->validated())
            : $this->service->exchange($request->user(), $request->validated());

        return $this->successResponse(new WorkforceRequestResource($record->load($this->relations())), 201);
    }

    public function show(Request $request, string $record)
    {
        return $this->detail($request, $this->find($request, $record));
    }

    public function decide(WorkforceActionRequest $request, string $record)
    {
        $updated = $this->service->decide($request->user(), $this->find($request, $record), $request->validated(), $request->ip());

        return $this->detail($request, $updated);
    }

    protected function optionsQuery(int $store): Builder
    {
        $now = now(config('attendance.timezone'));

        return WorkSchedule::with(['shift', 'employee.user'])->where('store_id', $store)->where('status', 'scheduled')
            ->whereNull('check_in_time')->whereNull('check_out_time')->whereDoesntHave('attendance')
            ->whereBetween('work_date', [$now->toDateString(), $now->copy()->addDays(60)->toDateString()])
            ->whereHas('shift', fn ($q) => $q->where('is_active', true)->whereNull('deleted_at')
                ->where(fn ($time) => $time->where('start_time', '>', $now->toTimeString())
                    ->orWhere('work_schedules.work_date', '>', $now->toDateString())))
            ->whereHas('employee', fn ($q) => $q->where('is_active', true)->where('store_id', $store)
                ->whereHas('user', fn ($u) => $u->whereHas('role', fn ($r) => $r->where('slug', 'employee'))))
            ->whereNotExists(fn ($active) => $active->selectRaw('1')->from('shift_exchange_requests')
                ->whereNull('deleted_at')->whereIn('status', ['pending', 'accepted'])
                ->where(fn ($schedule) => $schedule->whereColumn('work_schedule_id', 'work_schedules.id')
                    ->orWhereColumn('target_schedule_id', 'work_schedules.id')))
            ->orderBy('work_date')->orderBy('id');
    }

    private function find(Request $request, string $key): LeaveRequest|ShiftExchangeRequest
    {
        abort_unless(ctype_digit($key), 404);
        $record = static::MODEL::findOrFail($key);
        abort_unless($this->policy->view($request->user(), $record), 403);

        return $record;
    }

    private function relations(): array
    {
        $people = static::MODEL === LeaveRequest::class ? ['employee'] : ['fromEmployee', 'toEmployee'];
        $actor = fn ($query) => $query->withTrashed()->select(['id', 'name']);
        $relations = ['store', 'approvedBy' => $actor];
        foreach ($people as $relation) {
            $relations[$relation] = fn ($query) => $query->withTrashed()->select(['id', 'user_id', 'employee_code']);
            $relations[$relation.'.user'] = $actor;
        }

        return $relations;
    }

    private function detail(Request $request, LeaveRequest|ShiftExchangeRequest $record)
    {
        $user = $request->user();
        $leave = $record instanceof LeaveRequest;
        $pending = in_array($record->status, ['pending', 'accepted'], true);
        if ($leave) {
            $schedules = $pending ? $this->service->leaveSchedules($record) : collect();
            $version = $this->service->leaveVersion($record, $schedules);
            $preview = $schedules->map($this->service->snapshot(...))->all();
        } else {
            $record->load(['workSchedule.shift', 'workSchedule.attendance', 'targetSchedule.shift', 'targetSchedule.attendance']);
            $schedules = collect([$record->workSchedule, $record->targetSchedule])->filter()->values();
            $version = $this->service->exchangeVersion($record, $schedules);
            $preview = $record->schedule_history['before'] ?? [];
        }
        $scope = fn ($rows) => array_values(array_filter($rows, fn ($row) => ! $user->isManager() || $row['store_id'] === $user->employee->store_id));
        $history = $record->schedule_history ?? [];
        foreach ($history as $phase => $rows) {
            $history[$phase] = $scope($rows);
        }
        $review = $this->policy->review($user, $record, $schedules)
            && (! $leave || ! $user->isManager() || $record->employee?->store_id === $user->employee->store_id);
        $audit = AuditLog::where('record_id', $record->id)->where('table_name', $record->getTable())
            ->with(['user' => fn ($q) => $q->withTrashed()->select(['id', 'name'])])->orderBy('id')->get();
        $id = $user->employee?->id;
        $owner = $leave ? $record->employee_id : $record->from_employee_id;

        return $this->successResponse([
            'request' => new WorkforceRequestResource($record->load($this->relations())),
            'version' => $version, 'preview' => $scope($preview), 'schedule_history' => $history,
            'can_review' => $review && ($leave ? $record->status === 'pending' : $record->status === 'accepted' && $record->target_schedule_id !== null),
            'requires_admin' => $pending && $user->isManager() && ! $review,
            'can_cancel' => $pending && $user->isEmployee() && $id === $owner,
            'can_respond' => ! $leave && $record->target_schedule_id !== null && $record->status === 'pending' && $user->isEmployee() && $id === $record->to_employee_id,
            'audit' => $audit->map(fn ($entry) => [
                'status' => $entry->new_values['status'], 'reason' => $entry->new_values['reason'],
                'actor' => $entry->user?->name, 'at' => $entry->created_at->toIso8601String(),
            ]),
        ]);
    }
}

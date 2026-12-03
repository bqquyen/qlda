<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Requests\Api\V1\ShiftStoreRequest;
use App\Http\Requests\Api\V1\ShiftUpdateRequest;
use App\Models\Shift;
use App\Support\AssignmentReferences;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ShiftController extends BaseController
{
    /**
     * Display a listing of shifts with search, filtering, sorting, and pagination.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Shift::class);

        $filters = $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
            'store_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', Rule::in(['active', 'inactive'])],
            'sort' => ['sometimes', Rule::in(['name', 'code', 'start_time', 'created_at', 'id'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Shift::with(['store', 'position']);
        if ($request->user()->isManager()) {
            $query->where('store_id', $request->user()->employee?->store_id);
        }

        // Search filter
        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhereHas('store', fn ($store) => $store->where('name', 'like', "%{$search}%"));
            });
        }

        // Store filter
        if ($request->filled('store_id')) {
            $query->where('store_id', $request->get('store_id'));
        }

        // Status filter
        if ($request->filled('status')) {
            $query->where('is_active', $request->get('status') === 'active');
        }

        return $this->paginatedResponse($query
            ->orderBy($filters['sort'] ?? 'created_at', $filters['direction'] ?? 'desc')
            ->orderBy('id')->paginate($filters['per_page'] ?? 15)->withQueryString());
    }

    /**
     * Retrieve shift details.
     */
    public function show(Shift $shift)
    {
        Gate::authorize('view', $shift);

        return $this->successResponse($shift->load(['store', 'position']));
    }

    /**
     * Create a new shift.
     */
    public function store(ShiftStoreRequest $request)
    {
        Gate::authorize('create', Shift::class);

        $validated = $request->validated();
        foreach (['start_time', 'end_time'] as $field) {
            if (isset($validated[$field]) && strlen($validated[$field]) === 5) {
                $validated[$field] .= ':00';
            }
        }

        return DB::transaction(function () use ($validated) {
            AssignmentReferences::lockStore($validated['store_id']);
            AssignmentReferences::lockPosition($validated['position_id'] ?? null);
            $shift = new Shift($validated);
            $shift->break_minutes ??= 0;
            $this->validateDuration($shift);
            $shift->save();

            return $this->successResponse($shift->refresh()->load(['store', 'position']), 201, 'Ca lam da duoc tao thanh cong');
        }, 3);
    }

    /**
     * Update a shift.
     */
    public function update(ShiftUpdateRequest $request, Shift $shift)
    {
        Gate::authorize('update', $shift);

        $validated = $request->validated();

        return DB::transaction(function () use ($request, $shift, $validated) {
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            Gate::authorize('update', $shift);
            abort_if($request->user()->isManager() && isset($validated['store_id'])
                && (int) $validated['store_id'] !== $shift->store_id, 403);

            foreach (['start_time', 'end_time'] as $field) {
                if (isset($validated[$field]) && strlen($validated[$field]) === 5) {
                    $validated[$field] .= ':00';
                }
            }
            $shift->fill($validated);
            $shift->break_minutes ??= 0;
            $this->validateDuration($shift);
            if ($shift->isDirty(['store_id', 'start_time', 'end_time']) && $shift->workSchedules()->exists()) {
                throw ValidationException::withMessages(['start_time' => 'Không thể đổi giờ hoặc cửa hàng của ca đã được phân công.']);
            }
            if ($shift->isDirty('store_id')) {
                AssignmentReferences::lockStore($shift->store_id);
            }
            if ($shift->isDirty('position_id')) {
                AssignmentReferences::lockPosition($shift->position_id);
            }
            $shift->save();

            return $this->successResponse($shift->load(['store', 'position']), message: 'Ca lam da duoc cap nhat thanh cong');
        }, 3);
    }

    /**
     * Activate a shift.
     */
    public function activate(Shift $shift)
    {
        Gate::authorize('update', $shift);

        return DB::transaction(function () use ($shift) {
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            Gate::authorize('update', $shift);
            AssignmentReferences::lockStore($shift->store_id);
            AssignmentReferences::lockPosition($shift->position_id);
            $shift->update(['is_active' => true]);

            return $this->successResponse($shift->load(['store', 'position']), message: 'Ca lam da duoc kich hoat');
        }, 3);
    }

    /**
     * Deactivate a shift.
     */
    public function deactivate(Shift $shift)
    {
        Gate::authorize('update', $shift);

        return DB::transaction(function () use ($shift) {
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            Gate::authorize('update', $shift);
            if ($shift->workSchedules()->where('status', 'scheduled')->exists()) {
                return $this->errorResponse('Không thể vô hiệu hóa ca làm đang được phân công', 422);
            }

            if ($shift->workSchedules()->withUnresolvedPunch()->exists()) {
                throw ValidationException::withMessages(['shift' => 'Hãy đối soát ca chưa chấm công ra trước khi vô hiệu hóa ca làm.']);
            }

            $shift->update(['is_active' => false]);

            return $this->successResponse($shift->load(['store', 'position']), message: 'Ca lam da duoc vo hieu hoa');
        }, 3);
    }

    /**
     * Delete a shift.
     */
    public function destroy(Shift $shift)
    {
        Gate::authorize('delete', $shift);

        return DB::transaction(function () use ($shift) {
            $shift = Shift::lockForUpdate()->findOrFail($shift->id);
            Gate::authorize('delete', $shift);
            if ($shift->workSchedules()->exists()) {
                return $this->errorResponse('Không thể xóa ca làm đã được phân công', 422);
            }

            $shift->delete();

            return $this->successResponse(null, message: 'Ca lam da duoc xoa thanh cong');
        }, 3);
    }

    private function validateDuration(Shift $shift): void
    {
        if ($shift->durationMinutes() <= 0) {
            throw ValidationException::withMessages(['end_time' => 'Giờ làm việc phải dài hơn thời gian nghỉ.']);
        }
    }
}

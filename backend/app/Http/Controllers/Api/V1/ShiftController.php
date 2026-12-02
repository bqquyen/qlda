<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\BaseController;
use App\Http\Requests\Api\V1\ShiftStoreRequest;
use App\Http\Requests\Api\V1\ShiftUpdateRequest;
use App\Models\Shift;
use App\Policies\ShiftPolicy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Shift Management API Controller
 *
 * Follows Laravel conventions:
 * - Form Requests for validation
 * - API Resources for consistent responses
 * - Policies for authorization
 * - Eloquent relationships
 * - Database transactions where needed
 */
class ShiftController extends BaseController
{
    protected $policyClass = ShiftPolicy::class;

    public function __construct()
    {
        // Middleware applied at route level in routes/api.php
    }

    /**
     * Display a listing of shifts with search, filtering, sorting, and pagination.
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', Shift::class);

        $query = Shift::with(['store', 'position']);

        // Search filter
        if ($request->filled('search')) {
            $search = $request->get('search');
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%")
                    ->orWhere('stores.name', 'like', "%{$search}%");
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

        // Sorting
        $sortBy = $request->get('sort', 'created_at');
        $direction = $request->get('direction', 'desc');
        $query->orderBy($sortBy, $direction);

        $perPage = $request->get('per_page', 15);
        $shifts = $query->paginate($perPage);

        return response()->json([
            'success' => true,
            'data' => $shifts->items(),
            'meta' => [
                'total' => $shifts->total(),
                'per_page' => $shifts->perPage(),
                'current_page' => $shifts->currentPage(),
                'last_page' => $shifts->lastPage(),
                'next_page_url' => $shifts->nextPageUrl(),
                'prev_page_url' => $shifts->previousPageUrl(),
            ],
        ], 200);
    }

    /**
     * Retrieve shift details.
     */
    public function show(Shift $shift)
    {
        Gate::authorize('view', $shift);

        return $this->successResponse($shift->load(['store', 'position', 'workSchedules']));
    }

    /**
     * Create a new shift.
     */
    public function store(ShiftStoreRequest $request)
    {
        Gate::authorize('create', Shift::class);

        $validated = $request->validated();

        $shift = Shift::create($validated);

        return $this->successResponse($shift->load(['store', 'position']), 201, 'Ca lam da duoc tao thanh cong');
    }

    /**
     * Update a shift.
     */
    public function update(ShiftUpdateRequest $request, Shift $shift)
    {
        Gate::authorize('update', $shift);

        $validated = $request->validated();

        $shift->update($validated);

        return $this->successResponse($shift->load(['store', 'position']), 'Ca lam da duoc cap nhat thanh cong');
    }

    /**
     * Activate a shift.
     */
    public function activate(Shift $shift)
    {
        Gate::authorize('update', $shift);

        $shift->update(['is_active' => true]);

        return $this->successResponse($shift->load(['store', 'position']), 'Ca lam da duoc kich hoat');
    }

    /**
     * Deactivate a shift.
     */
    public function deactivate(Shift $shift)
    {
        Gate::authorize('update', $shift);

        // Prevent deactivating shifts that are referenced by active schedules
        if ($shift->workSchedules()->where('status', 'scheduled')->exists()) {
            return $this->errorResponse('Khong the khong kich hoat ca lam dang duoc phan cong trong luc lam viec', 422);
        }

        $shift->update(['is_active' => false]);

        return $this->successResponse($shift->load(['store', 'position']), 'Ca lam da duoc vo hieu hoa');
    }

    /**
     * Delete a shift.
     */
    public function destroy(Shift $shift)
    {
        Gate::authorize('delete', $shift);

        // Prevent deletion of shifts referenced by existing schedules
        if ($shift->workSchedules()->exists()) {
            return $this->errorResponse('Khong the xoa ca lam dang tham chieu boi luc lam viec ton tai', 422);
        }

        $shift->delete();

        return $this->successResponse(null, 'Ca lam da duoc xoa thanh cong');
    }
}

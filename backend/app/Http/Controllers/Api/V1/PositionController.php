<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Position\StorePositionRequest;
use App\Http\Requests\Position\UpdatePositionRequest;
use App\Http\Resources\PositionResource;
use App\Models\Position;
use App\Models\Shift;
use App\Rules\WholeVnd;
use App\Services\CompensationHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;

class PositionController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin')->only(['store', 'update', 'destroy']);
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Position::class);
        $admin = $request->user()->isAdmin();
        $sorts = ['name', 'created_at', 'id', 'employees_count', 'code'];
        if ($admin) {
            $sorts = [...$sorts, 'base_salary', 'hourly_rate'];
        }
        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'base_salary' => ['prohibited'],
            'hourly_rate' => ['prohibited'],
            'sort' => ['sometimes', Rule::in($sorts)],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Position::withCount('employees');

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $sortField = $request->get('sort', 'name');
        $sortDirection = $request->get('direction', 'asc');
        $query->orderBy($sortField, $sortDirection);

        $perPage = $request->get('per_page', 15);
        $positions = $query->paginate($perPage);

        return response()->json([
            'data' => PositionResource::collection($positions),
            'meta' => [
                'current_page' => $positions->currentPage(),
                'last_page' => $positions->lastPage(),
                'per_page' => $positions->perPage(),
                'total' => $positions->total(),
                'from' => $positions->firstItem(),
                'to' => $positions->lastItem(),
            ],
        ]);
    }

    public function store(StorePositionRequest $request, CompensationHistory $history)
    {
        DB::beginTransaction();
        try {
            $position = Position::create([
                'name' => $request->name,
                'code' => $request->code,
                'base_salary' => WholeVnd::canonical($request->base_salary),
                'hourly_rate' => WholeVnd::canonical($request->hourly_rate),
                'description' => $request->description === '' ? null : $request->description,
                'is_active' => $request->boolean('is_active', true),
            ]);

            $history->position($position, $request);
            DB::commit();

            return response()->json([
                'message' => 'Tạo chức vụ thành công.',
                'data' => new PositionResource($position),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Create position failed: '.$e->getMessage());

            return response()->json([
                'message' => 'Tạo chức vụ thất bại.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function show(Position $position)
    {
        Gate::authorize('view', $position);
        $position->loadCount('employees');

        return response()->json([
            'message' => 'Lấy thông tin chức vụ thành công.',
            'data' => new PositionResource($position),
        ]);
    }

    public function update(UpdatePositionRequest $request, Position $position, CompensationHistory $history)
    {
        DB::beginTransaction();
        try {
            $position = Position::lockForUpdate()->findOrFail($position->id);
            $before = $history->positionState($position);
            $position->update([
                'name' => $request->name ?? $position->name,
                'code' => $request->code ?? $position->code,
                'base_salary' => $request->has('base_salary') ? WholeVnd::canonical($request->base_salary) : $position->base_salary,
                'hourly_rate' => $request->has('hourly_rate') ? WholeVnd::canonical($request->hourly_rate) : $position->hourly_rate,
                'description' => $request->has('description') ? ($request->description === '' ? null : $request->description) : $position->description,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $position->is_active,
            ]);

            if ($position->wasChanged(['base_salary', 'hourly_rate']) || $request->has(['base_salary', 'hourly_rate'])) {
                $history->position($position, $request, $before);
            }
            DB::commit();

            return response()->json([
                'message' => 'Cập nhật chức vụ thành công.',
                'data' => new PositionResource($position),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update position failed: '.$e->getMessage());

            return response()->json([
                'message' => 'Cập nhật chức vụ thất bại.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function destroy(Position $position)
    {
        return DB::transaction(function () use ($position) {
            $position = Position::lockForUpdate()->findOrFail($position->id);
            if ($position->employees()->exists() || Shift::where('position_id', $position->id)->exists()) {
                return response()->json([
                    'message' => 'Không thể xóa khi còn nhân viên hoặc ca làm liên kết.',
                ], 400);
            }

            $position->delete();

            return response()->json(['message' => 'Xóa thành công.']);
        }, 3);
    }
}

<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Store\StoreStoreRequest;
use App\Http\Requests\Store\UpdateStoreRequest;
use App\Http\Resources\StoreResource;
use App\Models\Employee;
use App\Models\Store;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StoreController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
        $this->middleware('role:admin')->only(['store', 'update', 'destroy']);
    }

    public function index(Request $request)
    {
        Gate::authorize('viewAny', Store::class);
        $request->validate([
            'search' => ['sometimes', 'nullable', 'string', 'max:150'],
            'sort' => ['sometimes', Rule::in(['name', 'created_at', 'id', 'employees_count', 'address'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $query = Store::withCount('employees');
        if ($request->user()->isManager()) {
            $query->whereKey($request->user()->employee?->store_id);
        }

        if ($request->has('search') && $request->search) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('address', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        $sortField = $request->get('sort', 'name');
        $sortDirection = $request->get('direction', 'asc');
        $query->orderBy($sortField, $sortDirection);

        $perPage = $request->get('per_page', 15);
        $stores = $query->paginate($perPage);

        return response()->json([
            'data' => StoreResource::collection($stores),
            'meta' => [
                'current_page' => $stores->currentPage(),
                'last_page' => $stores->lastPage(),
                'per_page' => $stores->perPage(),
                'total' => $stores->total(),
                'from' => $stores->firstItem(),
                'to' => $stores->lastItem(),
            ],
        ]);
    }

    public function store(StoreStoreRequest $request)
    {
        DB::beginTransaction();
        try {
            $store = Store::create([
                'name' => $request->name,
                'address' => $request->address,
                'phone' => $request->phone,
                'email' => $request->email,
                'manager_name' => $request->manager_name,
                'is_active' => $request->boolean('is_active', true),
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Tạo cửa hàng thành công.',
                'data' => new StoreResource($store),
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Create store failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Tạo cửa hàng thất bại.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function show(Store $store)
    {
        Gate::authorize('view', $store);
        $store->loadCount('employees');

        return response()->json([
            'message' => 'Lấy thông tin cửa hàng thành công.',
            'data' => new StoreResource($store),
        ]);
    }

    public function update(UpdateStoreRequest $request, Store $store)
    {
        DB::beginTransaction();
        try {
            $store->update([
                'name' => $request->name ?? $store->name,
                'address' => $request->has('address') ? $request->address : $store->address,
                'phone' => $request->has('phone') ? $request->phone : $store->phone,
                'email' => $request->has('email') ? $request->email : $store->email,
                'manager_name' => $request->has('manager_name') ? $request->manager_name : $store->manager_name,
                'is_active' => $request->has('is_active') ? $request->boolean('is_active') : $store->is_active,
            ]);

            DB::commit();

            return response()->json([
                'message' => 'Cập nhật cửa hàng thành công.',
                'data' => new StoreResource($store),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update store failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Cập nhật cửa hàng thất bại.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }

    public function destroy(Store $store)
    {
        $employeeCount = $store->employees()->count();

        if ($employeeCount > 0) {
            return response()->json([
                'message' => 'Không thể xóa cửa hàng đã có nhân viên. Vui lòng chuyển tất cả nhân viên sang cửa hàng khác trước.',
            ], 400);
        }

        DB::beginTransaction();
        try {
            $store->delete();
            DB::commit();

            return response()->json([
                'message' => 'Xóa cửa hàng thành công.',
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Delete store failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Xóa cửa hàng thất bại.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}
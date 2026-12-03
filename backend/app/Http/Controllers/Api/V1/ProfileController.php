<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ProfileController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function show(Request $request)
    {
        $user = $request->user()->load(['role', 'employee.store', 'employee.position']);

        return response()->json([
            'message' => 'Lấy thông tin cá nhân thành công.',
            'data' => new UserResource($user),
        ]);
    }

    public function update(UpdateProfileRequest $request)
    {
        $user = $request->user();

        DB::beginTransaction();
        try {
            $user->update([
                'name' => $request->name,
                'email' => $request->email,
            ]);

            if ($user->employee) {
                $user->employee->update([
                    ...$request->safe()->only(['phone', 'address', 'date_of_birth']),
                ]);
            }

            DB::commit();

            return response()->json([
                'message' => 'Cập nhật hồ sơ thành công.',
                'data' => new UserResource($user->refresh()->load(['role', 'employee.store', 'employee.position'])),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            Log::error('Update profile failed: ' . $e->getMessage());

            return response()->json([
                'message' => 'Cập nhật hồ sơ thất bại.',
                'error' => config('app.debug') ? $e->getMessage() : null,
            ], 500);
        }
    }
}

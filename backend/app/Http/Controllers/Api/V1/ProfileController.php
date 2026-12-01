<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Profile\UpdateProfileRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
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
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'date_of_birth' => $request->date_of_birth,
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

    public function changePassword(Request $request)
    {
        $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (!Hash::check($request->current_password, $user->password)) {
            return response()->json([
                'message' => 'Mật khẩu hiện tại không chính xác.',
            ], 422);
        }

        $user->update([
            'password' => Hash::make($request->password),
        ]);

        return response()->json([
            'message' => 'Đổi mật khẩu thành công.',
        ]);
    }
}
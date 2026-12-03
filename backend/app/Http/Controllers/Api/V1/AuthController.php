<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Requests\Auth\ChangePasswordRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class AuthController extends Controller
{
    /**
     * Login user and return user data.
     */
    public function login(LoginRequest $request)
    {
        $guard = Auth::guard('web');
        if (! $guard->attemptWhen(
            $request->only('email', 'password'),
            fn (User $user) => $user->isEligibleForAccess(),
            $request->boolean('remember'),
        )) {
            return response()->json(['message' => 'Email hoặc mật khẩu không chính xác.'], 422);
        }

        $request->session()->regenerate();
        $request->session()->put('account_session_version', Auth::guard('web')->user()->session_version);

        $user = Auth::guard('web')->user()->load('role', 'employee.store', 'employee.position');

        return response()->json([
            'message' => 'Đăng nhập thành công.',
            'user' => $user,
        ]);
    }

    /**
     * Get the authenticated user.
     */
    public function user(Request $request)
    {
        return response()->json([
            'user' => $request->user()->load('role', 'employee.store', 'employee.position'),
        ]);
    }

    /**
     * Logout the authenticated user.
     */
    public function logout(Request $request)
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->json([
            'message' => 'Đăng xuất thành công.',
        ]);
    }

    /**
     * Change password for the authenticated user.
     */
    public function changePassword(ChangePasswordRequest $request)
    {
        $user = DB::transaction(function () use ($request) {
            $user = User::lockForUpdate()->findOrFail($request->user()->id);
            if (! Hash::check($request->validated('current_password'), $user->password)) {
                return null;
            }

            $user->update(['password' => $request->validated('password')]);
            $user->revokeBrowserSessions();

            return $user;
        }, 3);

        if (! $user) {
            return response()->json(['message' => 'Mật khẩu hiện tại không chính xác.'], 422);
        }

        // Remove this device's old remember cookie and rotate its session ID and CSRF token.
        $guard = Auth::guard('web');
        $guard->logoutCurrentDevice();
        $guard->login($user);
        $request->session()->regenerate(true);
        $request->session()->put('account_session_version', $user->session_version);

        return response()->json(['message' => 'Đổi mật khẩu thành công.']);
    }
}

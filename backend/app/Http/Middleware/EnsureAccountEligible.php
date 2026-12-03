<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class EnsureAccountEligible
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $guard = Auth::guard('web');
        $session = $request->session();

        if ($guard->viaRemember() && ! $session->has('account_session_version')) {
            $session->put('account_session_version', $user->session_version);
        }

        $revoked = $session->has($guard->getName())
            && $session->get('account_session_version') !== $user->session_version;
        if (! $user->isEligibleForAccess() || $revoked) {
            $guard->logoutCurrentDevice();
            $session->invalidate();
            $session->regenerateToken();

            return response()->json(['message' => 'Phiên đăng nhập không còn hợp lệ.'], $revoked ? 401 : 403);
        }

        return $next($request);
    }
}

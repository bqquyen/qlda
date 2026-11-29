<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckStoreAccess
{
    /**
     * Handle an incoming request.
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'message' => 'Bạn chưa đăng nhập.',
            ], 401);
        }

        // Admin có quyền truy cập tất cả cửa hàng
        if ($user->isAdmin()) {
            return $next($request);
        }

        // Manager chỉ được truy cập dữ liệu của cửa hàng mình phụ trách
        if ($user->isManager()) {
            $storeId = $request->input('store_id')
                ?? $request->route('store_id')
                ?? $request->input('storeId');

            if ($storeId) {
                $employee = $user->employee;
                if (! $employee || $employee->store_id != (int) $storeId) {
                    return response()->json([
                        'message' => 'Bạn không có quyền truy cập dữ liệu của cửa hàng này.',
                    ], 403);
                }
            }
        }

        // Employee chỉ được truy cập dữ liệu cá nhân của mình
        return $next($request);
    }
}
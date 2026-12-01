<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

RateLimiter::for('login', function (Illuminate\Http\Request $request) {
    return \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($request->email.$request->ip());
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
    Route::get('/user', [AuthController::class, 'user'])->middleware('auth:sanctum');
    Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware('auth:sanctum');
});

Route::get('/sanctum/csrf-cookie', function () {
    return response()->json(['message' => 'CSRF cookie set']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::apiResource('employees', \App\Http\Controllers\Api\V1\EmployeeController::class);
    Route::apiResource('stores', \App\Http\Controllers\Api\V1\StoreController::class);
    Route::apiResource('positions', \App\Http\Controllers\Api\V1\PositionController::class);
    Route::apiResource('shifts', \App\Http\Controllers\Api\V1\ShiftController::class);
    Route::apiResource('work-schedules', \App\Http\Controllers\Api\V1\WorkScheduleController::class);
    Route::apiResource('attendances', \App\Http\Controllers\Api\V1\AttendanceController::class);
    Route::apiResource('leave-requests', \App\Http\Controllers\Api\V1\LeaveRequestController::class);
    Route::apiResource('shift-exchange-requests', \App\Http\Controllers\Api\V1\ShiftExchangeRequestController::class);
    Route::apiResource('payroll-periods', \App\Http\Controllers\Api\V1\PayrollPeriodController::class);
    Route::apiResource('payrolls', \App\Http\Controllers\Api\V1\PayrollController::class);
    Route::get('reports/stats', [\App\Http\Controllers\Api\V1\ReportController::class, 'stats']);
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::post('/change-password', [ProfileController::class, 'changePassword']);
    });
});

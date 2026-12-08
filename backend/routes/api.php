<?php

use App\Http\Controllers\Api\V1\AttendanceController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\ProfileController;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Support\Str;
use App\Http\Middleware\EnsureAccountEligible;

RateLimiter::for('login', function (Illuminate\Http\Request $request) {
    $email = $request->input('email');
    $email = is_string($email) ? Str::lower(trim($email)) : '';

    return [
        Limit::perMinute(40)->by('ip:'.$request->ip()),
        Limit::perMinute(10)->by('account:'.$email.'|'.$request->ip()),
    ];
});

Route::prefix('auth')->group(function () {
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
    Route::post('/logout', [AuthController::class, 'logout'])->middleware(['auth:sanctum', EnsureAccountEligible::class]);
    Route::get('/user', [AuthController::class, 'user'])->middleware(['auth:sanctum', EnsureAccountEligible::class]);
    Route::post('/change-password', [AuthController::class, 'changePassword'])->middleware(['auth:sanctum', EnsureAccountEligible::class]);
});

Route::middleware(['auth:sanctum', EnsureAccountEligible::class])->group(function () {
    Route::get("dashboard", [\App\Http\Controllers\Api\V1\DashboardController::class, "show"]);
    Route::get('employees/roles', [\App\Http\Controllers\Api\V1\EmployeeController::class, 'roles']);
    Route::apiResource('employees', \App\Http\Controllers\Api\V1\EmployeeController::class);
    Route::apiResource('stores', \App\Http\Controllers\Api\V1\StoreController::class);
    Route::apiResource('positions', \App\Http\Controllers\Api\V1\PositionController::class);
    Route::apiResource('shifts', \App\Http\Controllers\Api\V1\ShiftController::class);
    Route::post('shifts/{shift}/activate', [\App\Http\Controllers\Api\V1\ShiftController::class, 'activate']);
    Route::post('shifts/{shift}/deactivate', [\App\Http\Controllers\Api\V1\ShiftController::class, 'deactivate']);
    Route::get('work-schedules/personal', [\App\Http\Controllers\Api\V1\WorkScheduleController::class, 'personal']);
    Route::post('work-schedules/bulk', [\App\Http\Controllers\Api\V1\WorkScheduleController::class, 'bulkStore']);
    Route::apiResource('work-schedules', \App\Http\Controllers\Api\V1\WorkScheduleController::class)
        ->parameters(['work-schedules' => 'schedule']);
    Route::prefix('attendances')->controller(AttendanceController::class)->group(function () {
        Route::get('/', 'index');
        Route::get('/stores', 'stores');
        Route::get('/current', 'current');
        Route::get('/schedules/{schedule}', 'show');
        Route::post('/schedules/{schedule}/check-in', 'checkIn');
        Route::post('/schedules/{schedule}/check-out', 'checkOut');
        Route::patch('/schedules/{schedule}/correction', 'correct');
    });
    Route::get('shift-exchange-requests/options', [\App\Http\Controllers\Api\V1\ShiftExchangeRequestController::class, 'options']);
    foreach ([
        'leave-requests' => \App\Http\Controllers\Api\V1\LeaveRequestController::class,
        'shift-exchange-requests' => \App\Http\Controllers\Api\V1\ShiftExchangeRequestController::class,
    ] as $path => $controller) {
        Route::prefix($path)->name($path.'.')->controller($controller)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/stores', 'stores')->name('stores');
            Route::get('/{record}', 'show')->name('show');
            Route::patch('/{record}/decision', 'decide')->name('decide');
        });
    }
    Route::apiResource('payroll-periods', \App\Http\Controllers\Api\V1\PayrollPeriodController::class)
        ->only(['index', 'store', 'update'])->parameters(['payroll-periods' => 'period']);
    Route::apiResource('payrolls', \App\Http\Controllers\Api\V1\PayrollController::class)
        ->only(['index', 'store', 'show', 'update']);
    Route::get('reports/stats', [\App\Http\Controllers\Api\V1\ReportController::class, 'stats']);
    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::put('/', [ProfileController::class, 'update']);
        Route::post('/change-password', [AuthController::class, 'changePassword']);
    });
});

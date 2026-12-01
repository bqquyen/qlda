<?php

namespace App\Providers;

use App\Models\Employee;
use App\Models\Position;
use App\Models\Store;
use App\Models\User;
use App\Policies\EmployeePolicy;
use App\Policies\PositionPolicy;
use App\Policies\StorePolicy;
use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /** Register any application services. */
    public function register(): void
    {
        //
    }

    /** Bootstrap any application services. */
    public function boot(): void
    {
        $gate = $this->app->make(Gate::class);

        // Employee policies
        $gate->define('viewAny-employee', [EmployeePolicy::class, 'viewAny']);
        $gate->define('view-employee', [EmployeePolicy::class, 'view']);
        $gate->define('create-employee', [EmployeePolicy::class, 'create']);
        $gate->define('update-employee', [EmployeePolicy::class, 'update']);
        $gate->define('delete-employee', [EmployeePolicy::class, 'delete']);
        $gate->define('restore-employee', [EmployeePolicy::class, 'restore']);

        // Store policies
        $gate->define('viewAny-store', [StorePolicy::class, 'viewAny']);
        $gate->define('view-store', [StorePolicy::class, 'view']);
        $gate->define('create-store', [StorePolicy::class, 'create']);
        $gate->define('update-store', [StorePolicy::class, 'update']);
        $gate->define('delete-store', [StorePolicy::class, 'delete']);
        $gate->define('restore-store', [StorePolicy::class, 'restore']);

        // Position policies
        $gate->define('viewAny-position', [PositionPolicy::class, 'viewAny']);
        $gate->define('view-position', [PositionPolicy::class, 'view']);
        $gate->define('create-position', [PositionPolicy::class, 'create']);
        $gate->define('update-position', [PositionPolicy::class, 'update']);
        $gate->define('delete-position', [PositionPolicy::class, 'delete']);
        $gate->define('restore-position', [PositionPolicy::class, 'restore']);
    }
}

<?php

namespace App\Providers;

use App\Models\User;
use App\Support\DepartmentAccess;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // One Gate per department permission, for example Gate::allows('dept.manage_teachers', $departmentId).
        // All of them ask the same class, so the rules live in one place.
        foreach (DepartmentAccess::PERMISSIONS as $permission) {
            Gate::define('dept.' . $permission, function (User $user, $departmentId = null) use ($permission) {
                return DepartmentAccess::allows($user, $permission, $departmentId === null ? null : (int) $departmentId);
            });
        }
    }
}

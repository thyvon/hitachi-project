<?php

use Illuminate\Support\Facades\Route;
use Modules\Hrm\Http\Controllers\EmployeeProfileController;

/*
|--------------------------------------------------------------------------
| Hrm API routes
|--------------------------------------------------------------------------
| Pattern: versioned Route::apiResource + auth:sanctum (AGENTS endpoint recipe).
| Append-only history: index/store/show only — no update/destroy.
*/

Route::prefix('v1/hrm')
    ->name('hrm.')
    ->middleware(['auth:sanctum'])
    ->group(function (): void {
        Route::apiResource('employee-profiles', EmployeeProfileController::class)
            ->parameters(['employee-profiles' => 'employee_profile'])
            ->only(['index', 'store', 'show']);
    });

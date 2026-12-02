<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Core API routes
|--------------------------------------------------------------------------
| Health is unversioned (not a business contract). Core auth/users are
| versioned under /api/v1. Business modules mount their own versioned
| routes via their RouteServiceProvider.
*/

Route::get('/health', HealthController::class);

Route::prefix('v1')->group(function (): void {
    Route::prefix('auth')->group(function (): void {
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('auth.login');
        Route::post('refresh', [AuthController::class, 'refresh'])->name('auth.refresh');
        Route::post('logout', [AuthController::class, 'logout'])->middleware('auth:sanctum')->name('auth.logout');
        Route::get('me', [AuthController::class, 'me'])->middleware('auth:sanctum')->name('auth.me');
    });

    Route::middleware('auth:sanctum')->prefix('users')->name('users.')->group(function (): void {
        Route::get('/', [UserController::class, 'index'])->name('index');
        Route::get('/{user}', [UserController::class, 'show'])->name('show');
        Route::patch('/{user}', [UserController::class, 'update'])->name('update');
        Route::post('/{user}/avatar', [UserController::class, 'updateAvatar'])->name('avatar');
        Route::post('/{user}/signature', [UserController::class, 'updateSignature'])->name('signature');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });
});

<?php

use App\Http\Controllers\ApprovalFlowController;
use App\Http\Controllers\ApprovalRequestController;
use App\Http\Controllers\ApprovalSettingController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\RoleController;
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
        Route::post('/', [UserController::class, 'store'])->name('store');
        Route::get('/{user}', [UserController::class, 'show'])->name('show');
        Route::patch('/{user}', [UserController::class, 'update'])->name('update');
        Route::post('/{user}/avatar', [UserController::class, 'updateAvatar'])->name('avatar');
        Route::post('/{user}/signature', [UserController::class, 'updateSignature'])->name('signature');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('auth:sanctum')->prefix('roles')->name('roles.')->group(function (): void {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::patch('/{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
    });

    Route::middleware('auth:sanctum')
        ->get('permissions', [RoleController::class, 'permissions'])
        ->name('permissions.index');

    Route::middleware('auth:sanctum')->prefix('approvals')->name('approvals.')->group(function (): void {
        Route::get('preview', [ApprovalRequestController::class, 'preview'])->name('preview');
        Route::put('drafts', [ApprovalRequestController::class, 'draft'])->name('drafts.store');
        Route::get('inbox', [ApprovalRequestController::class, 'inbox'])->name('inbox');
        Route::get('inbox/count', [ApprovalRequestController::class, 'inboxCount'])->name('inbox.count');
        Route::get('outbox', [ApprovalRequestController::class, 'outbox'])->name('outbox');

        Route::apiResource('requests', ApprovalRequestController::class)->only(['index', 'store', 'show']);
        Route::post('requests/{approval}/actions', [ApprovalRequestController::class, 'actions'])
            ->name('requests.actions');
        Route::post('requests/{approval}/cancel', [ApprovalRequestController::class, 'cancel'])
            ->name('requests.cancel');

        Route::apiResource('settings', ApprovalSettingController::class)->only(['index']);
        Route::apiResource('flows', ApprovalFlowController::class)
            ->only(['index', 'store', 'show', 'update', 'destroy']);
    });
});

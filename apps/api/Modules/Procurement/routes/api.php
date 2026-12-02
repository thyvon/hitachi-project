<?php

use Illuminate\Support\Facades\Route;
use Modules\Procurement\Http\Controllers\PurchaseRequestController;

/*
|--------------------------------------------------------------------------
| Procurement API routes
|--------------------------------------------------------------------------
| Pattern: versioned Route::apiResource + auth:sanctum (AGENTS endpoint recipe).
*/

Route::prefix('v1/procurement')
    ->name('procurement.')
    ->middleware(['auth:sanctum'])
    ->group(function (): void {
        Route::apiResource('purchase-requests', PurchaseRequestController::class)
            ->parameters(['purchase-requests' => 'purchase_request']);

        Route::patch(
            'purchase-requests/{purchase_request}/status',
            [PurchaseRequestController::class, 'status'],
        )->name('purchase-requests.status');

        Route::get(
            'purchase-requests/{purchase_request}/print',
            [PurchaseRequestController::class, 'print'],
        )->name('purchase-requests.print');
    });

<?php

use App\Http\Controllers\Api\V1\AuditEventController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\OrganizationController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json([
        'status' => 'ok',
        'app' => config('app.name'),
        'time' => now()->toIso8601String(),
    ]))->middleware('access:public');

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware(['access:public', 'throttle:login']);
        Route::post('/password/forgot', [AuthController::class, 'forgotPassword'])->middleware(['access:public', 'throttle:password-reset']);
        Route::post('/password/reset', [AuthController::class, 'resetPassword'])->middleware(['access:public', 'throttle:password-reset']);

        Route::middleware(['auth:sanctum', 'tenant.context', 'access:authenticated'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::post('/password/change', [AuthController::class, 'changePassword']);
        });
    });

    Route::middleware(['auth:sanctum', 'tenant.context', 'access:authenticated'])->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::get('/audit-events', [AuditEventController::class, 'index'])->middleware('can:audit.view');
        Route::get('/audit-events/export', [AuditEventController::class, 'export'])->middleware('can:audit.view');
        Route::get('/organizations', [OrganizationController::class, 'index'])->middleware('can:organizations.view');
    });
});

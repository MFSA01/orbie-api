<?php

use App\Http\Controllers\AuthController;
use Illuminate\Support\Facades\Route;

// All routes here are served under /api/v1.

Route::prefix('auth')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('google', [AuthController::class, 'google']);

        if (app()->environment('local', 'testing')) {
            Route::post('dev-login', [AuthController::class, 'devLogin']);
        }
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
    });
});

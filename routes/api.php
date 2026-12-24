<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\DesignImportController;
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

Route::middleware('auth:sanctum')->prefix('designs')->group(function (): void {
    Route::get('/', [DesignController::class, 'index']);
    Route::post('import-local', DesignImportController::class)->middleware('throttle:imports');

    Route::middleware('throttle:designs')->group(function (): void {
        Route::post('/', [DesignController::class, 'store']);
        Route::put('{id}', [DesignController::class, 'update'])->whereUuid('id');
        Route::delete('{id}', [DesignController::class, 'destroy'])->whereUuid('id');
    });
});

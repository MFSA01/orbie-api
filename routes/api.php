<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\DesignController;
use App\Http\Controllers\DesignImportController;
use App\Http\Controllers\DesignShareController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SharedDesignController;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\EnsureFrontendRequestsAreStateful;

// All routes here are served under /api/v1.

Route::prefix('auth')->group(function (): void {
    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('google', [AuthController::class, 'google']);

        if (app()->environment('local', 'testing')) {
            Route::post('dev-login', [AuthController::class, 'devLogin']);
        }
    });

    Route::middleware('throttle:auth')->group(function (): void {
        Route::post('register', [AuthController::class, 'register'])->middleware('throttle:email-send');
        Route::post('email/resend', [AuthController::class, 'resendVerification'])->middleware('throttle:email-send');
        Route::post('email/verify/{id}/{hash}', [AuthController::class, 'verifyEmail'])
            ->name('auth.email.verify')
            ->middleware('throttle:verify-email');
        Route::post('login', [AuthController::class, 'login'])->middleware('throttle:login');
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::get('me', [AuthController::class, 'me']);
        Route::post('logout', [AuthController::class, 'logout']);
        Route::patch('profile', [ProfileController::class, 'update']);
        Route::put('password', [PasswordController::class, 'update'])->middleware(['throttle:auth', 'throttle:email-send']);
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

    Route::middleware('throttle:share')->group(function (): void {
        Route::post('{id}/share', [DesignShareController::class, 'store'])->whereUuid('id');
        Route::delete('{id}/share', [DesignShareController::class, 'destroy'])->whereUuid('id');
    });
});

// Public and cacheable, so these must not start a session: a cached response would hand out its cookies.
Route::prefix('catalog')->middleware('throttle:catalog')->withoutMiddleware(EnsureFrontendRequestsAreStateful::class)
    ->group(function (): void {
        Route::get('active', [CatalogController::class, 'active']);
        Route::get('products/{productId}', [CatalogController::class, 'product'])->where('productId', '[a-z0-9-]{1,80}');
    });

Route::get('shared/{shareCode}', SharedDesignController::class)
    ->middleware('throttle:shared')
    ->where('shareCode', '[a-z0-9-]{1,32}');

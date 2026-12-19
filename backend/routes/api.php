<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\V1\PasswordResetController;
use App\Http\Controllers\Api\V1\ClientController;
use App\Http\Controllers\Api\V1\VehicleController;
use App\Http\Controllers\Api\V1\ClaimController;
use App\Http\Controllers\Api\V1\ClaimNoteController;
use App\Http\Controllers\Api\V1\ClaimStatusController;
Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $services = [];

        try {
            DB::connection()->getPdo();
            $services['mysql'] = 'ok';
        } catch (Throwable) {
            $services['mysql'] = 'error';
        }

        try {
            Redis::connection()->ping();
            $services['redis'] = 'ok';
        } catch (Throwable) {
            $services['redis'] = 'error';
        }

        $healthy = ! in_array('error', $services, true);

        return response()->json([
            'status' => $healthy ? 'ok' : 'degraded',
            'services' => $services,
        ], $healthy ? 200 : 503);
    });

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
        Route::get('/me', [AuthController::class, 'me'])->middleware(['auth:sanctum', 'active']);
    });

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::patch('/users/{user}/status', [UserController::class, 'updateStatus']);
        Route::get('/clients', [ClientController::class, 'index']);
        Route::post('/clients', [ClientController::class, 'store']);
        Route::get('/clients/{client}', [ClientController::class, 'show']);
        Route::put('/clients/{client}', [ClientController::class, 'update']);
        Route::delete('/clients/{client}', [ClientController::class, 'destroy']);

        Route::get('/vehicles', [VehicleController::class, 'index']);
        Route::post('/vehicles', [VehicleController::class, 'store']);
        Route::get('/vehicles/{vehicle}', [VehicleController::class, 'show']);
        Route::put('/vehicles/{vehicle}', [VehicleController::class, 'update']);
        Route::delete('/vehicles/{vehicle}', [VehicleController::class, 'destroy']);

        Route::get('/claims', [ClaimController::class, 'index']);
        Route::post('/claims', [ClaimController::class, 'store']);
        Route::get('/claims/{claim}', [ClaimController::class, 'show']);
        Route::put('/claims/{claim}', [ClaimController::class, 'update']);
        Route::patch('/claims/{claim}/status', [ClaimStatusController::class, 'update']);
        Route::patch('/claims/{claim}/manager', [ClaimController::class, 'reassign']);
        Route::post('/claims/{claim}/archive', [ClaimController::class, 'archive']);
        Route::delete('/claims/{claim}/archive', [ClaimController::class, 'unarchive']);
        Route::get('/claims/{claim}/history', [ClaimStatusController::class, 'history']);
        Route::get('/claims/{claim}/notes', [ClaimNoteController::class, 'index']);
        Route::post('/claims/{claim}/notes', [ClaimNoteController::class, 'store']);
    });

    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
        Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:password-reset');
        Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth:sanctum');
        Route::get('/me', [AuthController::class, 'me'])->middleware(['auth:sanctum', 'active']);
    });
});

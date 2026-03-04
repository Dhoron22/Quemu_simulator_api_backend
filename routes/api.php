<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\QuemuSessionsController;
use App\Http\Controllers\MetricsController;
use App\Http\Controllers\EventsController;

// =============================================
// RUTA DE VERIFICACIÓN
// =============================================
Route::get('/ping', function () {
    return response()->json([
        'message'   => 'API is running',
        'timestamp' => now()->toDateTimeString(),
    ]);
});

// =============================================
// RUTAS PÚBLICAS (Sin autenticación)
// =============================================
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login',    [AuthController::class, 'login']);

// =============================================
// GRUPO PROTEGIDO (Requieren autenticación)
// =============================================
Route::middleware('auth:sanctum')->group(function () {

    // ------------------------------------------
    // AUTH
    // ------------------------------------------
    Route::get('/user',               [AuthController::class, 'user']);
    Route::post('/logout',            [AuthController::class, 'logout']);
    Route::post('/tokens/revoke-all', [AuthController::class, 'revokeAllTokens']);

    // ------------------------------------------
    // SESSIONS
    // ------------------------------------------
    Route::prefix('sessions')->group(function () {

        // CRUD
        Route::get('/',        [QuemuSessionsController::class, 'index']);
        Route::post('/',       [QuemuSessionsController::class, 'store']);
        Route::get('/{id}',    [QuemuSessionsController::class, 'show']);
        Route::put('/{id}',    [QuemuSessionsController::class, 'update']);
        Route::delete('/{id}', [QuemuSessionsController::class, 'destroy']);

        // Control QEMU
        Route::post('/{id}/start',  [QuemuSessionsController::class, 'start']);
        Route::post('/{id}/stop',   [QuemuSessionsController::class, 'stop']);
        Route::post('/{id}/pause',  [QuemuSessionsController::class, 'pause']);
        Route::post('/{id}/resume', [QuemuSessionsController::class, 'resume']);
        Route::get('/{id}/status',  [QuemuSessionsController::class, 'status']);

        // ------------------------------------------
        // MÉTRICAS
        // ⚠️ Las rutas específicas ANTES de /{id}
        // ------------------------------------------
        Route::post('/{id}/metrics',             [MetricsController::class, 'store']);
        Route::get('/{id}/metrics',              [MetricsController::class, 'index']);
        Route::get('/{id}/metrics/latest',       [MetricsController::class, 'latest']);
        Route::get('/{id}/metrics/history',      [MetricsController::class, 'history']);
        Route::get('/{id}/metrics/stats',        [MetricsController::class, 'statistics']);
        Route::post('/{id}/metrics/read-serial', [MetricsController::class, 'readFromSerial']);

        // ------------------------------------------
        // EVENTOS
        // ⚠️ /summary, /critical, /leaks ANTES de /{eventId}
        // ------------------------------------------
        Route::post('/{id}/events',          [EventsController::class, 'store']);
        Route::get('/{id}/events',           [EventsController::class, 'index']);
        Route::get('/{id}/events/summary',   [EventsController::class, 'summary']);
        Route::get('/{id}/events/critical',  [EventsController::class, 'critical']);
        Route::get('/{id}/events/leaks',     [EventsController::class, 'leaks']);
        Route::get('/{id}/events/{eventId}', [EventsController::class, 'show']);
    });
});

<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\QuemuSessionsController;
use App\Http\Controllers\AuthController;

Route::get('/user', function (Request $request) {
    return $request->user();
})->middleware('auth:sanctum');

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
*/

// Ruta de verificación
Route::get('/ping', function () {
    return response()->json([
        'message' => 'API is running',
        'timestamp' => now()->toDateTimeString(),
    ]);
});


// ═══════════════════════════════════════════════
// RUTAS PÚBLICAS (Sin autenticación)
// ═══════════════════════════════════════════════

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);


// ═══════════════════════════════════════════════
// GRUPO PROTEGIDO (Requieren autenticacion)
// ═══════════════════════════════════════════════

Route::middleware('auth:sanctum')->group(function () {

        // Auth endpoints
        Route::get('/user', [AuthController::class, 'user']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/tokens/revoke-all', [AuthController::class, 'revokeAllTokens']);

        // QEMU Sessions - CRUD
        Route::prefix('sessions')->group(function () {

        // CRUD
        Route::get('/', [QuemuSessionsController::class, 'index']);
        Route::post('/', [QuemuSessionsController::class, 'store']);
        Route::get('/{id}', [QuemuSessionsController::class, 'show']);
        Route::put('/{id}', [QuemuSessionsController::class, 'update']);
        Route::delete('/{id}', [QuemuSessionsController::class, 'destroy']);

        // Control de QEMU
        Route::post('/{id}/start', [QuemuSessionsController::class, 'start']);
        Route::post('/{id}/stop', [QuemuSessionsController::class, 'stop']);
        Route::post('/{id}/pause', [QuemuSessionsController::class, 'pause']);
        Route::post('/{id}/resume', [QuemuSessionsController::class, 'resume']);
        Route::get('/{id}/status', [QuemuSessionsController::class, 'status']);
    });
});

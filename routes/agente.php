<?php

use App\Http\Controllers\Agente\SyncController;
use Illuminate\Support\Facades\Route;

// Endpoints que usa el agente de Windows de cada sede.
// Se incluyen desde routes/api.php  ->  quedan en /api/agente/...
Route::prefix('agente')->group(function () {
    Route::post('ping', [SyncController::class, 'ping']);
    Route::post('sync', [SyncController::class, 'sync']);

    // Altas, cambios, bajas, cobros, fotos y abrir puerta hechos en el panel, que el agente aplica en Gym-Manager
    Route::post('cambios', [SyncController::class, 'cambios']);
    Route::post('cambios/resultado', [SyncController::class, 'resultadoCambios']);
    Route::post('foto', [SyncController::class, 'foto']);
});

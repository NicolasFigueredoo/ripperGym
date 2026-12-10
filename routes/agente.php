<?php

use App\Http\Controllers\Agente\SyncController;
use Illuminate\Support\Facades\Route;

// Endpoints que usa el agente de Windows de cada sede.
// Se incluyen desde routes/api.php  ->  quedan en /api/agente/ping y /api/agente/sync
Route::prefix('agente')->group(function () {
    Route::post('ping', [SyncController::class, 'ping']);
    Route::post('sync', [SyncController::class, 'sync']);
});
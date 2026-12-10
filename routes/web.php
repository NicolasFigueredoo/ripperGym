<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\PanelGymController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/panel');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'form'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/panel', [PanelGymController::class, 'index'])->name('panel');
    Route::get('/panel/gym/resumen', [PanelGymController::class, 'resumen'])->name('panel.resumen');
    Route::get('/panel/api/periodo', [PanelGymController::class, 'periodo'])->name('panel.periodo');
    Route::get('/panel/api/categorias', [PanelGymController::class, 'categorias'])->name('panel.categorias');
    Route::post('/panel/api/categorias', [PanelGymController::class, 'guardarCategoria'])->name('panel.categorias.guardar');
});
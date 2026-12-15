<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\IngresosController;
use App\Http\Controllers\PanelGymController;
use App\Http\Controllers\SociosController;
use App\Http\Controllers\SucesosController;
use App\Http\Controllers\VentasController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/panel');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'form'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // ---------- Solo admin: reportes y configuracion
    Route::middleware('rol:admin')->group(function () {
        Route::get('/panel', [PanelGymController::class, 'index'])->name('panel');
        Route::get('/panel/gym/resumen', [PanelGymController::class, 'resumen'])->name('panel.resumen');
        Route::get('/panel/api/periodo', [PanelGymController::class, 'periodo'])->name('panel.periodo');
        Route::get('/panel/api/categorias', [PanelGymController::class, 'categorias'])->name('panel.categorias');
        Route::post('/panel/api/categorias', [PanelGymController::class, 'guardarCategoria'])->name('panel.categorias.guardar');
        Route::post('/panel/api/actividades/config', [SociosController::class, 'guardarActividad'])->name('panel.actividades.config');
        Route::post('/panel/api/caja/anular', [VentasController::class, 'anular'])->name('panel.caja.anular');
        Route::get('/panel/sucesos', [SucesosController::class, 'index'])->name('panel.sucesos');
        Route::get('/panel/api/sucesos', [SucesosController::class, 'listar'])->name('panel.sucesos.listar');
    });

    // ---------- Admin y cajero: socios, cobros, ventas, caja del dia y puerta (se aplican en Gym-Manager via el agente)
    Route::middleware('rol:admin,cajero')->group(function () {
        Route::get('/panel/socios', [SociosController::class, 'index'])->name('panel.socios');
        Route::get('/panel/api/socios', [SociosController::class, 'buscar'])->name('panel.socios.buscar');
        Route::post('/panel/api/socios', [SociosController::class, 'guardar'])->name('panel.socios.guardar');
        Route::post('/panel/api/socios/baja', [SociosController::class, 'baja'])->name('panel.socios.baja');
        Route::get('/panel/api/socios/foto', [SociosController::class, 'foto'])->name('panel.socios.foto');
        Route::get('/panel/api/socios/cambios', [SociosController::class, 'cambios'])->name('panel.socios.cambios');
        Route::get('/panel/api/actividades', [SociosController::class, 'actividades'])->name('panel.actividades');
        Route::get('/panel/api/socios/pagos', [SociosController::class, 'pagos'])->name('panel.socios.pagos');
        Route::post('/panel/api/socios/pasar', [SociosController::class, 'pasar'])->name('panel.socios.pasar');
        Route::post('/panel/api/puerta', [SociosController::class, 'abrirPuerta'])->name('panel.puerta');
        Route::get('/panel/molinete', [IngresosController::class, 'pantalla'])->name('panel.molinete');
        Route::get('/panel/api/ingresos', [IngresosController::class, 'ultimos'])->name('panel.ingresos');
        Route::get('/panel/api/articulos', [VentasController::class, 'articulos'])->name('panel.articulos');
        Route::post('/panel/api/articulos/barras', [VentasController::class, 'asignarBarras'])->name('panel.articulos.barras');
        Route::post('/panel/api/ventas', [VentasController::class, 'vender'])->name('panel.ventas');
        Route::get('/panel/api/caja', [VentasController::class, 'caja'])->name('panel.caja');
    });
});

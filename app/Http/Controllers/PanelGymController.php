<?php

namespace App\Http\Controllers;

use App\Models\Sede;
use App\Services\Gym\CategoriasArticulos;
use App\Services\Gym\PanelGymService;
use App\Services\Gym\Sucesos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PanelGymController extends Controller
{
    public function index(): View
    {
        return view('panel.index', [
            'sedes' => Sede::orderBy('nombre')->get(['id', 'nombre']),
            'categorias' => CategoriasArticulos::CATEGORIAS,
        ]);
    }

    /** GET /panel/gym/resumen?sede=ID  -> datos de hoy (inicio, adentro, vencimientos) */
    public function resumen(Request $request, PanelGymService $panel): JsonResponse
    {
        return response()->json($panel->resumen($this->sedeId($request)));
    }

    /** GET /panel/api/periodo?sede=ID&tipo=dia|semana|mes&fecha=YYYY-MM-DD */
    public function periodo(Request $request, PanelGymService $panel): JsonResponse
    {
        $request->validate([
            'tipo' => ['nullable', 'in:dia,semana,mes'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json($panel->periodo(
            $this->sedeId($request),
            (string) $request->input('tipo', 'dia'),
            $request->input('fecha')
        ));
    }

    /** GET /panel/api/categorias -> articulos con su categoria */
    public function categorias(PanelGymService $panel): JsonResponse
    {
        return response()->json([
            'categorias' => CategoriasArticulos::CATEGORIAS,
            'articulos' => $panel->articulosParaCategorizar(),
        ]);
    }

    /** POST /panel/api/categorias {nombre, categoria} (categoria = auto para volver a la automatica) */
    public function guardarCategoria(Request $request, CategoriasArticulos $categorias): JsonResponse
    {
        $data = $request->validate([
            'nombre' => ['required', 'string', 'max:255'],
            'categoria' => ['required', 'in:auto,'.implode(',', array_keys(CategoriasArticulos::CATEGORIAS))],
        ]);
        $antes = $categorias->categoria($data['nombre']);
        $categorias->asignar($data['nombre'], $data['categoria']);
        $despues = $categorias->categoria($data['nombre']);
        Sucesos::registrar('config', 'categoria', "Cambió la categoría de {$data['nombre']}: {$antes} → {$despues}".($data['categoria'] === 'auto' ? ' (automática)' : ''));

        return response()->json(['ok' => true, 'categoria' => $categorias->categoria($data['nombre'])]);
    }

    private function sedeId(Request $request): ?int
    {
        return $request->integer('sede') ?: null;
    }
}
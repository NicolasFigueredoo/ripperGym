<?php

namespace App\Http\Controllers;

use App\Models\Sede;
use App\Models\User;
use App\Services\Gym\Sucesos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Visor de sucesos (solo admin): todo lo que se hizo en el sistema, con fecha, hora y usuario. */
class SucesosController extends Controller
{
    public function index(): View
    {
        return view('panel.sucesos', [
            'sedes' => Sede::orderBy('nombre')->get(['id', 'nombre']),
            'usuarios' => User::orderBy('name')->get(['id', 'name', 'rol']),
            'categorias' => Sucesos::CATEGORIAS,
        ]);
    }

    /** GET /panel/api/sucesos?desde=&hasta=&sede=&usuario=&categoria=&q=&page=  (csv=1 para descargar) */
    public function listar(Request $request): JsonResponse|StreamedResponse
    {
        $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d'],
            'sede' => ['nullable', 'integer'],
            'usuario' => ['nullable', 'string', 'max:20'],
            'categoria' => ['nullable', 'string', 'max:30'],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $desde = $request->input('desde', today()->subDays(6)->toDateString());
        $hasta = $request->input('hasta', today()->toDateString());

        $q = DB::table('sucesos as x')
            ->leftJoin('sedes as s', 's.id', '=', 'x.sede_id')
            ->whereBetween('x.created_at', [$desde.' 00:00:00', $hasta.' 23:59:59'])
            ->when($request->integer('sede'), fn ($w, $v) => $w->where('x.sede_id', $v))
            ->when($request->input('categoria'), fn ($w, $v) => $w->where('x.categoria', $v))
            ->when($request->input('usuario'), function ($w, $v) {
                // "gm" = cambios que vinieron de Gym-Manager (precios); un numero = un usuario del panel
                $v === 'gm' ? $w->whereNull('x.user_id') : $w->where('x.user_id', (int) $v);
            })
            ->when(trim((string) $request->input('q')), function ($w, $v) {
                $w->where(fn ($o) => $o->where('x.descripcion', 'like', "%{$v}%")->orWhere('x.dni', 'like', "{$v}%"));
            })
            ->orderByDesc('x.id');

        $cols = ['x.id', 'x.created_at', 'x.usuario', 'x.rol', 'x.categoria', 'x.accion', 'x.dni', 'x.descripcion', 'x.detalle', 'x.ip', 's.nombre as sede'];

        if ($request->boolean('csv')) {
            return $this->csv($q->limit(20000)->get($cols), $desde, $hasta);
        }

        $pag = $q->paginate(100, $cols);
        $items = collect($pag->items())->map(function ($f) {
            $f->detalle = $f->detalle ? json_decode($f->detalle, true) : null;

            return $f;
        });

        return response()->json([
            'sucesos' => $items,
            'pagina' => $pag->currentPage(),
            'paginas' => $pag->lastPage(),
            'total' => $pag->total(),
            'desde' => $desde,
            'hasta' => $hasta,
        ]);
    }

    private function csv($filas, string $desde, string $hasta): StreamedResponse
    {
        return response()->streamDownload(function () use ($filas) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");   // BOM para que Excel lea bien las tildes
            fputcsv($out, ['Fecha', 'Hora', 'Usuario', 'Rol', 'Sede', 'Tipo', 'DNI', 'Descripción', 'IP'], ';');
            foreach ($filas as $f) {
                fputcsv($out, [
                    substr((string) $f->created_at, 0, 10), substr((string) $f->created_at, 11, 8), $f->usuario, $f->rol, $f->sede,
                    Sucesos::CATEGORIAS[$f->categoria] ?? $f->categoria, $f->dni, $f->descripcion, $f->ip,
                ], ';');
            }
            fclose($out);
        }, "sucesos_{$desde}_{$hasta}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}

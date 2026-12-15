<?php

namespace App\Http\Controllers;

use App\Models\Sede;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Pasadas por el molinete en vivo: pantalla completa (otra pestaña) y cajita emergente del panel. */
class IngresosController extends Controller
{
    /** GET /panel/molinete?sede=ID */
    public function pantalla(Request $request): View
    {
        return view('panel.molinete', [
            'sedes' => Sede::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'sedeInicial' => $request->integer('sede') ?: null,
        ]);
    }

    /**
     * GET /panel/api/ingresos?sede=ID&despues=ID
     * Sin "despues": las ultimas 12 pasadas. Con "despues": las nuevas desde ese id (para ir consultando cada pocos segundos).
     * Sin sede: todas las sedes.
     */
    public function ultimos(Request $request): JsonResponse
    {
        $request->validate([
            'sede' => ['nullable', 'integer'],
            'despues' => ['nullable', 'integer', 'min:0'],
        ]);
        $sedeId = $request->integer('sede') ?: null;
        $despues = $request->filled('despues') ? $request->integer('despues') : null;

        $q = DB::table('gm_ingresos as i')
            ->join('sedes as s', 's.id', '=', 'i.sede_id')
            ->leftJoin('gm_socios as so', function ($j) {
                $j->on('so.sede_id', '=', 'i.sede_id')->on('so.dni', '=', 'i.dni');
            })
            ->when($sedeId, fn ($w) => $w->where('i.sede_id', $sedeId));

        if ($despues !== null) {
            $filas = (clone $q)->where('i.id', '>', $despues)->orderBy('i.id')->limit(30)->get($this->columnas());
        } else {
            $filas = (clone $q)->orderByDesc('i.id')->limit(12)->get($this->columnas())->reverse()->values();
        }

        $fotos = DB::table('socio_fotos')
            ->whereIn('dni', $filas->pluck('dni')->filter()->unique())
            ->get(['sede_id', 'dni', 'updated_at'])
            ->keyBy(fn ($f) => $f->sede_id.'|'.$f->dni);

        $hoy = Carbon::today();
        $ingresos = $filas->map(function ($f) use ($fotos, $hoy) {
            $foto = $fotos[$f->sede_id.'|'.$f->dni] ?? null;
            $vence = $f->vence ? Carbon::parse($f->vence)->startOfDay() : null;

            return [
                'id' => (int) $f->id,
                'sede_id' => (int) $f->sede_id,
                'sede' => $f->sede,
                'hora' => substr((string) $f->ingreso_at, 11, 5),
                'ingreso_at' => (string) $f->ingreso_at,
                'dni' => $f->dni,
                'nombre' => trim(($f->apellido ?? '').' '.($f->nombre ?? '')) ?: ($f->dni ? 'DNI '.$f->dni : 'Llavero '.($f->tarjeta ?? '?')),
                'denegado' => (bool) $f->denegado,
                'motivo' => $f->motivo,
                'actividad' => $f->actividad ?: $f->observacion,
                'metodo' => $f->metodo,
                'vence' => $vence?->toDateString(),
                'dias' => $vence ? (int) $hoy->diffInDays($vence, false) : null,
                'clases' => $f->por_clases ? (int) $f->clases : null,
                'foto' => $foto ? route('panel.socios.foto', ['sede' => $f->sede_id, 'dni' => $f->dni, 'v' => strtotime((string) $foto->updated_at)]) : null,
            ];
        })->values();

        $ultimoId = $despues !== null
            ? max($despues, (int) ($ingresos->last()['id'] ?? 0))
            : (int) ((clone $q)->max('i.id') ?? 0);

        return response()->json([
            'ingresos' => $ingresos,
            'ultimo_id' => $ultimoId,
            'ahora' => now()->format('Y-m-d H:i:s'),
        ]);
    }

    private function columnas(): array
    {
        return ['i.id', 'i.sede_id', 's.nombre as sede', 'i.ingreso_at', 'i.dni', 'i.apellido', 'i.nombre', 'i.tarjeta', 'i.denegado', 'i.motivo',
            'i.actividad', 'i.metodo', 'so.vence', 'so.clases', 'so.por_clases', 'so.observacion'];
    }
}

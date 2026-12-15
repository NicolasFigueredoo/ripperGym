<?php

namespace App\Services\Gym;

use Illuminate\Support\Facades\DB;

/**
 * Caja del dia de una sede: cuotas y productos cobrados hoy, en efectivo y Mercado Pago.
 * Junta lo que ya esta en Gym-Manager (gm_cuotas / gm_ventas, que sincroniza el agente)
 * con lo cobrado en el panel que todavia no llego (gm_cambios), sin contar dos veces:
 * lo cobrado en el panel lleva la marca "PANEL-<id>" en el detalle de Gym-Manager.
 * Lo que se esta anulando (cambio "anular" pendiente) ya no suma.
 *
 * Cada movimiento trae "ref" para poder anularlo:
 *   gm:cuotasocio:<Id>  /  gm:ventas:<Id>   -> fila que ya esta en Gym-Manager
 *   cambio:<id>                             -> cobro/venta del panel que todavia no llego
 */
class CajaDia
{
    public function __construct(private CategoriasArticulos $categorias) {}

    public function hoy(int $sedeId): array
    {
        $desde = today()->format('Y-m-d 00:00:00');
        $hasta = today()->format('Y-m-d 23:59:59');
        $movs = [];
        $yaEnGm = [];
        [$anulandoGm, $anulandoCambio] = $this->anulacionesPendientes($sedeId);

        foreach (['cuota' => ['gm_cuotas', 'cuotasocio'], 'producto' => ['gm_ventas', 'ventas']] as $tipo => [$tabla, $tablaGm]) {
            $filas = DB::table($tabla)
                ->where('sede_id', $sedeId)->where('cobrado', true)
                ->whereBetween('pagado_at', [$desde, $hasta])
                ->orderBy('pagado_at')
                ->get();
            foreach ($filas as $f) {
                $cambioId = preg_match('/PANEL-(\d+)/', (string) $f->detalle, $m) ? (int) $m[1] : null;
                if ($cambioId) {
                    $yaEnGm[$cambioId] = true;
                }
                $ref = "gm:{$tablaGm}:{$f->origen_id}";
                if (isset($anulandoGm[$ref]) || ($cambioId && isset($anulandoCambio[$cambioId]))) {
                    continue;
                }
                $movs[] = [
                    'ref' => $ref,
                    'hora' => substr((string) $f->pagado_at, 11, 5),
                    'tipo' => $tipo,
                    'concepto' => $tipo === 'cuota' ? ($f->actividad ?: $f->articulo ?: 'Cuota') : ($f->articulo ?: 'Producto'),
                    'socio' => $tipo === 'cuota' ? trim(($f->apellido ?? '').' '.($f->nombre ?? '')) : '',
                    'medio' => $f->pago_electronico ? 'mp' : 'efectivo',
                    'importe' => (float) $f->precio,
                    'usuario' => $f->usuario_cobra,
                    'origen' => $cambioId ? 'panel' : 'gym-manager',
                    'pendiente' => false,
                    // la segunda parte de un producto pagado mixto (PANEL-12-3b) no suma unidades
                    'cuenta' => ! preg_match('/PANEL-\d+-\d+b/', (string) $f->detalle),
                ];
            }
        }

        // Cobrado en el panel que todavia no aparece en Gym-Manager
        $cambios = DB::table('gm_cambios as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.sede_id', $sedeId)->whereIn('c.tipo', ['cobro', 'venta'])
            ->whereNotIn('c.estado', ['error', 'cancelado'])
            ->whereBetween('c.created_at', [$desde, $hasta])
            ->get(['c.id', 'c.tipo', 'c.datos', 'c.created_at', 'u.name']);
        foreach ($cambios as $c) {
            if (isset($yaEnGm[$c->id]) || isset($anulandoCambio[$c->id])) {
                continue;
            }
            $d = json_decode($c->datos, true);
            $base = ['ref' => 'cambio:'.$c->id, 'hora' => substr((string) $c->created_at, 11, 5), 'usuario' => $d['usuario'] ?? $c->name,
                'origen' => 'panel', 'pendiente' => true];
            if ($c->tipo === 'cobro') {
                foreach (['efectivo', 'mp'] as $medio) {
                    if (($d[$medio] ?? 0) > 0) {
                        $movs[] = $base + ['tipo' => 'cuota', 'concepto' => $d['actividad'] ?? 'Cuota',
                            'socio' => trim(($d['apellido'] ?? '').' '.($d['nombre'] ?? '')), 'medio' => $medio,
                            'importe' => (float) $d[$medio], 'cuenta' => true];
                    }
                }
            } else {
                foreach ($d['filas'] ?? [] as $f) {
                    $movs[] = $base + ['tipo' => 'producto', 'concepto' => $f['a'] ?? 'Producto', 'socio' => '',
                        'medio' => ! empty($f['mp']) ? 'mp' : 'efectivo', 'importe' => (float) ($f['p'] ?? 0),
                        'cuenta' => ! empty($f['st'])];
                }
            }
        }

        usort($movs, fn ($a, $b) => strcmp($b['hora'], $a['hora']));

        return [
            'fecha' => today()->toDateString(),
            'movimientos' => $movs,
        ];
    }

    /** Refs que se estan anulando: filas de Gym-Manager y cobros/ventas del panel */
    private function anulacionesPendientes(int $sedeId): array
    {
        $gm = [];
        $cambio = [];
        $filas = DB::table('gm_cambios')->where('sede_id', $sedeId)->where('tipo', 'anular')
            ->whereIn('estado', ['pendiente', 'enviado', 'aplicado'])
            ->where('created_at', '>=', today()->subDay())
            ->get(['datos']);
        foreach ($filas as $f) {
            $d = json_decode($f->datos, true);
            if (! empty($d['gm_id'])) {
                $gm["gm:{$d['tabla']}:{$d['gm_id']}"] = true;
            }
            if (! empty($d['cambio_id'])) {
                $cambio[(int) $d['cambio_id']] = true;
            }
        }

        return [$gm, $cambio];
    }
}

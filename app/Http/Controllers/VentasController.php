<?php

namespace App\Http\Controllers;

use App\Services\Gym\CajaDia;
use App\Services\Gym\CambiosSocios;
use App\Services\Gym\CategoriasArticulos;
use App\Services\Gym\Sucesos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Venta de productos en el mostrador y caja del dia (admin y cajero). */
class VentasController extends Controller
{
    /**
     * GET /panel/api/articulos?sede=ID -> productos de Gym-Manager con precio, stock, categoria
     * y codigos de barras (el de Gym-Manager + los asignados desde el panel).
     */
    public function articulos(Request $request, CategoriasArticulos $categorias): JsonResponse
    {
        $request->validate(['sede' => ['required', 'integer', 'exists:sedes,id']]);

        $asignados = [];
        foreach (DB::table('gm_articulo_barras')->get(['barras', 'nombre']) as $b) {
            $asignados[$b->nombre][] = $b->barras;
        }

        $lista = DB::table('gm_articulos')
            ->where('sede_id', $request->integer('sede'))
            ->orderBy('nombre')
            ->get(['codigo', 'nombre', 'precio', 'stock'])
            ->filter(fn ($a) => trim((string) $a->nombre) !== '')
            ->map(function ($a) use ($categorias, $asignados) {
                $barras = $asignados[$categorias->normalizar($a->nombre)] ?? [];
                $propio = ! str_starts_with((string) $a->codigo, 'SIN-COD-');
                if ($propio) {
                    array_unshift($barras, (string) $a->codigo);
                }

                return [
                    'codigo' => $a->codigo,
                    'nombre' => trim($a->nombre),
                    'precio' => (float) $a->precio,
                    'stock' => (int) $a->stock,
                    'categoria' => $categorias->categoria($a->nombre),
                    'barras' => array_values(array_unique($barras)),
                    'barras_gm' => $propio,
                ];
            })
            ->values();

        return response()->json(['articulos' => $lista]);
    }

    /**
     * POST /panel/api/articulos/barras {sede_id, codigo, barras}
     * Asigna un codigo de barras escaneado a un producto que no lo tiene en Gym-Manager.
     * Si el codigo ya estaba asignado a otro producto, pasa a este.
     */
    public function asignarBarras(Request $request, CategoriasArticulos $categorias): JsonResponse
    {
        $d = $request->validate([
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'codigo' => ['required', 'string', 'max:80'],
            'barras' => ['required', 'string', 'max:80', 'regex:/^[\x21-\x7E]+$/'],
        ], ['barras.regex' => 'El código escaneado tiene caracteres raros. Probá escanear de nuevo.']);
        $barras = trim($d['barras']);

        $art = DB::table('gm_articulos')->where('sede_id', $d['sede_id'])->where('codigo', $d['codigo'])->first();
        if (! $art || trim((string) $art->nombre) === '') {
            throw ValidationException::withMessages(['codigo' => 'Ese producto ya no existe en Gym-Manager.']);
        }
        $deGm = DB::table('gm_articulos')->where('sede_id', $d['sede_id'])->where('codigo', $barras)->first();
        if ($deGm && $deGm->codigo !== $art->codigo) {
            throw ValidationException::withMessages(['barras' => 'Ese código ya es de "'.trim($deGm->nombre).'" en Gym-Manager. Cambialo allá si está mal.']);
        }

        $nombre = $categorias->normalizar($art->nombre);
        $antes = DB::table('gm_articulo_barras')->where('barras', $barras)->value('nombre');
        DB::table('gm_articulo_barras')->updateOrInsert(
            ['barras' => $barras],
            ['nombre' => $nombre, 'user_id' => $request->user()->id, 'updated_at' => now(), 'created_at' => now()]
        );
        Sucesos::registrar('config', 'codigo_barras', "Asignó el código de barras {$barras} a ".trim($art->nombre)
            .($antes && $antes !== $nombre ? " (antes era de {$antes})" : ''), (int) $d['sede_id'], null, ['barras' => $barras, 'articulo' => $art->codigo]);

        return response()->json(['ok' => true]);
    }

    /**
     * POST /panel/api/ventas {sede_id, items:[{codigo, cantidad}], medio, efectivo}
     * Mixto: "efectivo" es lo que paga en efectivo, el resto va a Mercado Pago.
     */
    public function vender(Request $request, CambiosSocios $cambios): JsonResponse
    {
        $d = $request->validate([
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'items' => ['required', 'array', 'min:1', 'max:40'],
            'items.*.codigo' => ['required', 'string', 'max:80'],
            'items.*.cantidad' => ['required', 'integer', 'min:1', 'max:50'],
            'medio' => ['required', 'in:efectivo,mp,mixto'],
            'efectivo' => ['nullable', 'numeric', 'min:0'],
        ], ['items.required' => 'El carrito está vacío.']);

        $sedeId = (int) $d['sede_id'];
        $arts = DB::table('gm_articulos')->where('sede_id', $sedeId)
            ->whereIn('codigo', array_column($d['items'], 'codigo'))
            ->get(['codigo', 'nombre', 'precio'])->keyBy('codigo');

        // Una fila por unidad, como Gym-Manager
        $unidades = [];
        foreach ($d['items'] as $it) {
            $a = $arts[$it['codigo']] ?? null;
            if (! $a) {
                throw ValidationException::withMessages(['items' => "El producto {$it['codigo']} ya no existe en Gym-Manager."]);
            }
            for ($i = 0; $i < (int) $it['cantidad']; $i++) {
                $unidades[] = ['c' => $a->codigo, 'a' => trim($a->nombre), 'p' => round((float) $a->precio, 2)];
            }
        }
        if (count($unidades) > 200) {
            throw ValidationException::withMessages(['items' => 'Demasiadas unidades en una sola venta.']);
        }
        $total = round(array_sum(array_column($unidades, 'p')), 2);

        $efectivo = match ($d['medio']) {
            'efectivo' => $total,
            'mp' => 0.0,
            'mixto' => round((float) ($d['efectivo'] ?? 0), 2),
        };
        if ($d['medio'] === 'mixto' && ($efectivo <= 0 || $efectivo >= $total)) {
            throw ValidationException::withMessages(['efectivo' => 'En mixto, el efectivo tiene que ser más que $0 y menos que el total.']);
        }

        $filas = $this->repartir($unidades, $efectivo);
        $user = $request->user();
        $id = $cambios->encolarVenta($sedeId, $filas, $user->name, $user->id);

        $detalle = [];
        foreach ($unidades as $u) {
            $detalle[$u['a']] = ($detalle[$u['a']] ?? 0) + 1;
        }
        $mp = round($total - $efectivo, 2);
        Sucesos::registrar('venta', 'venta', 'Vendió '.implode(', ', array_map(fn ($n, $c) => "{$c}× {$n}", array_keys($detalle), $detalle))
            .' por '.Sucesos::pesos($total).' ('.($mp > 0 && $efectivo > 0 ? 'efectivo '.Sucesos::pesos($efectivo).' + MP '.Sucesos::pesos($mp) : ($mp > 0 ? 'Mercado Pago' : 'efectivo')).')',
            $sedeId, null, ['items' => $detalle, 'total' => $total, 'efectivo' => $efectivo, 'mp' => $mp, 'cambio_id' => $id]);

        return response()->json(['ok' => true, 'id' => $id, 'total' => $total, 'efectivo' => $efectivo, 'mp' => round($total - $efectivo, 2)]);
    }

    /** POST /panel/api/caja/anular {sede_id, ref} (solo admin) -> borra el cobro/venta, tambien de Gym-Manager */
    public function anular(Request $request, CambiosSocios $cambios): JsonResponse
    {
        $d = $request->validate([
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'ref' => ['required', 'string', 'max:60'],
        ]);
        $user = $request->user();
        $que = $this->describirRef((int) $d['sede_id'], $d['ref']);
        $msg = $cambios->anular((int) $d['sede_id'], $d['ref'], $user->name, $user->id);
        Sucesos::registrar('caja', 'anular', "Anuló {$que} · {$msg}", (int) $d['sede_id'], null, ['ref' => $d['ref']]);

        return response()->json(['ok' => true, 'mensaje' => $msg]);
    }

    /** Texto para el visor de sucesos: que movimiento se anulo */
    private function describirRef(int $sedeId, string $ref): string
    {
        if (preg_match('/^gm:(cuotasocio|ventas):(\d+)$/', $ref, $m)) {
            $f = DB::table($m[1] === 'cuotasocio' ? 'gm_cuotas' : 'gm_ventas')->where('sede_id', $sedeId)->where('origen_id', (int) $m[2])->first();
            if ($f) {
                $socio = trim(($f->apellido ?? '').' '.($f->nombre ?? ''));

                return ($m[1] === 'cuotasocio' ? 'cobro de ' : 'venta de ').($f->actividad ?? $f->articulo ?? '').' '.Sucesos::pesos((float) $f->precio)
                    .($socio && $socio !== 'CAJA' ? " de {$socio}" : '').' del '.date('d/m H:i', strtotime((string) ($f->pagado_at ?? $f->fecha_venta)));
            }
        }
        if (preg_match('/^cambio:(\d+)$/', $ref, $m)) {
            $c = DB::table('gm_cambios')->where('id', (int) $m[1])->first();
            if ($c) {
                $x = json_decode($c->datos, true);
                $importe = $c->tipo === 'cobro' ? ($x['efectivo'] ?? 0) + ($x['mp'] ?? 0) : array_sum(array_column($x['filas'] ?? [], 'p'));

                return ($c->tipo === 'cobro' ? 'cobro de '.($x['actividad'] ?? 'cuota').' de '.trim(($x['apellido'] ?? '').' '.($x['nombre'] ?? '')) : 'venta del panel')
                    .' '.Sucesos::pesos((float) $importe);
            }
        }

        return 'movimiento '.$ref;
    }

    /** GET /panel/api/caja?sede=ID -> caja del dia */
    public function caja(Request $request, CajaDia $caja): JsonResponse
    {
        $request->validate(['sede' => ['required', 'integer', 'exists:sedes,id']]);

        return response()->json($caja->hoy($request->integer('sede')));
    }

    /**
     * Reparte las unidades entre efectivo y Mercado Pago. Si una unidad queda partida,
     * se registra en dos filas (efectivo y MP) y solo la primera descuenta stock.
     * m = marca de la fila (PANEL-<id>-<m> en el detalle de Gym-Manager).
     */
    private function repartir(array $unidades, float $efectivo): array
    {
        $filas = [];
        $resta = $efectivo;
        foreach ($unidades as $i => $u) {
            $n = $i + 1;
            if ($resta >= $u['p'] - 0.001) {
                $filas[] = $u + ['mp' => 0, 'st' => 1, 'm' => (string) $n];
                $resta = round($resta - $u['p'], 2);
            } elseif ($resta > 0) {
                $filas[] = ['c' => $u['c'], 'a' => $u['a'], 'p' => $resta, 'mp' => 0, 'st' => 1, 'm' => (string) $n];
                $filas[] = ['c' => $u['c'], 'a' => $u['a'], 'p' => round($u['p'] - $resta, 2), 'mp' => 1, 'st' => 0, 'm' => $n.'b'];
                $resta = 0;
            } else {
                $filas[] = $u + ['mp' => 1, 'st' => 1, 'm' => (string) $n];
            }
        }

        return $filas;
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\Gym\CajaDia;
use App\Services\Gym\CambiosSocios;
use App\Services\Gym\CategoriasArticulos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Venta de productos en el mostrador y caja del dia (admin y cajero). */
class VentasController extends Controller
{
    /** GET /panel/api/articulos?sede=ID -> productos de Gym-Manager con precio, stock y categoria */
    public function articulos(Request $request, CategoriasArticulos $categorias): JsonResponse
    {
        $request->validate(['sede' => ['required', 'integer', 'exists:sedes,id']]);

        $lista = DB::table('gm_articulos')
            ->where('sede_id', $request->integer('sede'))
            ->orderBy('nombre')
            ->get(['codigo', 'nombre', 'precio', 'stock'])
            ->filter(fn ($a) => trim((string) $a->nombre) !== '')
            ->map(fn ($a) => [
                'codigo' => $a->codigo,
                'nombre' => trim($a->nombre),
                'precio' => (float) $a->precio,
                'stock' => (int) $a->stock,
                'categoria' => $categorias->categoria($a->nombre),
            ])
            ->values();

        return response()->json(['articulos' => $lista]);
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
        $msg = $cambios->anular((int) $d['sede_id'], $d['ref'], $user->name, $user->id);

        return response()->json(['ok' => true, 'mensaje' => $msg]);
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

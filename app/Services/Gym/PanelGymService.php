<?php

namespace App\Services\Gym;

use App\Models\Sede;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Consultas del panel admin. $sedeId = null => todas las sedes.
 * "Adentro" = socios con ingreso aceptado en los ultimos N minutos (config gym.permanencia_minutos, default 90).
 */
class PanelGymService
{
    private const DIAS = ['Domingo', 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado'];

    private const DIAS_CORTOS = ['Dom', 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb'];

    private const MESES = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];

    private int $permanencia;

    public function __construct(private CategoriasArticulos $categorias)
    {
        $this->permanencia = (int) config('gym.permanencia_minutos', 90);
    }

    // =====================================================================
    //  HOY (inicio, adentro, vencimientos) - se refresca cada 30 s
    // =====================================================================

    public function resumen(?int $sedeId = null): array
    {
        $cobros = $this->cobrosHoy($sedeId);
        $productos = $this->productosHoy($sedeId);

        return [
            'generado_at' => now()->format('Y-m-d H:i:s'),
            'permanencia_minutos' => $this->permanencia,
            'sedes' => $this->porSede(),
            'adentro' => $this->adentro($sedeId),
            'ingresos_hoy' => $this->ingresosHoy($sedeId),
            'cobros_hoy' => $cobros,
            'rubros_hoy' => $this->rubros($cobros, $productos),
            'productos_hoy' => $productos,
            'horarios_pico' => $this->horariosPico($sedeId),
            'vencimientos' => $this->vencimientos($sedeId),
        ];
    }

    public function porSede(): array
    {
        return Sede::orderBy('nombre')->get()->map(function (Sede $s) {
            return [
                'id' => $s->id,
                'nombre' => $s->nombre,
                'agente_online' => $s->agenteOnline(),
                'ultimo_contacto_at' => $s->ultimo_contacto_at?->format('Y-m-d H:i:s'),
                'adentro' => $this->adentro($s->id)['cantidad'],
                'ingresos_hoy' => $this->ingresosHoy($s->id)['socios'],
                'cobrado_hoy' => $this->cobrosHoy($s->id)['total']['total'],
            ];
        })->all();
    }

    public function adentro(?int $sedeId = null): array
    {
        $ahora = now();
        $filas = $this->q('gm_ingresos', $sedeId)
            ->join('sedes', 'sedes.id', '=', 'gm_ingresos.sede_id')
            ->where('gm_ingresos.denegado', false)
            ->whereBetween('gm_ingresos.ingreso_at', [$ahora->copy()->subMinutes($this->permanencia), $ahora])
            ->orderByDesc('gm_ingresos.ingreso_at')
            ->get(['gm_ingresos.sede_id', 'sedes.nombre as sede', 'dni', 'tarjeta', 'gm_ingresos.nombre', 'apellido', 'actividad', 'ingreso_at']);

        $personas = $filas
            ->unique(fn ($r) => $r->sede_id.'|'.($r->dni ?: $r->tarjeta))
            ->map(fn ($r) => [
                'sede_id' => $r->sede_id,
                'sede' => $r->sede,
                'dni' => $r->dni,
                'nombre' => trim($r->nombre.' '.$r->apellido),
                'actividad' => $r->actividad,
                'ingreso_at' => Carbon::parse($r->ingreso_at)->format('H:i'),
                'salida_estimada' => Carbon::parse($r->ingreso_at)->addMinutes($this->permanencia)->format('H:i'),
            ])
            ->values();

        return ['cantidad' => $personas->count(), 'personas' => $personas->all()];
    }

    public function ingresosHoy(?int $sedeId = null): array
    {
        return $this->ingresosEntre($sedeId, $this->hoy()[0], $this->hoy()[1]);
    }

    public function cobrosHoy(?int $sedeId = null): array
    {
        return $this->cobrosEntre($sedeId, $this->hoy()[0], $this->hoy()[1]);
    }

    public function productosHoy(?int $sedeId = null): array
    {
        return $this->productosEntre($sedeId, $this->hoy()[0], $this->hoy()[1]);
    }

    /** Promedio de ingresos por hora (ultimos N dias) y matriz dia-semana x hora */
    public function horariosPico(?int $sedeId = null, int $dias = 30): array
    {
        $hora = $this->sqlHora('ingreso_at');
        $dow = $this->sqlDiaSemana('ingreso_at');

        $rows = $this->q('gm_ingresos', $sedeId)
            ->where('denegado', false)
            ->where('ingreso_at', '>=', now()->subDays($dias)->startOfDay())
            ->selectRaw("{$dow} as dow, {$hora} as hora, COUNT(*) as cantidad")
            ->groupByRaw("{$dow}, {$hora}")
            ->get();

        $porHora = array_fill(0, 24, 0);
        $matriz = array_fill(0, 7, array_fill(0, 24, 0));
        foreach ($rows as $r) {
            $porHora[(int) $r->hora] += (int) $r->cantidad;
            $matriz[(int) $r->dow][(int) $r->hora] += (int) $r->cantidad;
        }
        $semanas = max(1, $dias / 7);

        return [
            'dias' => $dias,
            'promedio_por_hora' => array_map(fn ($c) => round($c / $dias, 1), $porHora),
            'promedio_dia_hora' => array_map(fn ($fila) => array_map(fn ($c) => round($c / $semanas, 1), $fila), $matriz),
        ];
    }

    public function vencimientos(?int $sedeId = null, int $dias = 7): array
    {
        return $this->q('gm_socios', $sedeId)
            ->join('sedes', 'sedes.id', '=', 'gm_socios.sede_id')
            ->whereBetween('vence', [today()->toDateString(), today()->addDays($dias)->toDateString()])
            ->orderBy('vence')
            ->get(['sedes.nombre as sede', 'dni', 'gm_socios.nombre', 'apellido', 'telefono', 'vence', 'observacion as plan'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    // =====================================================================
    //  PERIODO (dia / semana / mes) - ingresos, cobros, productos
    // =====================================================================

    public function periodo(?int $sedeId, string $tipo, ?string $fecha): array
    {
        $r = $this->rango($tipo, $fecha);
        $d = $r['desde']->format('Y-m-d H:i:s');
        $h = $r['hasta']->format('Y-m-d H:i:s');
        $porHora = $r['tipo'] === 'dia';

        // ---- serie (por hora si es un dia, por dia si es semana/mes)
        $bIng = $porHora ? $this->sqlHora('ingreso_at') : $this->sqlDia('ingreso_at');
        $ing = $this->q('gm_ingresos', $sedeId)->where('denegado', false)->whereBetween('ingreso_at', [$d, $h])
            ->selectRaw("{$bIng} as b, COUNT(*) as pasadas, COUNT(DISTINCT dni) as socios")
            ->groupByRaw($bIng)->get()->keyBy(fn ($x) => $this->claveBucket($x->b, $porHora));

        $cob = [];
        foreach (['cuotas' => 'gm_cuotas', 'ventas' => 'gm_ventas'] as $k => $tabla) {
            $b = $porHora ? $this->sqlHora('pagado_at') : $this->sqlDia('pagado_at');
            $cob[$k] = $this->q($tabla, $sedeId)->where('cobrado', true)->whereBetween('pagado_at', [$d, $h])
                ->selectRaw("{$b} as b, COALESCE(SUM(precio),0) as total")
                ->groupByRaw($b)->get()->keyBy(fn ($x) => $this->claveBucket($x->b, $porHora));
        }

        $serie = [];
        foreach ($this->buckets($r, $ing->keys()->all()) as $clave => $etiqueta) {
            $serie[] = [
                'clave' => $clave,
                'etiqueta' => $etiqueta,
                'socios' => (int) ($ing[$clave]->socios ?? 0),
                'pasadas' => (int) ($ing[$clave]->pasadas ?? 0),
                'cuotas' => (float) ($cob['cuotas'][$clave]->total ?? 0),
                'ventas' => (float) ($cob['ventas'][$clave]->total ?? 0),
            ];
        }

        // ---- horarios pico dentro del periodo
        $hora = $this->sqlHora('ingreso_at');
        $pico = array_fill(0, 24, 0);
        $this->q('gm_ingresos', $sedeId)->where('denegado', false)->whereBetween('ingreso_at', [$d, $h])
            ->selectRaw("{$hora} as hora, COUNT(*) as c")->groupByRaw($hora)->get()
            ->each(function ($x) use (&$pico) { $pico[(int) $x->hora] += (int) $x->c; });
        $fin = min($r['hasta'], CarbonImmutable::today()->endOfDay())->startOfDay();
        $diasTranscurridos = max(1, (int) round(abs($r['desde']->startOfDay()->diffInDays($fin))) + 1);

        $productos = $this->productosEntre($sedeId, $d, $h);
        $cobros = $this->cobrosEntre($sedeId, $d, $h);
        $porCategoria = [];
        foreach (array_keys(CategoriasArticulos::CATEGORIAS) as $cat) {
            $lista = array_filter($productos, fn ($p) => $p['categoria'] === $cat);
            $porCategoria[$cat] = [
                'cantidad' => array_sum(array_column($lista, 'cantidad')),
                'total' => array_sum(array_column($lista, 'total')),
                'efectivo' => array_sum(array_column($lista, 'efectivo')),
                'electronico' => array_sum(array_column($lista, 'electronico')),
            ];
        }

        return [
            'generado_at' => now()->format('Y-m-d H:i:s'),
            'rango' => [
                'tipo' => $r['tipo'],
                'fecha' => $r['fecha'],
                'desde' => $r['desde']->format('Y-m-d'),
                'hasta' => $r['hasta']->format('Y-m-d'),
                'etiqueta' => $r['etiqueta'],
                'anterior' => $r['anterior'],
                'siguiente' => $r['siguiente'],
                'es_actual' => $r['es_actual'],
                'dias' => (int) $diasTranscurridos,
            ],
            'ingresos' => $this->ingresosEntre($sedeId, $d, $h),
            'cobros' => $cobros,
            'rubros' => $this->rubros($cobros, $productos),
            'serie' => $serie,
            'pico' => array_map(fn ($c) => round($c / $diasTranscurridos, 1), $pico),
            'categorias' => $porCategoria,
            'productos' => $productos,
            'stock' => $this->stock($sedeId),
        ];
    }

    /** Lista de articulos (vendidos o en stock) con su categoria, para la pantalla de categorias */
    public function articulosParaCategorizar(): array
    {
        $ventas = DB::table('gm_ventas')->selectRaw('articulo, COUNT(*) as c')->whereNotNull('articulo')->groupBy('articulo')->get();
        $items = [];
        foreach ($ventas as $v) {
            $k = $this->categorias->normalizar($v->articulo);
            $items[$k] ??= ['nombre' => trim($v->articulo), 'ventas' => 0];
            $items[$k]['ventas'] += (int) $v->c;
        }
        foreach (DB::table('gm_articulos')->whereNotNull('nombre')->pluck('nombre') as $n) {
            $k = $this->categorias->normalizar($n);
            $items[$k] ??= ['nombre' => trim($n), 'ventas' => 0];
        }
        $out = [];
        foreach ($items as $it) {
            $out[] = $it + [
                'categoria' => $this->categorias->categoria($it['nombre']),
                'automatica' => $this->categorias->adivinar($it['nombre']),
                'manual' => $this->categorias->esManual($it['nombre']),
            ];
        }
        usort($out, fn ($a, $b) => $b['ventas'] <=> $a['ventas'] ?: strcmp($a['nombre'], $b['nombre']));

        return $out;
    }

    // =====================================================================
    //  helpers de consultas
    // =====================================================================

    /**
     * Cobrado separado en rubros:
     *  gym         = cuotas + servicios (pase x dia, lockers) + kiosco (bebidas, barritas)
     *  suplementos = articulos categoria suplementos
     */
    private function rubros(array $cobros, array $productos): array
    {
        $suma = function (string $cat) use ($productos) {
            $l = array_filter($productos, fn ($p) => $p['categoria'] === $cat);

            return [
                'efectivo' => (float) array_sum(array_column($l, 'efectivo')),
                'electronico' => (float) array_sum(array_column($l, 'electronico')),
                'cantidad' => (int) array_sum(array_column($l, 'cantidad')),
            ];
        };
        $tot = fn (array $x) => $x + ['total' => $x['efectivo'] + $x['electronico']];

        $cuotas = $tot(['efectivo' => $cobros['cuotas']['efectivo'], 'electronico' => $cobros['cuotas']['electronico'], 'cantidad' => $cobros['cuotas']['cantidad']]);
        $kiosco = $tot($suma('productos'));
        $servicios = $tot($suma('servicios'));
        $gym = $tot([
            'efectivo' => $cuotas['efectivo'] + $kiosco['efectivo'] + $servicios['efectivo'],
            'electronico' => $cuotas['electronico'] + $kiosco['electronico'] + $servicios['electronico'],
            'cantidad' => $cuotas['cantidad'] + $kiosco['cantidad'] + $servicios['cantidad'],
        ]);

        return [
            'gym' => $gym + ['detalle' => ['cuotas' => $cuotas, 'servicios' => $servicios, 'kiosco' => $kiosco]],
            'suplementos' => $tot($suma('suplementos')),
        ];
    }

    private function ingresosEntre(?int $sedeId, string $desde, string $hasta): array
    {
        $base = fn () => $this->q('gm_ingresos', $sedeId)->whereBetween('ingreso_at', [$desde, $hasta]);

        return [
            // socios distintos (igual que "Socios aceptados" de Gym-Manager)
            'socios' => $base()->where('denegado', false)->distinct()->count('dni'),
            // pasadas por el molinete
            'aceptados' => $base()->where('denegado', false)->count(),
            'rechazados' => $base()->where('denegado', true)->count(),
            'rechazos_por_motivo' => $base()->where('denegado', true)
                ->selectRaw('motivo, COUNT(*) as cantidad')->groupBy('motivo')->orderByDesc('cantidad')
                ->pluck('cantidad', 'motivo')->all(),
        ];
    }

    private function cobrosEntre(?int $sedeId, string $desde, string $hasta): array
    {
        $out = [];
        foreach (['cuotas' => 'gm_cuotas', 'ventas' => 'gm_ventas'] as $clave => $tabla) {
            $rows = $this->q($tabla, $sedeId)
                ->where('cobrado', true)
                ->whereBetween('pagado_at', [$desde, $hasta])
                ->selectRaw('pago_electronico, COUNT(*) as cantidad, COALESCE(SUM(precio),0) as total')
                ->groupBy('pago_electronico')
                ->get();
            $ef = $rows->first(fn ($r) => ! $r->pago_electronico);
            $el = $rows->first(fn ($r) => (bool) $r->pago_electronico);
            $out[$clave] = [
                'efectivo' => (float) ($ef->total ?? 0),
                'electronico' => (float) ($el->total ?? 0),
                'cantidad' => (int) $rows->sum('cantidad'),
            ];
        }
        $ef = $out['cuotas']['efectivo'] + $out['ventas']['efectivo'];
        $el = $out['cuotas']['electronico'] + $out['ventas']['electronico'];
        $out['total'] = ['efectivo' => $ef, 'electronico' => $el, 'total' => $ef + $el];

        return $out;
    }

    /** Ventas agrupadas por articulo (nombre normalizado) con categoria */
    private function productosEntre(?int $sedeId, string $desde, string $hasta): array
    {
        $rows = $this->q('gm_ventas', $sedeId)
            ->where('cobrado', true)
            ->whereBetween('pagado_at', [$desde, $hasta])
            ->selectRaw('articulo, pago_electronico, COUNT(*) as cantidad, COALESCE(SUM(precio),0) as total')
            ->groupBy('articulo', 'pago_electronico')
            ->get();

        $items = [];
        foreach ($rows as $r) {
            $k = $this->categorias->normalizar($r->articulo);
            $items[$k] ??= [
                'articulo' => trim((string) $r->articulo) ?: 'Sin nombre',
                'categoria' => $this->categorias->categoria($r->articulo),
                'cantidad' => 0, 'total' => 0.0, 'efectivo' => 0.0, 'electronico' => 0.0,
            ];
            $items[$k]['cantidad'] += (int) $r->cantidad;
            $items[$k]['total'] += (float) $r->total;
            $items[$k][$r->pago_electronico ? 'electronico' : 'efectivo'] += (float) $r->total;
        }
        $items = array_values($items);
        usort($items, fn ($a, $b) => $b['cantidad'] <=> $a['cantidad'] ?: $b['total'] <=> $a['total']);

        return $items;
    }

    /** Stock actual por articulo (suma de sedes si es "todas") */
    private function stock(?int $sedeId): array
    {
        $items = [];
        foreach ($this->q('gm_articulos', $sedeId)->get(['nombre', 'precio', 'stock']) as $a) {
            $k = $this->categorias->normalizar($a->nombre);
            $items[$k] ??= [
                'nombre' => trim((string) $a->nombre),
                'categoria' => $this->categorias->categoria($a->nombre),
                'precio' => (float) $a->precio,
                'stock' => 0,
            ];
            $items[$k]['stock'] += (int) $a->stock;
        }
        $items = array_values($items);
        usort($items, fn ($a, $b) => $a['stock'] <=> $b['stock'] ?: strcmp($a['nombre'], $b['nombre']));

        return $items;
    }

    /** Rango de fechas para dia / semana (lunes a domingo) / mes */
    private function rango(string $tipo, ?string $fecha): array
    {
        $tipo = in_array($tipo, ['dia', 'semana', 'mes'], true) ? $tipo : 'dia';
        try {
            $f = $fecha ? CarbonImmutable::parse($fecha)->startOfDay() : CarbonImmutable::today();
        } catch (\Throwable) {
            $f = CarbonImmutable::today();
        }
        $hoy = CarbonImmutable::today();

        switch ($tipo) {
            case 'semana':
                $desde = $f->startOfWeek(1); // lunes
                $hasta = $desde->addDays(6)->endOfDay();
                $etiqueta = 'Semana del '.$desde->format('j/n').' al '.$hasta->format('j/n');
                $anterior = $desde->subWeek();
                $siguiente = $desde->addWeek();
                break;
            case 'mes':
                $desde = $f->startOfMonth();
                $hasta = $f->endOfMonth();
                $etiqueta = self::MESES[$desde->month].' '.$desde->year;
                $anterior = $desde->subMonthNoOverflow();
                $siguiente = $desde->addMonthNoOverflow();
                break;
            default:
                $desde = $f;
                $hasta = $f->endOfDay();
                $etiqueta = ($f->isSameDay($hoy) ? 'Hoy, ' : self::DIAS[$f->dayOfWeek].' ').$f->format('j/n/Y');
                $anterior = $f->subDay();
                $siguiente = $f->addDay();
        }

        return [
            'tipo' => $tipo,
            'fecha' => $f->format('Y-m-d'),
            'desde' => $desde,
            'hasta' => $hasta,
            'etiqueta' => $etiqueta,
            'anterior' => $anterior->format('Y-m-d'),
            'siguiente' => $siguiente->greaterThan($hoy) ? null : $siguiente->format('Y-m-d'),
            'es_actual' => $hoy->betweenIncluded($desde, $hasta),
        ];
    }

    /** Claves y etiquetas del eje X */
    private function buckets(array $r, array $horasConDatos): array
    {
        $out = [];
        if ($r['tipo'] === 'dia') {
            $horas = array_map('intval', $horasConDatos);
            $min = min([6, ...$horas]);
            $max = max([23, ...$horas]);
            for ($i = $min; $i <= $max; $i++) {
                $out[(string) $i] = $i.'h';
            }

            return $out;
        }
        for ($d = $r['desde']; $d->lessThanOrEqualTo($r['hasta']); $d = $d->addDay()) {
            $out[$d->format('Y-m-d')] = $r['tipo'] === 'semana'
                ? self::DIAS_CORTOS[$d->dayOfWeek].' '.$d->day
                : (string) $d->day;
        }

        return $out;
    }

    private function claveBucket(mixed $b, bool $porHora): string
    {
        return $porHora ? (string) (int) $b : substr((string) $b, 0, 10);
    }

    private function esMysql(): bool
    {
        return DB::connection()->getDriverName() !== 'sqlite';
    }

    private function sqlHora(string $col): string
    {
        return $this->esMysql() ? "HOUR({$col})" : "CAST(strftime('%H', {$col}) AS INTEGER)";
    }

    private function sqlDia(string $col): string
    {
        return $this->esMysql() ? "DATE({$col})" : "date({$col})";
    }

    private function sqlDiaSemana(string $col): string
    {
        return $this->esMysql() ? "(DAYOFWEEK({$col}) - 1)" : "CAST(strftime('%w', {$col}) AS INTEGER)";
    }

    private function q(string $tabla, ?int $sedeId): Builder
    {
        $q = DB::table($tabla);

        return $sedeId ? $q->where("{$tabla}.sede_id", $sedeId) : $q;
    }

    private function hoy(): array
    {
        return [today()->format('Y-m-d 00:00:00'), today()->format('Y-m-d 23:59:59')];
    }
}
<?php

namespace App\Services\Gym;

use App\Models\Sede;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Recibe los lotes del agente de Windows y los guarda en las tablas gm_*.
 *
 * Modos:
 *  - incremental: filas nuevas (upsert).
 *  - snapshot:    tabla completa en varios lotes; al llegar el lote final se borra lo que no vino.
 *  - ventana:     ultimos N dias de una tabla con fecha; al final se borra lo que no vino dentro de esa ventana.
 */
class SyncService
{
    private const TABLAS = [
        'ingresos' => ['destino' => 'gm_ingresos', 'clave' => ['sede_id', 'registronum'], 'modos' => ['incremental'], 'map' => 'mapIngreso', 'token' => false],
        'cuotasocio' => ['destino' => 'gm_cuotas', 'clave' => ['sede_id', 'origen_id'], 'modos' => ['incremental', 'ventana'], 'map' => 'mapCuota', 'token' => true, 'fecha' => 'fecha_venta'],
        'ventas' => ['destino' => 'gm_ventas', 'clave' => ['sede_id', 'origen_id'], 'modos' => ['incremental', 'ventana'], 'map' => 'mapVenta', 'token' => true, 'fecha' => 'fecha_venta'],
        'personal' => ['destino' => 'gm_socios', 'clave' => ['sede_id', 'dni'], 'modos' => ['snapshot'], 'map' => 'mapSocio', 'token' => true],
        'articulos' => ['destino' => 'gm_articulos', 'clave' => ['sede_id', 'codigo'], 'modos' => ['snapshot'], 'map' => 'mapArticulo', 'token' => true],
        'actividades' => ['destino' => 'gm_actividades', 'clave' => ['sede_id', 'origen_id'], 'modos' => ['snapshot'], 'map' => 'mapActividad', 'token' => true],
        'lockers' => ['destino' => 'gm_lockers', 'clave' => ['sede_id', 'numero'], 'modos' => ['snapshot'], 'map' => 'mapLocker', 'token' => true],
    ];

    public function procesar(Sede $sede, array $p): array
    {
        $origen = (string) ($p['tabla'] ?? '');
        $modo = (string) ($p['modo'] ?? '');
        $def = self::TABLAS[$origen] ?? throw new InvalidArgumentException("Tabla no soportada: {$origen}");

        if (! in_array($modo, $def['modos'], true)) {
            throw new InvalidArgumentException("Modo {$modo} no valido para {$origen}");
        }

        $syncId = $modo === 'incremental' ? null : trim((string) ($p['sync_id'] ?? ''));
        if ($modo !== 'incremental' && $syncId === '') {
            throw new InvalidArgumentException('Falta sync_id');
        }

        $ahora = now()->format('Y-m-d H:i:s');
        $filas = [];
        foreach ((array) ($p['filas'] ?? []) as $raw) {
            if (! is_array($raw)) {
                continue;
            }
            $f = $this->{$def['map']}($raw);
            if ($f === null) {
                continue;
            }
            $f = ['sede_id' => $sede->id] + $f;
            if ($def['token'] && $syncId !== null) {
                $f['sync_token'] = $syncId;
            }
            $f['created_at'] = $ahora;
            $f['updated_at'] = $ahora;
            // clave unica dentro del lote (evita duplicados en el mismo upsert)
            $k = implode('|', array_map(fn ($c) => $f[$c], $def['clave']));
            $filas[$k] = $f;
        }
        $filas = array_values($filas);

        $borradas = 0;
        DB::transaction(function () use ($def, $filas, $p, $syncId, $modo, $sede, &$borradas) {
            foreach (array_chunk($filas, 500) as $chunk) {
                if (in_array($def['destino'], ['gm_articulos', 'gm_actividades'], true)) {
                    $this->registrarCambiosDePrecio($sede, $def['destino'], $chunk);
                }
                $actualizar = array_values(array_diff(array_keys($chunk[0]), [...$def['clave'], 'created_at']));
                DB::table($def['destino'])->upsert($chunk, $def['clave'], $actualizar);
            }

            if (! empty($p['final']) && $syncId !== null) {
                $q = DB::table($def['destino'])
                    ->where('sede_id', $sede->id)
                    ->where(fn ($w) => $w->whereNull('sync_token')->orWhere('sync_token', '!=', $syncId));

                if ($modo === 'ventana') {
                    $desde = $this->fecha($p['desde'] ?? null);
                    if (! $desde) {
                        throw new InvalidArgumentException('Ventana sin fecha desde valida');
                    }
                    $q->where($def['fecha'], '>=', $desde)
                        ->where('origen_id', '<=', (int) ($p['hasta_id'] ?? 0));
                }

                $borradas = $q->delete();
            }
        });

        return ['recibidas' => count($filas), 'borradas' => $borradas];
    }

    /**
     * Los precios se cambian en Gym-Manager: al llegar el snapshot se compara con lo que habia
     * y cada cambio (o producto/actividad nueva) queda en el visor de sucesos.
     */
    private function registrarCambiosDePrecio(Sede $sede, string $tabla, array $chunk): void
    {
        $clave = $tabla === 'gm_articulos' ? 'codigo' : 'origen_id';
        $hayDatos = DB::table($tabla)->where('sede_id', $sede->id)->exists();
        if (! $hayDatos) {
            return;   // primera carga de la sede: no es un cambio
        }
        $antes = DB::table($tabla)->where('sede_id', $sede->id)
            ->whereIn($clave, array_column($chunk, $clave))
            ->get([$clave, 'nombre', 'precio'])->keyBy($clave);
        $que = $tabla === 'gm_articulos' ? 'producto' : 'actividad';

        foreach ($chunk as $f) {
            $a = $antes[$f[$clave]] ?? null;
            $nombre = trim((string) ($f['nombre'] ?? $f[$clave]));
            if (! $a) {
                Sucesos::registrar('precio', 'nuevo_'.$que, "Nuevo {$que} en Gym-Manager: {$nombre} a ".Sucesos::pesos((float) $f['precio']),
                    $sede->id, null, ['precio' => $f['precio']], usuarioTexto: 'Gym-Manager');
            } elseif (round((float) $a->precio, 2) !== round((float) $f['precio'], 2)) {
                Sucesos::registrar('precio', 'precio_'.$que, "Cambió el precio de {$nombre}: ".Sucesos::pesos((float) $a->precio).' → '.Sucesos::pesos((float) $f['precio']),
                    $sede->id, null, ['antes' => (float) $a->precio, 'despues' => (float) $f['precio']], usuarioTexto: 'Gym-Manager');
            }
        }
    }

    // ---------------------------------------------------------------- mappers

    private function mapIngreso(array $r): ?array
    {
        $num = $this->entero($r['registronum'] ?? null);
        $at = $this->combinar($r['fecha'] ?? null, $r['hora'] ?? null);
        if (! $num || ! $at) {
            return null;
        }

        return [
            'registronum' => $num,
            'ingreso_at' => $at,
            'dni' => $this->texto($r['dni'] ?? null, 20),
            'contacto' => $this->texto($r['contacto'] ?? null),
            'apellido' => $this->texto($r['apellido'] ?? null),
            'nombre' => $this->texto($r['nombre'] ?? null),
            'tarjeta' => $this->texto($r['tarjeta'] ?? null, 60),
            'denegado' => $this->bool($r['denegado'] ?? false),
            'motivo' => $this->texto($r['motivo'] ?? null, 100),
            'actividad' => $this->texto($r['actividad'] ?? null, 120),
            'metodo' => $this->texto($r['xdniotarj'] ?? null, 20),
            'terminal' => $this->texto($r['terminal'] ?? null, 60),
        ];
    }

    private function mapCuota(array $r): ?array
    {
        $base = $this->mapVenta($r);
        if ($base === null) {
            return null;
        }

        return $base + [
            'recargos' => $this->decimal($r['recargosydescuentos'] ?? null) ?? 0,
            'actividad' => $this->texto($r['actividad'] ?? null, 120),
            'mp_payment_id' => $this->texto($r['MPpaymentID'] ?? null, 100),
            'mp_external_reference' => $this->texto($r['MPexternalreference'] ?? null, 100),
        ];
    }

    private function mapVenta(array $r): ?array
    {
        $id = $this->entero($r['Id'] ?? null);
        if (! $id) {
            return null;
        }
        $fechaPago = $this->fecha($r['fechapago'] ?? null);

        return [
            'origen_id' => $id,
            'codigo_articulo' => $this->texto($r['codbarart'] ?? null, 60),
            'articulo' => $this->texto($r['articulo'] ?? null),
            'precio' => $this->decimal($r['precio'] ?? null) ?? 0,
            'fecha_venta' => $this->fecha($r['fechaventa'] ?? null),
            'fecha_pago' => $fechaPago,
            'pagado_at' => $fechaPago ? $fechaPago.' '.($this->hora($r['horaventa'] ?? null) ?? '00:00:00') : null,
            'socio_dni' => $this->texto($r['socio'] ?? null, 20),
            'apellido' => $this->texto($r['apellido'] ?? null),
            'nombre' => $this->texto($r['nombre'] ?? null),
            'cobrado' => $this->bool($r['cobrado'] ?? true),
            'detalle' => $this->texto($r['detalle'] ?? null),
            'usuario_cobra' => $this->texto($r['usuariocobraelpago'] ?? null),
            'pago_electronico' => $this->bool($r['pagotarjeta'] ?? false),
        ];
    }

    private function mapSocio(array $r): ?array
    {
        $dni = $this->texto($r['dni'] ?? null, 20);
        if (! $dni) {
            return null;
        }
        $apto = $this->fecha($r['aptomed'] ?? null);

        $f = [
            'dni' => $dni,
            'numero_socio' => $this->texto($r['numsocio'] ?? null, 30),
            'nombre' => $this->texto($r['nombre'] ?? null),
            'apellido' => $this->texto($r['apellido'] ?? null),
            'tarjeta' => $this->texto($r['tarjeta'] ?? null, 60),
            'telefono' => $this->texto($r['telefono'] ?? null, 60),
            'mail' => $this->texto($r['mail'] ?? null),
            'domicilio' => $this->texto($r['domicilio'] ?? null),
            'observacion' => $this->texto($r['observacion'] ?? null),
            'fecha_alta' => $this->fecha($r['fechaalta'] ?? null),
            'vence' => $this->fecha($r['vence'] ?? null),
            'fecha_nacimiento' => $this->fecha($r['fechnac'] ?? null),
            'apto_medico' => $apto === '2000-01-01' ? null : $apto,   // 01/01/2000 = "sin cargar" en Gym-Manager
            'abono' => $this->decimal($r['abono'] ?? null),
            'clases' => $this->entero($r['xclase'] ?? null),
            'por_clases' => $this->bool($r['xclasesiono'] ?? false),
            'hora_desde' => $this->hora($r['horadesde'] ?? null),
            'hora_hasta' => $this->hora($r['horahasta'] ?? null),
            'ingreso_por_dni' => $this->bool($r['ultimingresoxdni'] ?? false),
            'qr_smart_id' => $this->texto($r['qrsmartid'] ?? null, 100),
        ];
        foreach (['lun', 'mar', 'mie', 'jue', 'vie', 'sab', 'dom'] as $dia) {
            $f[$dia] = $this->bool($r[$dia] ?? true);
        }

        return $f;
    }

    private function mapArticulo(array $r): ?array
    {
        $nombre = $this->texto($r['nombrearticulo'] ?? null);
        $codigo = $this->texto($r['codigobarras'] ?? null, 80) ?? ($nombre ? 'SIN-COD-'.substr(md5($nombre), 0, 10) : null);
        if (! $codigo) {
            return null;
        }

        return [
            'codigo' => $codigo,
            'nombre' => $nombre,
            'precio' => $this->decimal($r['precioart'] ?? null) ?? 0,
            'stock' => $this->entero($r['cantstock'] ?? null) ?? 0,
        ];
    }

    private function mapActividad(array $r): ?array
    {
        $id = $this->entero($r['Id'] ?? null);
        if (! $id) {
            return null;
        }

        return [
            'origen_id' => $id,
            'nombre' => $this->texto($r['actividad'] ?? null),
            'precio' => $this->decimal($r['precioactividad'] ?? null) ?? 0,
        ];
    }

    private function mapLocker(array $r): ?array
    {
        $numero = $this->texto($r['numlocker'] ?? null, 30);
        if (! $numero) {
            return null;
        }
        $libre = $r['libre'] ?? null;

        return [
            'numero' => $numero,
            'dni' => $this->texto($r['DNI'] ?? null, 20),
            'fecha_inicio' => $this->combinar($r['fechainicio'] ?? null, $r['fechainicio'] ?? null),
            'detalles' => $this->texto($r['detalles'] ?? null),
            'libre' => $libre === null ? null : $this->bool($libre),
        ];
    }

    // ---------------------------------------------------------------- helpers

    private function texto(mixed $v, int $max = 255): ?string
    {
        if ($v === null || is_array($v)) {
            return null;
        }
        $s = trim((string) $v);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    private function entero(mixed $v): ?int
    {
        return is_numeric($v) ? (int) $v : null;
    }

    private function decimal(mixed $v): ?float
    {
        return is_numeric($v) ? round((float) $v, 2) : null;
    }

    private function bool(mixed $v): bool
    {
        return $v === true || $v === 1 || $v === -1 || $v === '1' || $v === '-1' || $v === 'true';
    }

    /** 'YYYY-MM-DD ...' -> 'YYYY-MM-DD' (null si es una fecha "vacia" de Access, anio <= 1900) */
    private function fecha(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m)) {
            return null;
        }
        if ((int) $m[1] <= 1900 || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return "{$m[1]}-{$m[2]}-{$m[3]}";
    }

    /** Toma la hora de '1899-12-30 19:44:20', '19:44' o '2026-12-08 19:44:20' -> '19:44:20' */
    private function hora(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/(\d{1,2}):(\d{2})(?::(\d{2}))?\s*$/', trim($v), $m)) {
            return null;
        }
        $h = (int) $m[1];
        $i = (int) $m[2];
        $s = (int) ($m[3] ?? 0);
        if ($h > 23 || $i > 59 || $s > 59) {
            return null;
        }

        return sprintf('%02d:%02d:%02d', $h, $i, $s);
    }

    /** Fecha de un campo + hora de otro (asi guarda Gym-Manager fecha/hora por separado) */
    private function combinar(mixed $fecha, mixed $hora): ?string
    {
        $f = $this->fecha($fecha) ?? $this->fecha($hora);

        return $f ? $f.' '.($this->hora($hora) ?? '00:00:00') : null;
    }
}

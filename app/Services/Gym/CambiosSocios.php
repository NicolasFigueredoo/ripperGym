<?php

namespace App\Services\Gym;

use App\Models\Sede;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cola de cosas hechas en el panel que el agente de cada sede aplica en Gym-Manager
 * (Gym-Manager sigue manejando el molinete).
 *
 * Tipos:   socio (alta/modificar) | baja | cobro | foto | venta (productos) | anular (borra un cobro/venta) | puerta
 *          puerta con accion "pase": se abre a nombre de un socio que no trajo el llavero
 *          (el agente registra el ingreso en Gym-Manager y, si descontar=1 y es por clases, le resta 1 a xclase)
 * Estados: pendiente -> enviado (el agente lo tomo) -> aplicado | error   (cancelado: se anulo antes de que lo tome el agente)
 * El agente los procesa en orden de id: primero el socio, despues su foto y su cobro.
 */
class CambiosSocios
{
    /** Si el agente tomo un cambio y no contesto en estos minutos, se vuelve a mandar */
    private const REINTENTO_MINUTOS = 5;

    private const MAX_INTENTOS = 5;

    /** Abrir la puerta solo tiene sentido en el momento: si el agente no lo toma en 1 minuto, se descarta */
    private const PUERTA_VIGENCIA_SEGUNDOS = 60;

    // ------------------------------------------------------------------ encolar

    /**
     * Alta o modificacion del socio.
     * $d: dni, nombre, apellido, tarjeta, vence, fecha_alta, telefono, mail, actividad, abono, forzar_vence,
     *     clases_set (bool: tocar los ingresos), clases (int|null: null = libre)
     */
    public function encolarSocio(int $sedeId, array $d, ?int $userId): int
    {
        $dni = $d['dni'];
        if (! empty($d['tarjeta'])) {
            $this->verificarLlaveroLibre($sedeId, $dni, $d['tarjeta']);
        }
        $existe = DB::table('gm_socios')->where('sede_id', $sedeId)->where('dni', $dni)->exists();

        $datos = [
            'nombre' => $d['nombre'] ?? null,
            'apellido' => $d['apellido'] ?? null,
            'tarjeta' => $d['tarjeta'] ?? null,
            'vence' => $d['vence'] ?? null,
            'fecha_alta' => $d['fecha_alta'] ?? null,
            'telefono' => $d['telefono'] ?? null,
            'mail' => $d['mail'] ?? null,
            'actividad' => $d['actividad'] ?? null,
            'abono' => $d['abono'] ?? null,
            'forzar_vence' => (bool) ($d['forzar_vence'] ?? false),
            'clases_set' => (bool) ($d['clases_set'] ?? false),
            'clases' => isset($d['clases']) && $d['clases'] !== '' ? (int) $d['clases'] : null,
        ];

        // Un cambio nuevo reemplaza a los pendientes del mismo socio que el agente todavia no tomo
        DB::table('gm_cambios')
            ->where('sede_id', $sedeId)->where('tipo', 'socio')->where('dni', $dni)->where('estado', 'pendiente')
            ->delete();

        return $this->insertar($sedeId, 'socio', $dni, $existe ? 'modificar' : 'alta', $datos, $userId);
    }

    public function encolarBaja(int $sedeId, string $dni, ?int $userId): int
    {
        // Lo que estaba pendiente para ese socio ya no tiene sentido
        DB::table('gm_cambios')
            ->where('sede_id', $sedeId)->where('dni', $dni)->where('estado', 'pendiente')
            ->whereIn('tipo', ['socio', 'foto'])
            ->delete();

        return $this->insertar($sedeId, 'baja', $dni, null, [], $userId);
    }

    /** $c: apellido, nombre, actividad, actividad_id, efectivo, mp, vence, usuario */
    public function encolarCobro(int $sedeId, string $dni, array $c, ?int $userId): int
    {
        return $this->insertar($sedeId, 'cobro', $dni, null, [
            'apellido' => $c['apellido'] ?? null,
            'nombre' => $c['nombre'] ?? null,
            'actividad' => $c['actividad'] ?? null,
            'actividad_id' => $c['actividad_id'] ?? null,
            'efectivo' => round((float) ($c['efectivo'] ?? 0), 2),
            'mp' => round((float) ($c['mp'] ?? 0), 2),
            'vence' => $c['vence'] ?? null,
            'usuario' => $c['usuario'] ?? null,
        ], $userId);
    }

    public function encolarFoto(int $sedeId, string $dni, ?int $userId): int
    {
        DB::table('gm_cambios')
            ->where('sede_id', $sedeId)->where('tipo', 'foto')->where('dni', $dni)->where('estado', 'pendiente')
            ->delete();

        return $this->insertar($sedeId, 'foto', $dni, null, [], $userId);
    }

    /**
     * Venta de productos en el mostrador (socio "CAJA", como Gym-Manager).
     * $filas: una por unidad: [c => codigo, a => articulo, p => precio, mp => 0|1, st => 1 si descuenta stock]
     */
    public function encolarVenta(int $sedeId, array $filas, string $usuario, ?int $userId): int
    {
        return $this->insertar($sedeId, 'venta', null, null, ['usuario' => $usuario, 'filas' => array_values($filas)], $userId);
    }

    /**
     * Anular un cobro o una venta.
     * $ref: "cambio:<id>" (hecho en el panel) o "gm:cuotasocio:<Id>" / "gm:ventas:<Id>" (fila de Gym-Manager).
     * Devuelve un texto para mostrar.
     */
    public function anular(int $sedeId, string $ref, string $usuario, ?int $userId): string
    {
        if (preg_match('/^cambio:(\d+)$/', $ref, $m)) {
            $c = DB::table('gm_cambios')->where('sede_id', $sedeId)->where('id', (int) $m[1])->whereIn('tipo', ['cobro', 'venta'])->first();
            if (! $c) {
                throw ValidationException::withMessages(['ref' => 'Ese movimiento no existe.']);
            }
            if ($c->estado === 'pendiente') {
                // Todavia no llego a Gym-Manager: se cancela y listo
                $n = DB::table('gm_cambios')->where('id', $c->id)->where('estado', 'pendiente')
                    ->update(['estado' => 'cancelado', 'resultado' => "Anulado por {$usuario}", 'updated_at' => now()]);
                if ($n) {
                    return 'Anulado (no había llegado a Gym-Manager).';
                }
                $c = DB::table('gm_cambios')->where('id', $c->id)->first();   // justo lo tomo el agente
            }
            if (in_array($c->estado, ['error', 'cancelado'], true)) {
                return 'Ese movimiento ya no cuenta en la caja.';
            }
            $this->insertar($sedeId, 'anular', $c->dni, null, ['cambio_id' => $c->id, 'marca' => 'PANEL-'.$c->id, 'descripcion' => $c->tipo === 'cobro' ? 'Cobro del panel' : 'Venta del panel'], $userId);

            return 'Se está borrando de Gym-Manager.';
        }

        if (preg_match('/^gm:(cuotasocio|ventas):(\d+)$/', $ref, $m)) {
            $local = DB::table($m[1] === 'cuotasocio' ? 'gm_cuotas' : 'gm_ventas')->where('sede_id', $sedeId)->where('origen_id', (int) $m[2])->first();
            if (! $local) {
                throw ValidationException::withMessages(['ref' => 'Ese movimiento ya no está en Gym-Manager.']);
            }
            $esVenta = $m[1] === 'ventas';
            $this->insertar($sedeId, 'anular', $local->socio_dni ?? null, null, [
                'tabla' => $m[1],
                'gm_id' => (int) $m[2],
                'codigo' => $esVenta ? $local->codigo_articulo : null,
                // devolver el producto al stock (salvo la 2da parte de un pago mixto)
                'restaurar' => $esVenta && ! preg_match('/PANEL-\d+-\d+b/', (string) $local->detalle) ? 1 : 0,
                'descripcion' => ($local->articulo ?? '').' $'.(float) $local->precio,
            ], $userId);

            return 'Se está borrando de Gym-Manager.';
        }

        throw ValidationException::withMessages(['ref' => 'Movimiento inválido.']);
    }

    public function encolarPuerta(int $sedeId, ?int $userId): int
    {
        return $this->insertar($sedeId, 'puerta', null, null, [], $userId);
    }

    /**
     * Abrir la puerta a nombre de un socio (se olvido el llavero).
     * Un agente viejo lo toma como un "abrir puerta" comun; el nuevo ademas registra el ingreso y descuenta.
     */
    public function encolarPase(int $sedeId, object $socio, bool $descontar, string $usuario, ?int $userId): int
    {
        return $this->insertar($sedeId, 'puerta', $socio->dni, 'pase', [
            'apellido' => $socio->apellido,
            'nombre' => $socio->nombre,
            'tarjeta' => $socio->tarjeta,
            'actividad' => $socio->observacion,
            'descontar' => $descontar ? 1 : 0,
            'por_clases' => $socio->por_clases ? 1 : 0,
            'usuario' => $usuario,
        ], $userId);
    }

    /** El llavero no puede estar en otro socio de la misma sede (ni en un cambio pendiente de otro socio). */
    public function verificarLlaveroLibre(int $sedeId, string $dni, string $tarjeta): void
    {
        $otro = DB::table('gm_socios')
            ->where('sede_id', $sedeId)->where('tarjeta', $tarjeta)->where('dni', '!=', $dni)
            ->first(['dni', 'apellido', 'nombre']);

        if ($otro) {
            throw ValidationException::withMessages([
                'tarjeta' => "Ese llavero ya lo tiene {$otro->apellido} {$otro->nombre} (DNI {$otro->dni}).",
            ]);
        }

        $pend = DB::table('gm_cambios')
            ->where('sede_id', $sedeId)->where('tipo', 'socio')->where('dni', '!=', $dni)
            ->whereIn('estado', ['pendiente', 'enviado'])
            ->get(['dni', 'datos'])
            ->first(fn ($c) => (json_decode($c->datos, true)['tarjeta'] ?? null) === $tarjeta);

        if ($pend) {
            throw ValidationException::withMessages([
                'tarjeta' => "Ese llavero se está asignando ahora al DNI {$pend->dni}.",
            ]);
        }
    }

    private function insertar(int $sedeId, string $tipo, ?string $dni, ?string $accion, array $datos, ?int $userId): int
    {
        return DB::table('gm_cambios')->insertGetId([
            'sede_id' => $sedeId,
            'tipo' => $tipo,
            'dni' => $dni,
            'accion' => $accion,
            'datos' => json_encode($datos, JSON_UNESCAPED_UNICODE),
            'estado' => 'pendiente',
            'user_id' => $userId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ------------------------------------------------------------------ agente

    /** Cambios para el agente: los pendientes + los enviados que no contestaron a tiempo. Los marca como enviados. */
    public function paraAgente(Sede $sede, int $limite = 50): array
    {
        return DB::transaction(function () use ($sede, $limite) {
            DB::table('gm_cambios')
                ->where('sede_id', $sede->id)->where('estado', 'pendiente')->where('tipo', 'puerta')
                ->where('created_at', '<', now()->subSeconds(self::PUERTA_VIGENCIA_SEGUNDOS))
                ->update(['estado' => 'error', 'resultado' => 'El agente no lo tomó a tiempo (¿PC apagada o sin internet?)', 'updated_at' => now()]);

            DB::table('gm_cambios')
                ->where('sede_id', $sede->id)->where('estado', 'enviado')->where('tipo', '!=', 'puerta')
                ->where('enviado_at', '<', now()->subMinutes(self::REINTENTO_MINUTOS))
                ->update(['estado' => 'pendiente', 'updated_at' => now()]);

            DB::table('gm_cambios')
                ->where('sede_id', $sede->id)->where('estado', 'pendiente')
                ->where('intentos', '>=', self::MAX_INTENTOS)
                ->update(['estado' => 'error', 'resultado' => 'El agente no confirmó después de varios intentos', 'updated_at' => now()]);

            $filas = DB::table('gm_cambios')
                ->where('sede_id', $sede->id)->where('estado', 'pendiente')
                ->orderBy('id')->limit($limite)->lockForUpdate()->get();

            if ($filas->isNotEmpty()) {
                DB::table('gm_cambios')->whereIn('id', $filas->pluck('id'))->update([
                    'estado' => 'enviado',
                    'enviado_at' => now(),
                    'intentos' => DB::raw('intentos + 1'),
                    'updated_at' => now(),
                ]);
            }

            return $filas->map(fn ($f) => [
                'id' => $f->id, 'tipo' => $f->tipo, 'accion' => $f->accion, 'dni' => $f->dni,
            ] + json_decode($f->datos, true))->all();
        });
    }

    /**
     * Formato que lee el agente (VBScript no tiene parser de JSON):
     *   linea 1: OK
     *   despues, un cambio por linea:  clave=valor TAB clave=valor TAB ...
     * Booleanos como 1/0, fechas YYYY-MM-DD, numeros con punto. En Windows-1252 para las tildes y la ñ.
     */
    public function formatoAgente(array $cambios): string
    {
        $lineas = ['OK'];
        foreach ($cambios as $c) {
            $pares = [];
            foreach ($c as $k => $v) {
                if ($k === 'filas' && is_array($v)) {
                    // filas de una venta: n=3, f1_c=..., f1_a=..., f1_p=..., f1_mp=..., f1_st=...
                    $pares[] = 'n='.count($v);
                    foreach (array_values($v) as $i => $fila) {
                        foreach ($fila as $fk => $fv) {
                            $pares[] = 'f'.($i + 1).'_'.$fk.'='.$this->limpio($fv);
                        }
                    }

                    continue;
                }
                if (is_array($v)) {
                    continue;
                }
                if (is_bool($v)) {
                    $v = $v ? '1' : '0';
                }
                $pares[] = $k.'='.$this->limpio($v);
            }
            $lineas[] = implode("\t", $pares);
        }

        return mb_convert_encoding(implode("\n", $lineas)."\n", 'Windows-1252', 'UTF-8');
    }

    /** El agente informa como le fue con cada cambio. */
    public function registrarResultados(Sede $sede, array $resultados): int
    {
        $n = 0;
        foreach ($resultados as $r) {
            $id = (int) ($r['id'] ?? 0);
            $cambio = DB::table('gm_cambios')->where('sede_id', $sede->id)->where('id', $id)->first();
            if (! $cambio) {
                continue;
            }
            $ok = ! empty($r['ok']);
            $msg = mb_substr(trim((string) ($r['msg'] ?? '')), 0, 250) ?: null;

            DB::table('gm_cambios')->where('id', $id)->update([
                'estado' => $ok ? 'aplicado' : 'error',
                'resultado' => $msg,
                'aplicado_at' => $ok ? now() : null,
                'updated_at' => now(),
            ]);

            if ($ok && $cambio->tipo === 'socio') {
                $this->reflejarSocio($sede->id, $cambio, $r);
            }
            // Pase manual: el agente devuelve cuantos ingresos le quedaron al socio
            if ($ok && $cambio->tipo === 'puerta' && $cambio->dni && isset($r['clases']) && is_numeric($r['clases'])) {
                DB::table('gm_socios')->where('sede_id', $sede->id)->where('dni', $cambio->dni)
                    ->update(['clases' => (int) $r['clases'], 'updated_at' => now()]);
            }
            if ($ok && $cambio->tipo === 'baja') {
                DB::table('gm_socios')->where('sede_id', $sede->id)->where('dni', $cambio->dni)->delete();
            }
            if ($ok && $cambio->tipo === 'anular') {
                $d = json_decode($cambio->datos, true);
                if (! empty($d['gm_id'])) {
                    DB::table($d['tabla'] === 'cuotasocio' ? 'gm_cuotas' : 'gm_ventas')->where('sede_id', $sede->id)->where('origen_id', (int) $d['gm_id'])->delete();
                }
                if (! empty($d['marca'])) {
                    foreach (['gm_cuotas', 'gm_ventas'] as $t) {
                        DB::table($t)->where('sede_id', $sede->id)->where('detalle', 'like', '%'.$d['marca'].'-%')->delete();
                    }
                }
            }
            $n++;
        }

        return $n;
    }

    /** Actualiza gm_socios al toque (sin esperar el snapshot de 10 min del agente). */
    private function reflejarSocio(int $sedeId, object $cambio, array $r): void
    {
        $d = json_decode($cambio->datos, true);
        $f = [
            'nombre' => $d['nombre'] ?? null,
            'apellido' => $d['apellido'] ?? null,
            'tarjeta' => $d['tarjeta'] ?? null,
            'telefono' => $d['telefono'] ?? null,
            'mail' => $d['mail'] ?? null,
            'observacion' => $d['actividad'] ?? null,
            'abono' => $d['abono'] ?? null,
            'fecha_alta' => $d['fecha_alta'] ?? null,
            'updated_at' => now(),
        ];
        // El agente devuelve el vencimiento que quedo realmente en Gym-Manager
        $vence = $r['vence'] ?? $d['vence'] ?? null;
        if (is_string($vence) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $vence)) {
            $f['vence'] = $vence;
        }
        $f = array_filter($f, fn ($v) => $v !== null && $v !== '');

        $q = DB::table('gm_socios')->where('sede_id', $sedeId)->where('dni', $cambio->dni);
        if ($q->exists()) {
            $q->update($f);
        } else {
            DB::table('gm_socios')->insert($f + [
                'sede_id' => $sedeId,
                'dni' => $cambio->dni,
                'fecha_alta' => $f['fecha_alta'] ?? Carbon::today()->toDateString(),
                'created_at' => now(),
            ]);
        }
    }

    private function limpio(mixed $v): string
    {
        return trim(str_replace(["\t", "\r", "\n"], ' ', (string) ($v ?? '')));
    }
}

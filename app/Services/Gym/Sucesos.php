<?php

namespace App\Services\Gym;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Visor de sucesos: registra cada cosa que se hace en el sistema con fecha, hora, usuario e IP.
 * Nunca corta la operacion: si no se puede registrar, solo deja un log.
 */
class Sucesos
{
    public const CATEGORIAS = [
        'sesion' => 'Sesiones',
        'socio' => 'Socios',
        'cobro' => 'Cobros',
        'venta' => 'Ventas',
        'caja' => 'Anulaciones',
        'puerta' => 'Puerta',
        'precio' => 'Precios',
        'config' => 'Configuración',
    ];

    /**
     * $u: usuario que lo hizo (null = sistema / Gym-Manager).
     */
    public static function registrar(string $categoria, string $accion, string $descripcion, ?int $sedeId = null, ?string $dni = null, ?array $detalle = null, $u = null, ?string $usuarioTexto = null): void
    {
        try {
            $u ??= Auth::user();
            $req = app()->runningInConsole() ? null : request();
            DB::table('sucesos')->insert([
                'sede_id' => $sedeId,
                'user_id' => $u?->id,
                'usuario' => mb_substr($usuarioTexto ?? $u?->name ?? 'Sistema', 0, 120),
                'rol' => $u ? ($u->rol ?? 'admin') : null,
                'categoria' => $categoria,
                'accion' => mb_substr($accion, 0, 40),
                'dni' => $dni,
                'descripcion' => mb_substr($descripcion, 0, 500),
                'detalle' => $detalle ? json_encode($detalle, JSON_UNESCAPED_UNICODE) : null,
                'ip' => $req?->ip(),
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning('No se pudo registrar el suceso', ['accion' => $accion, 'error' => $e->getMessage()]);
        }
    }

    /** Diferencias entre dos arrays: ['campo' => [antes, despues]] (solo lo que cambio) */
    public static function diferencias(array $antes, array $despues): array
    {
        $norm = fn ($x) => is_numeric($x) ? (string) (float) $x : (is_bool($x) ? (string) (int) $x : mb_strtoupper(trim((string) ($x ?? ''))));
        $dif = [];
        foreach ($despues as $k => $v) {
            $a = $antes[$k] ?? null;
            if ($norm($a) !== $norm($v)) {
                $dif[$k] = [$a, $v];
            }
        }

        return $dif;
    }

    public static function pesos(float $n): string
    {
        return '$'.number_format($n, 0, ',', '.');
    }
}

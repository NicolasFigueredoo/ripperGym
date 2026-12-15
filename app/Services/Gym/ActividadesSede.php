<?php

namespace App\Services\Gym;

use Illuminate\Support\Facades\DB;

/**
 * Actividades (planes) de Gym-Manager con su precio, cuanto duran y cuantos ingresos dan.
 * - Duracion: en meses calendario (pago el 10/12 -> vence el 10/01) o en dias (pase diario).
 * - Ingresos: cantidad de entradas permitidas (3 veces por semana = 15). Null = libre.
 * El admin lo configura por actividad; si no, se deduce del nombre.
 */
class ActividadesSede
{
    public function lista(int $sedeId): array
    {
        $cfg = DB::table('gm_actividad_dias')->where('sede_id', $sedeId)->get()->keyBy('origen_id');

        return DB::table('gm_actividades')
            ->where('sede_id', $sedeId)
            ->orderBy('nombre')
            ->get(['origen_id', 'nombre', 'precio'])
            ->filter(fn ($a) => $a->nombre !== null && trim($a->nombre) !== '')
            ->map(function ($a) use ($cfg) {
                $def = self::porDefecto((string) $a->nombre);
                $c = $cfg[$a->origen_id] ?? null;
                if ($c && ($c->meses || $c->dias)) {
                    $def = ['meses' => $c->meses ? (int) $c->meses : null, 'dias' => $c->meses ? null : (int) $c->dias, 'clases' => $c->clases !== null ? (int) $c->clases : null];
                }

                return [
                    'id' => (int) $a->origen_id,
                    'nombre' => trim($a->nombre),
                    'precio' => (float) $a->precio,
                    'meses' => $def['meses'],
                    'dias' => $def['dias'],
                    'clases' => $def['clases'],
                    'configurada' => (bool) $c,
                ];
            })
            ->values()
            ->all();
    }

    public function buscar(int $sedeId, int $origenId): ?array
    {
        foreach ($this->lista($sedeId) as $a) {
            if ($a['id'] === $origenId) {
                return $a;
            }
        }

        return null;
    }

    public function guardar(int $sedeId, int $origenId, ?int $meses, ?int $dias, ?int $clases): void
    {
        DB::table('gm_actividad_dias')->updateOrInsert(
            ['sede_id' => $sedeId, 'origen_id' => $origenId],
            ['meses' => $meses ?: null, 'dias' => $meses ? null : ($dias ?: 1), 'clases' => $clases ?: null, 'updated_at' => now(), 'created_at' => now()]
        );
    }

    /** Todas son mensuales salvo los planes largos y el pase diario. "3 veces" = 15 ingresos en el mes. */
    public static function porDefecto(string $nombre): array
    {
        $n = mb_strtoupper($nombre);
        $r = fn (?int $meses, ?int $dias = null, ?int $clases = null) => ['meses' => $meses, 'dias' => $dias, 'clases' => $clases];

        return match (true) {
            str_contains($n, 'ANUAL') || str_contains($n, '12 MESES') => $r(12),
            str_contains($n, 'SEMESTRAL') || str_contains($n, '6 MESES') => $r(6),
            str_contains($n, 'TRIMESTRAL') || str_contains($n, '3 MESES') => $r(3),
            str_contains($n, 'BIMESTRAL') || str_contains($n, '2 MESES') => $r(2),
            (bool) preg_match('/\b(\d+)\s*VECES\b/u', $n, $m) => $r(1, null, (int) $m[1] * 5),
            (bool) preg_match('/\b(DIA|DIARIO)\b/u', $n) => $r(null, 1),
            default => $r(1),
        };
    }
}

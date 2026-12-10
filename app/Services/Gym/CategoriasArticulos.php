<?php

namespace App\Services\Gym;

use Illuminate\Support\Facades\DB;

/**
 * Clasifica los articulos de Gym-Manager en Productos / Suplementos / Servicios.
 * Primero mira si hay una categoria asignada a mano (tabla gm_articulo_categorias);
 * si no, adivina por palabras clave del nombre.
 */
class CategoriasArticulos
{
    public const CATEGORIAS = [
        'productos' => 'Productos',
        'suplementos' => 'Suplementos',
        'servicios' => 'Servicios',
    ];

    private const REGLAS = [
        'servicios' => '/\b(PASES?|LOCKERS?|ALQUILER|CLASES?|CUOTAS?|MATRICULA|INSCRIPCION|ABONO)\b/',
        'suplementos' => '/(PROTEIN|WHEY|CREATIN|\bCREA\b|BCAA|AMINO|\bEAAS?\b|COLAGENO|COLLAGEN|MAGNESIO|CITRACTO|CITRATO|OMEGA|PRE ?- ?ENTRENO|PRE ENTRENO|PRE ?- ?WORK|PREWORK|QUEMADOR|\bLIPO\b|CUTZ|MULTIVITAMIN|VITAMINA|GLUTAMIN|NITRO|NITRIC|CAFFEINE|CAFEINA|\bK2\b|\bNAD\b|FUEL MAX|TESTO|PUMP|GAINER|\bMASS\b|\bZMA\b|CARNITINA|VITALIZA|ASHWAGANDHA|ELECTROLITO)/',
    ];

    private ?array $manual = null;

    public function normalizar(?string $nombre): string
    {
        $s = mb_strtoupper(trim((string) $nombre), 'UTF-8');
        $s = strtr($s, ['Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U', 'Ñ' => 'N']);

        return preg_replace('/\s+/', ' ', $s);
    }

    public function adivinar(?string $nombre): string
    {
        $n = $this->normalizar($nombre);
        foreach (self::REGLAS as $cat => $regex) {
            if (preg_match($regex, $n)) {
                return $cat;
            }
        }

        return 'productos';
    }

    public function categoria(?string $nombre): string
    {
        $manual = $this->manuales()[$this->normalizar($nombre)] ?? null;

        // si quedo guardada una categoria que ya no existe (ej. ropa), se usa la automatica
        return isset(self::CATEGORIAS[$manual]) ? $manual : $this->adivinar($nombre);
    }

    public function esManual(?string $nombre): bool
    {
        return isset($this->manuales()[$this->normalizar($nombre)]);
    }

    /** $categoria = 'auto' borra la asignacion manual */
    public function asignar(string $nombre, string $categoria): void
    {
        $n = $this->normalizar($nombre);
        if ($categoria === 'auto') {
            DB::table('gm_articulo_categorias')->where('nombre', $n)->delete();
        } else {
            DB::table('gm_articulo_categorias')->updateOrInsert(
                ['nombre' => $n],
                ['categoria' => $categoria, 'updated_at' => now(), 'created_at' => now()]
            );
        }
        $this->manual = null;
    }

    private function manuales(): array
    {
        return $this->manual ??= DB::table('gm_articulo_categorias')->pluck('categoria', 'nombre')->all();
    }
}
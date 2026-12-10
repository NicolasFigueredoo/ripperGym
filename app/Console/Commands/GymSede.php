<?php

namespace App\Console\Commands;

use App\Models\Sede;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class GymSede extends Command
{
    protected $signature = 'gym:sede
        {accion : crear | token | listar}
        {valor? : nombre de la sede (crear) o codigo (token)}';

    protected $description = 'Alta de sedes y tokens para el agente de Gym-Manager';

    public function handle(): int
    {
        return match ($this->argument('accion')) {
            'crear' => $this->crear(),
            'token' => $this->rotar(),
            'listar' => $this->listar(),
            default => $this->fallar('Accion invalida. Usar: crear | token | listar'),
        };
    }

    private function crear(): int
    {
        $nombre = trim((string) $this->argument('valor'));
        if ($nombre === '') {
            return $this->fallar('Falta el nombre. Ej: php artisan gym:sede crear "Quilmes Centro"');
        }
        $codigo = Str::slug($nombre);
        if (Sede::where('codigo', $codigo)->exists()) {
            return $this->fallar("Ya existe la sede {$codigo}. Para un token nuevo: php artisan gym:sede token {$codigo}");
        }
        $sede = new Sede(['nombre' => $nombre, 'codigo' => $codigo, 'activo' => true]);
        $token = $sede->generarToken();

        return $this->mostrar($sede, $token);
    }

    private function rotar(): int
    {
        $sede = Sede::where('codigo', (string) $this->argument('valor'))->first();
        if (! $sede) {
            return $this->fallar('No existe esa sede. Ver: php artisan gym:sede listar');
        }

        return $this->mostrar($sede, $sede->generarToken());
    }

    private function listar(): int
    {
        $this->table(
            ['ID', 'Nombre', 'Codigo', 'Activo', 'Ultimo contacto', 'Version'],
            Sede::orderBy('id')->get()->map(fn (Sede $s) => [
                $s->id, $s->nombre, $s->codigo, $s->activo ? 'si' : 'no',
                $s->ultimo_contacto_at?->format('Y-m-d H:i:s') ?? '-', $s->agente_version ?? '-',
            ])->all()
        );

        return self::SUCCESS;
    }

    private function mostrar(Sede $sede, string $token): int
    {
        $this->info("Sede: {$sede->nombre} ({$sede->codigo})");
        $this->line('Token para config.ini del agente (se muestra UNA sola vez):');
        $this->newLine();
        $this->line("token={$token}");
        $this->newLine();

        return self::SUCCESS;
    }

    private function fallar(string $msg): int
    {
        $this->error($msg);

        return self::FAILURE;
    }
}

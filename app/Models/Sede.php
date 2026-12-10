<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Sede extends Model
{
    protected $table = 'sedes';

    protected $fillable = ['nombre', 'codigo', 'token_hash', 'activo', 'ultimo_contacto_at', 'agente_version', 'agente_ip'];

    protected $hidden = ['token_hash'];

    protected $casts = [
        'activo' => 'boolean',
        'ultimo_contacto_at' => 'datetime',
    ];

    public static function porToken(?string $token): ?self
    {
        if (! $token) {
            return null;
        }

        return static::where('token_hash', hash('sha256', $token))->where('activo', true)->first();
    }

    /** Genera un token nuevo, guarda solo el hash y devuelve el token en claro (se muestra una sola vez). */
    public function generarToken(): string
    {
        $token = Str::random(48);
        $this->token_hash = hash('sha256', $token);
        $this->save();

        return $token;
    }

    public function agenteOnline(): bool
    {
        return $this->ultimo_contacto_at
            && $this->ultimo_contacto_at->gt(now()->subMinutes((int) config('gym.agente_offline_minutos', 5)));
    }
}

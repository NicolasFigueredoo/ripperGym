<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class GymUsuario extends Command
{
    protected $signature = 'gym:usuario {email} {nombre?}';

    protected $description = 'Crea un usuario del panel (o le cambia la contraseña si ya existe)';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email invalido');

            return self::FAILURE;
        }

        $pass = $this->secret('Contraseña (minimo 8 caracteres)');
        if (strlen((string) $pass) < 8 || $pass !== $this->secret('Repetir contraseña')) {
            $this->error('La contraseña no coincide o es muy corta');

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $user->name = $this->argument('nombre') ?: ($user->name ?: $email);
        $user->password = Hash::make($pass);
        $existia = $user->exists;
        $user->save();

        $this->info($existia ? "Contraseña actualizada para {$email}" : "Usuario {$email} creado");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

class GymUsuario extends Command
{
    protected $signature = 'gym:usuario {email} {nombre?} {--rol= : admin o cajero}';

    protected $description = 'Crea un usuario del panel (o le cambia la contraseña/rol si ya existe). Ej: gym:usuario caja@ripper.com "Caja Quilmes" --rol=cajero';

    public function handle(): int
    {
        $email = strtolower(trim($this->argument('email')));
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('Email invalido');

            return self::FAILURE;
        }

        $rol = $this->option('rol');
        if ($rol !== null && ! in_array($rol, User::ROLES, true)) {
            $this->error('Rol invalido. Usar: '.implode(' o ', User::ROLES));

            return self::FAILURE;
        }

        $user = User::firstOrNew(['email' => $email]);
        $existia = $user->exists;

        // Si ya existe y solo se cambia el rol, no pide contraseña
        if (! $existia || $rol === null || $this->confirm('¿Cambiar también la contraseña?', false)) {
            $pass = $this->secret('Contraseña (minimo 8 caracteres)');
            if (strlen((string) $pass) < 8 || $pass !== $this->secret('Repetir contraseña')) {
                $this->error('La contraseña no coincide o es muy corta');

                return self::FAILURE;
            }
            $user->password = Hash::make($pass);
        }

        $user->name = $this->argument('nombre') ?: ($user->name ?: $email);
        if ($rol !== null) {
            $user->rol = $rol;
        } elseif (! $existia) {
            $user->rol = 'admin';
        }
        $user->save();

        $this->info(($existia ? "Usuario {$email} actualizado" : "Usuario {$email} creado")." (rol: {$user->rol})");

        return self::SUCCESS;
    }
}

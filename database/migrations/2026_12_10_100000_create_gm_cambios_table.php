<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Cola de cosas hechas en el panel que el agente de cada sede aplica en Gym-Manager
        Schema::create('gm_cambios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->string('tipo', 20);                      // socio | baja | cobro | foto | puerta
            $t->string('dni', 20)->nullable();
            $t->string('accion', 20)->nullable();        // socio: alta | modificar
            $t->json('datos');
            $t->string('estado', 20)->default('pendiente'); // pendiente | enviado | aplicado | error
            $t->unsignedInteger('intentos')->default(0);
            $t->string('resultado')->nullable();         // mensaje del agente
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('enviado_at')->nullable();
            $t->timestamp('aplicado_at')->nullable();
            $t->timestamps();
            $t->index(['sede_id', 'estado']);
            $t->index('dni');
        });

        // Dias que acredita cada actividad (los configura el admin)
        Schema::create('gm_actividad_dias', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->unsignedBigInteger('origen_id');         // Id de la actividad en Gym-Manager
            $t->unsignedSmallInteger('dias');
            $t->timestamps();
            $t->unique(['sede_id', 'origen_id']);
        });

        // Fotos de los socios sacadas desde el panel
        Schema::create('socio_fotos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->string('dni', 20);
            $t->string('path');
            $t->timestamps();
            $t->unique(['sede_id', 'dni']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('socio_fotos');
        Schema::dropIfExists('gm_actividad_dias');
        Schema::dropIfExists('gm_cambios');
    }
};

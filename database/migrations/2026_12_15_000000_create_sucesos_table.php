<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Registro de todo lo que se hace en el sistema (quien, que, cuando, desde donde)
        Schema::create('sucesos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->nullable()->constrained('sedes')->nullOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('usuario', 120)->nullable();      // nombre al momento del suceso ("Gym-Manager" si vino de la PC)
            $t->string('rol', 20)->nullable();
            $t->string('categoria', 30);                 // sesion | socio | cobro | venta | caja | puerta | precio | config
            $t->string('accion', 40);
            $t->string('dni', 20)->nullable();
            $t->string('descripcion', 500);
            $t->json('detalle')->nullable();             // antes / despues, importes, etc.
            $t->string('ip', 45)->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index('created_at');
            $t->index(['sede_id', 'created_at']);
            $t->index(['user_id', 'created_at']);
            $t->index(['categoria', 'created_at']);
            $t->index('dni');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sucesos');
    }
};

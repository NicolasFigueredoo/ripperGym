<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Codigo de barras asignado desde el panel a un articulo que en Gym-Manager no lo tiene cargado.
        // Por nombre normalizado (como las categorias): vale para todas las sedes.
        Schema::create('gm_articulo_barras', function (Blueprint $t) {
            $t->id();
            $t->string('barras', 80)->unique();
            $t->string('nombre');
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamps();
            $t->index('nombre');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gm_articulo_barras');
    }
};

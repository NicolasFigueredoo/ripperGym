<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Categoria asignada a mano a un articulo (por nombre normalizado, vale para todas las sedes).
        // Los que no estan aca se clasifican solos por palabras clave.
        Schema::create('gm_articulo_categorias', function (Blueprint $t) {
            $t->id();
            $t->string('nombre')->unique();
            $t->string('categoria', 20);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gm_articulo_categorias');
    }
};

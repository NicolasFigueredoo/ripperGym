<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Duracion por mes calendario (o por dias, para el pase diario) y cantidad de ingresos (clases)
        Schema::table('gm_actividad_dias', function (Blueprint $t) {
            $t->unsignedSmallInteger('meses')->nullable()->after('origen_id');
            $t->unsignedSmallInteger('clases')->nullable()->after('dias');   // null = libre
        });
        Schema::table('gm_actividad_dias', function (Blueprint $t) {
            $t->unsignedSmallInteger('dias')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('gm_actividad_dias', function (Blueprint $t) {
            $t->dropColumn(['meses', 'clases']);
        });
    }
};

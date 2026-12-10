<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // La categoria "suplementos" se unio a "productos"
        DB::table('gm_articulo_categorias')->where('categoria', 'suplementos')->update(['categoria' => 'productos']);
    }

    public function down(): void
    {
        // no se puede saber cuales eran suplementos
    }
};

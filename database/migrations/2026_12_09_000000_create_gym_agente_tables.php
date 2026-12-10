<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sedes', function (Blueprint $t) {
            $t->id();
            $t->string('nombre');
            $t->string('codigo', 60)->unique();
            $t->char('token_hash', 64)->unique();
            $t->boolean('activo')->default(true);
            $t->timestamp('ultimo_contacto_at')->nullable();
            $t->string('agente_version', 20)->nullable();
            $t->string('agente_ip', 45)->nullable();
            $t->timestamps();
        });

        // Pasadas por el molinete (tabla "ingresos" de Gym-Manager)
        Schema::create('gm_ingresos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->unsignedBigInteger('registronum');
            $t->dateTime('ingreso_at');
            $t->string('dni', 20)->nullable();
            $t->string('contacto')->nullable();
            $t->string('apellido')->nullable();
            $t->string('nombre')->nullable();
            $t->string('tarjeta', 60)->nullable();
            $t->boolean('denegado')->default(false);
            $t->string('motivo', 100)->nullable();
            $t->string('actividad', 120)->nullable();
            $t->string('metodo', 20)->nullable();   // Tarjeta / Dni
            $t->string('terminal', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'registronum']);
            $t->index(['sede_id', 'ingreso_at']);
            $t->index('ingreso_at');
            $t->index('dni');
        });

        // Cobro de cuotas (tabla "cuotasocio")
        Schema::create('gm_cuotas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->unsignedBigInteger('origen_id');
            $t->string('codigo_articulo', 60)->nullable();
            $t->string('articulo')->nullable();
            $t->decimal('precio', 12, 2)->default(0);      // importe final cobrado
            $t->decimal('recargos', 12, 2)->default(0);    // recargo(+)/descuento(-) informativo
            $t->date('fecha_venta')->nullable();
            $t->date('fecha_pago')->nullable();
            $t->dateTime('pagado_at')->nullable();
            $t->string('socio_dni', 20)->nullable();
            $t->string('apellido')->nullable();
            $t->string('nombre')->nullable();
            $t->boolean('cobrado')->default(true);
            $t->string('detalle')->nullable();
            $t->string('usuario_cobra')->nullable();
            $t->string('actividad', 120)->nullable();
            $t->boolean('pago_electronico')->default(false); // true = tarjeta/transferencia, false = efectivo
            $t->string('mp_payment_id', 100)->nullable();
            $t->string('mp_external_reference', 100)->nullable();
            $t->string('sync_token', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'origen_id']);
            $t->index(['sede_id', 'pagado_at']);
            $t->index(['sede_id', 'fecha_venta']);
            $t->index('socio_dni');
        });

        // Ventas de productos (tabla "ventas")
        Schema::create('gm_ventas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->unsignedBigInteger('origen_id');
            $t->string('codigo_articulo', 60)->nullable();
            $t->string('articulo')->nullable();
            $t->decimal('precio', 12, 2)->default(0);
            $t->date('fecha_venta')->nullable();
            $t->date('fecha_pago')->nullable();
            $t->dateTime('pagado_at')->nullable();
            $t->string('socio_dni', 20)->nullable();
            $t->string('apellido')->nullable();
            $t->string('nombre')->nullable();
            $t->boolean('cobrado')->default(true);
            $t->string('detalle')->nullable();
            $t->string('usuario_cobra')->nullable();
            $t->boolean('pago_electronico')->default(false);
            $t->string('sync_token', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'origen_id']);
            $t->index(['sede_id', 'pagado_at']);
            $t->index(['sede_id', 'fecha_venta']);
        });

        // Socios (tabla "personal" de Gym-Manager)
        Schema::create('gm_socios', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->string('dni', 20);
            $t->string('numero_socio', 30)->nullable();
            $t->string('nombre')->nullable();
            $t->string('apellido')->nullable();
            $t->string('tarjeta', 60)->nullable();
            $t->string('telefono', 60)->nullable();
            $t->string('mail')->nullable();
            $t->string('domicilio')->nullable();
            $t->string('observacion')->nullable();   // en la practica: plan/actividad
            $t->date('fecha_alta')->nullable();
            $t->date('vence')->nullable();
            $t->date('fecha_nacimiento')->nullable();
            $t->date('apto_medico')->nullable();
            $t->decimal('abono', 12, 2)->nullable();
            $t->integer('clases')->nullable();
            $t->boolean('por_clases')->default(false);
            $t->time('hora_desde')->nullable();
            $t->time('hora_hasta')->nullable();
            foreach (['lun', 'mar', 'mie', 'jue', 'vie', 'sab', 'dom'] as $dia) {
                $t->boolean($dia)->default(true);
            }
            $t->boolean('ingreso_por_dni')->default(false);
            $t->string('qr_smart_id', 100)->nullable();
            $t->string('sync_token', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'dni']);
            $t->index(['sede_id', 'vence']);
            $t->index('tarjeta');
        });

        Schema::create('gm_articulos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->string('codigo', 80);
            $t->string('nombre')->nullable();
            $t->decimal('precio', 12, 2)->default(0);
            $t->integer('stock')->default(0);
            $t->string('sync_token', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'codigo']);
        });

        Schema::create('gm_actividades', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->unsignedBigInteger('origen_id');
            $t->string('nombre')->nullable();
            $t->decimal('precio', 12, 2)->default(0);
            $t->string('sync_token', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'origen_id']);
        });

        Schema::create('gm_lockers', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sede_id')->constrained('sedes')->cascadeOnDelete();
            $t->string('numero', 30);
            $t->string('dni', 20)->nullable();
            $t->dateTime('fecha_inicio')->nullable();
            $t->string('detalles')->nullable();
            $t->boolean('libre')->nullable();
            $t->string('sync_token', 60)->nullable();
            $t->timestamps();
            $t->unique(['sede_id', 'numero']);
        });
    }

    public function down(): void
    {
        foreach (['gm_lockers', 'gm_actividades', 'gm_articulos', 'gm_socios', 'gm_ventas', 'gm_cuotas', 'gm_ingresos', 'sedes'] as $tabla) {
            Schema::dropIfExists($tabla);
        }
    }
};

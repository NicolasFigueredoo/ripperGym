<?php

namespace Tests\Feature;

use App\Models\Sede;
use App\Models\User;
use App\Services\Gym\CambiosSocios;
use App\Services\Gym\SyncService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class MolineteSucesosTest extends TestCase
{
    use RefreshDatabase;

    private Sede $sede;

    private User $cajero;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->sede = Sede::create(['nombre' => 'Centro', 'codigo' => 'centro', 'token_hash' => hash('sha256', 'tok'), 'activo' => true]);
        $this->cajero = User::create(['name' => 'Caja Uno', 'email' => 'c@x.com', 'password' => 'secreto123', 'rol' => 'cajero']);
        $this->admin = User::create(['name' => 'Admin', 'email' => 'a@x.com', 'password' => 'secreto123', 'rol' => 'admin']);
        DB::table('gm_socios')->insert([
            'sede_id' => $this->sede->id, 'dni' => '30111222', 'apellido' => 'PEREZ', 'nombre' => 'JUAN', 'tarjeta' => '0001234567',
            'vence' => today()->addDays(10)->toDateString(), 'clases' => 5, 'por_clases' => true, 'observacion' => 'MUSCULACION 3 VECES',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_ingresos_en_vivo(): void
    {
        $ins = fn ($n, $denegado = false) => DB::table('gm_ingresos')->insertGetId([
            'sede_id' => $this->sede->id, 'registronum' => $n, 'ingreso_at' => now()->format('Y-m-d H:i:s'), 'dni' => '30111222',
            'apellido' => 'PEREZ', 'nombre' => 'JUAN', 'denegado' => $denegado, 'motivo' => $denegado ? 'Cuota vencida' : null,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $ins(1);
        $r = $this->actingAs($this->cajero)->getJson('/panel/api/ingresos?sede='.$this->sede->id)->assertOk();
        $ultimo = $r->json('ultimo_id');
        $this->assertSame('PEREZ JUAN', $r->json('ingresos.0.nombre'));
        $this->assertSame(5, $r->json('ingresos.0.clases'));
        $this->assertSame(10, $r->json('ingresos.0.dias'));

        $ins(2, true);
        $r = $this->getJson('/panel/api/ingresos?despues='.$ultimo)->assertOk();   // todas las sedes
        $this->assertCount(1, $r->json('ingresos'));
        $this->assertTrue($r->json('ingresos.0.denegado'));
        $this->assertSame('Centro', $r->json('ingresos.0.sede'));

        $this->get('/panel/molinete')->assertOk()->assertSee('Apoyá tu llavero');
        $this->get('/panel/socios')->assertOk()->assertSee('popupIngresos');
    }

    public function test_hacer_pasar_descuenta_y_queda_en_sucesos(): void
    {
        $this->actingAs($this->cajero)->postJson('/panel/api/socios/pasar', ['sede_id' => $this->sede->id, 'dni' => '30111222', 'descontar' => true])
            ->assertOk();
        $c = DB::table('gm_cambios')->latest('id')->first();
        $this->assertSame('puerta', $c->tipo);
        $this->assertSame('pase', $c->accion);
        $this->assertSame(1, json_decode($c->datos, true)['descontar']);

        $s = DB::table('sucesos')->where('accion', 'pasar_socio')->first();
        $this->assertStringContainsString('PEREZ JUAN', $s->descripcion);
        $this->assertStringContainsString('le quedaban 5', $s->descripcion);
        $this->assertSame('Caja Uno', $s->usuario);

        // el agente lo toma y devuelve cuantos ingresos le quedan
        $svc = app(CambiosSocios::class);
        $lista = $svc->paraAgente($this->sede);
        $this->assertStringContainsString("descontar=1", $svc->formatoAgente($lista));
        $svc->registrarResultados($this->sede, [['id' => $c->id, 'ok' => true, 'clases' => 4]]);
        $this->assertSame(4, (int) DB::table('gm_socios')->where('dni', '30111222')->value('clases'));

        $this->postJson('/panel/api/socios/pasar', ['sede_id' => $this->sede->id, 'dni' => '99999999'])->assertStatus(422);
    }

    public function test_historial_de_pagos(): void
    {
        foreach ([[1, '2024-03-01 10:15:00', 15000, false], [2, '2026-12-01 18:40:00', 30000, true]] as [$id, $at, $precio, $mp]) {
            DB::table('gm_cuotas')->insert([
                'sede_id' => $this->sede->id, 'origen_id' => $id, 'articulo' => 'CUOTA', 'actividad' => 'MUSCULACION', 'precio' => $precio,
                'fecha_venta' => substr($at, 0, 10), 'fecha_pago' => substr($at, 0, 10), 'pagado_at' => $at, 'socio_dni' => '30111222',
                'cobrado' => true, 'pago_electronico' => $mp, 'usuario_cobra' => 'ADMIN', 'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $r = $this->actingAs($this->cajero)->getJson('/panel/api/socios/pagos?dni=30111222')->assertOk();
        $this->assertSame(2, $r->json('cantidad'));
        $this->assertEquals(45000, $r->json('total'));
        $this->assertSame('2026-12-01 18:40', $r->json('pagos.0.fecha'));
        $this->assertSame('mp', $r->json('pagos.0.medio'));
    }

    public function test_sucesos_registra_y_solo_admin_ve(): void
    {
        $this->actingAs($this->cajero)->postJson('/panel/api/socios', [
            'sede_id' => $this->sede->id, 'dni' => '30111222', 'apellido' => 'Perez', 'nombre' => 'Juan Carlos', 'telefono' => '1155556666',
            'fecha_alta' => today()->toDateString(), 'vence' => today()->addDays(10)->toDateString(), 'tarjeta' => '0001234567',
        ])->assertOk();
        $s = DB::table('sucesos')->where('accion', 'modificar')->first();
        $this->assertStringContainsString('nombre: JUAN → JUAN CARLOS', $s->descripcion);
        $this->assertStringContainsString('telefono', $s->descripcion);

        $this->getJson('/panel/api/sucesos')->assertStatus(403);

        // cambio de precio que viene de Gym-Manager
        $sync = app(SyncService::class);
        $sync->procesar($this->sede, ['tabla' => 'articulos', 'modo' => 'snapshot', 'sync_id' => 'a', 'final' => true,
            'filas' => [['codigobarras' => '779', 'nombrearticulo' => 'AGUA', 'precioart' => 1000, 'cantstock' => 5]]]);
        $sync->procesar($this->sede, ['tabla' => 'articulos', 'modo' => 'snapshot', 'sync_id' => 'b', 'final' => true,
            'filas' => [['codigobarras' => '779', 'nombrearticulo' => 'AGUA', 'precioart' => 1500, 'cantstock' => 5]]]);
        $this->assertSame(1, DB::table('sucesos')->where('categoria', 'precio')->count());

        $r = $this->actingAs($this->admin)->getJson('/panel/api/sucesos?categoria=precio')->assertOk();
        $this->assertStringContainsString('$1.000 → $1.500', $r->json('sucesos.0.descripcion'));
        $this->assertSame('Gym-Manager', $r->json('sucesos.0.usuario'));
        $this->get('/panel/sucesos')->assertOk();
        $this->get('/panel/api/sucesos?csv=1')->assertOk();
    }

    public function test_codigos_de_barras(): void
    {
        $art = fn ($codigo, $nombre) => DB::table('gm_articulos')->insert([
            'sede_id' => $this->sede->id, 'codigo' => $codigo, 'nombre' => $nombre, 'precio' => 2500, 'stock' => 3,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $art('7790895000997', 'Agua 500ml');
        $art('SIN-COD-abc123', 'Barrita proteica');

        $r = $this->actingAs($this->cajero)->getJson('/panel/api/articulos?sede='.$this->sede->id)->assertOk();
        $porNombre = collect($r->json('articulos'))->keyBy('nombre');
        $this->assertSame(['7790895000997'], $porNombre['Agua 500ml']['barras']);
        $this->assertSame([], $porNombre['Barrita proteica']['barras']);

        // asigna un codigo al que no tiene
        $this->postJson('/panel/api/articulos/barras', ['sede_id' => $this->sede->id, 'codigo' => 'SIN-COD-abc123', 'barras' => '7791234567890'])->assertOk();
        $r = $this->getJson('/panel/api/articulos?sede='.$this->sede->id)->assertOk();
        $this->assertSame(['7791234567890'], collect($r->json('articulos'))->keyBy('nombre')['Barrita proteica']['barras']);
        $this->assertDatabaseHas('sucesos', ['accion' => 'codigo_barras', 'usuario' => 'Caja Uno']);

        // no se puede pisar un codigo que ya es de otro producto en Gym-Manager
        $this->postJson('/panel/api/articulos/barras', ['sede_id' => $this->sede->id, 'codigo' => 'SIN-COD-abc123', 'barras' => '7790895000997'])
            ->assertStatus(422)->assertJsonValidationErrors('barras');

        $this->get('/panel/socios')->assertOk()->assertSee('teclaLector');
    }
}

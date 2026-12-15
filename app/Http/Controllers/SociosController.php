<?php

namespace App\Http\Controllers;

use App\Models\Sede;
use App\Services\Gym\ActividadesSede;
use App\Services\Gym\CambiosSocios;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Altas, cambios, bajas, fotos y cobros de socios (admin y cajero).
 * Todo se encola en gm_cambios y el agente de la sede lo aplica en Gym-Manager.
 */
class SociosController extends Controller
{
    public function index(Request $request): View
    {
        return view('panel.socios', [
            'sedes' => Sede::where('activo', true)->orderBy('nombre')->get(['id', 'nombre']),
            'esAdmin' => $request->user()->esAdmin(),
        ]);
    }

    /** GET /panel/api/socios?sede=ID&q=texto  (DNI, apellido, nombre o llavero) */
    public function buscar(Request $request): JsonResponse
    {
        $request->validate(['sede' => ['required', 'integer', 'exists:sedes,id'], 'q' => ['nullable', 'string', 'max:60']]);
        $sedeId = $request->integer('sede');
        $q = trim((string) $request->input('q', ''));

        $query = DB::table('gm_socios')->where('sede_id', $sedeId);
        if ($q !== '') {
            $query->where(function ($w) use ($q) {
                $w->where('dni', 'like', $q.'%')
                    ->orWhere('tarjeta', $q)
                    ->orWhere('apellido', 'like', '%'.$q.'%')
                    ->orWhere('nombre', 'like', '%'.$q.'%')
                    ->orWhereRaw($this->nombreCompleto().' LIKE ?', ['%'.$q.'%']);
            });
            $query->orderBy('apellido')->orderBy('nombre');
        } else {
            $query->orderByDesc('fecha_alta')->orderByDesc('id');
        }

        $socios = $query->limit(40)->get(['dni', 'nombre', 'apellido', 'tarjeta', 'vence', 'telefono', 'mail', 'observacion', 'abono', 'fecha_alta', 'clases', 'por_clases']);

        // Altas hechas en el panel que todavia no llegaron a Gym-Manager
        $pend = DB::table('gm_cambios')->where('sede_id', $sedeId)->where('tipo', 'socio')->where('accion', 'alta')
            ->whereIn('estado', ['pendiente', 'enviado'])->orderByDesc('id')->limit(20)->get(['dni', 'datos']);
        foreach ($pend as $p) {
            $x = json_decode($p->datos, true);
            $texto = mb_strtoupper($p->dni.' '.($x['apellido'] ?? '').' '.($x['nombre'] ?? '').' '.($x['tarjeta'] ?? ''));
            if ($socios->contains('dni', $p->dni) || ($q !== '' && ! str_contains($texto, mb_strtoupper($q)))) {
                continue;
            }
            $socios->prepend((object) [
                'dni' => $p->dni, 'nombre' => $x['nombre'] ?? null, 'apellido' => $x['apellido'] ?? null, 'tarjeta' => $x['tarjeta'] ?? null,
                'vence' => $x['vence'] ?? null, 'telefono' => $x['telefono'] ?? null, 'mail' => $x['mail'] ?? null,
                'observacion' => $x['actividad'] ?? null, 'abono' => $x['abono'] ?? null, 'fecha_alta' => $x['fecha_alta'] ?? null,
                'clases' => $x['clases'] ?? null, 'por_clases' => ! empty($x['clases']), 'pendiente' => true,
            ]);
        }
        $conFoto = DB::table('socio_fotos')->where('sede_id', $sedeId)->whereIn('dni', $socios->pluck('dni'))->pluck('updated_at', 'dni');
        $socios->transform(function ($s) use ($conFoto) {
            $s->foto_version = isset($conFoto[$s->dni]) ? strtotime((string) $conFoto[$s->dni]) : null;

            return $s;
        });

        return response()->json(['socios' => $socios, 'hoy' => now()->toDateString()]);
    }

    /**
     * POST /panel/api/socios
     * Alta o modificacion + (opcional) foto + (opcional) cobro, en ese orden en la cola del agente.
     */
    public function guardar(Request $request, CambiosSocios $cambios, ActividadesSede $actividades): JsonResponse
    {
        $d = $request->validate([
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'dni' => ['required', 'regex:/^[0-9]{6,10}$/'],
            'apellido' => ['required', 'string', 'max:60'],
            'nombre' => ['required', 'string', 'max:60'],
            'telefono' => ['nullable', 'string', 'max:40'],
            'mail' => ['nullable', 'email', 'max:100'],
            'actividad_id' => ['nullable', 'integer'],
            'fecha_alta' => ['required', 'date_format:Y-m-d'],
            'vence' => ['required', 'date_format:Y-m-d'],
            'clases' => ['nullable', 'integer', 'min:1', 'max:999'],
            'tarjeta' => ['nullable', 'digits:10'],
            'forzar_vence' => ['nullable', 'boolean'],
            'foto' => ['nullable', 'string', 'max:3000000'],
            'cobro' => ['nullable', 'array'],
            'cobro.registrar' => ['nullable', 'boolean'],
            'cobro.medio' => ['nullable', 'in:efectivo,mp,mixto'],
            'cobro.efectivo' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cobro.mp' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
        ], [
            'dni.regex' => 'El DNI tiene que ser solo números (6 a 10).',
            'tarjeta.digits' => 'La credencial tiene que tener 10 números (apoyá el llavero en el lector).',
        ]);

        $sedeId = (int) $d['sede_id'];
        $actividad = null;
        if (! empty($d['actividad_id'])) {
            $actividad = $actividades->buscar($sedeId, (int) $d['actividad_id']);
            if (! $actividad) {
                throw ValidationException::withMessages(['actividad_id' => 'Esa actividad no existe en esta sede.']);
            }
        }

        $cobro = $d['cobro'] ?? [];
        $registrarCobro = ! empty($cobro['registrar']);
        if ($registrarCobro) {
            $ef = (float) ($cobro['efectivo'] ?? 0);
            $mp = (float) ($cobro['mp'] ?? 0);
            if (! $actividad) {
                throw ValidationException::withMessages(['actividad_id' => 'Elegí la actividad que se cobra.']);
            }
            if ($ef + $mp <= 0) {
                throw ValidationException::withMessages(['cobro' => 'Poné el importe que se cobra.']);
            }
        }

        $foto = null;
        if (! empty($d['foto'])) {
            $foto = $this->decodificarFoto($d['foto']);
        }

        $user = $request->user();
        $dni = $d['dni'];
        // Los ingresos (clases) se tocan en el alta y al cobrar (renovacion); en una modificacion comun no
        $esAlta = ! DB::table('gm_socios')->where('sede_id', $sedeId)->where('dni', $dni)->exists();
        $clasesSet = $esAlta || $registrarCobro;
        $apellido = mb_strtoupper(trim($d['apellido']));
        $nombre = mb_strtoupper(trim($d['nombre']));

        $ids = DB::transaction(function () use ($cambios, $sedeId, $d, $dni, $apellido, $nombre, $actividad, $registrarCobro, $cobro, $foto, $user, $clasesSet) {
            $ids = [];
            $ids['socio'] = $cambios->encolarSocio($sedeId, [
                'dni' => $dni,
                'apellido' => $apellido,
                'nombre' => $nombre,
                'tarjeta' => $d['tarjeta'] ?? null,
                'vence' => $d['vence'],
                'fecha_alta' => $d['fecha_alta'],
                'telefono' => $d['telefono'] ?? null,
                'mail' => $d['mail'] ?? null,
                'actividad' => $actividad['nombre'] ?? null,
                'abono' => $actividad['precio'] ?? null,
                'forzar_vence' => $d['forzar_vence'] ?? false,
                'clases_set' => $clasesSet,
                'clases' => $d['clases'] ?? null,
            ], $user->id);

            if ($foto !== null) {
                $path = "fotos/{$sedeId}/{$dni}.jpg";
                Storage::disk('local')->put($path, $foto);
                DB::table('socio_fotos')->updateOrInsert(
                    ['sede_id' => $sedeId, 'dni' => $dni],
                    ['path' => $path, 'updated_at' => now(), 'created_at' => now()]
                );
                $ids['foto'] = $cambios->encolarFoto($sedeId, $dni, $user->id);
            }

            if ($registrarCobro) {
                $medio = $cobro['medio'] ?? 'efectivo';
                $ids['cobro'] = $cambios->encolarCobro($sedeId, $dni, [
                    'apellido' => $apellido,
                    'nombre' => $nombre,
                    'actividad' => $actividad['nombre'],
                    'actividad_id' => $actividad['id'],
                    'efectivo' => $medio === 'mp' ? 0 : (float) ($cobro['efectivo'] ?? 0),
                    'mp' => $medio === 'efectivo' ? 0 : (float) ($cobro['mp'] ?? 0),
                    'vence' => $d['vence'],
                    'usuario' => $user->name,
                ], $user->id);
            }

            return $ids;
        });

        return response()->json(['ok' => true, 'ids' => $ids]);
    }

    /** POST /panel/api/socios/baja {sede_id, dni} -> borra el socio de Gym-Manager */
    public function baja(Request $request, CambiosSocios $cambios): JsonResponse
    {
        $d = $request->validate([
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'dni' => ['required', 'regex:/^[0-9]{6,10}$/'],
        ]);
        $id = $cambios->encolarBaja((int) $d['sede_id'], $d['dni'], $request->user()->id);

        return response()->json(['ok' => true, 'id' => $id]);
    }

    /** GET /panel/api/socios/foto?sede=ID&dni=X */
    public function foto(Request $request): Response
    {
        $request->validate(['sede' => ['required', 'integer'], 'dni' => ['required', 'regex:/^[0-9]{1,20}$/']]);
        $path = DB::table('socio_fotos')->where('sede_id', $request->integer('sede'))->where('dni', $request->input('dni'))->value('path');
        if (! $path || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return response(Storage::disk('local')->get($path), 200, [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, max-age=86400',
        ]);
    }

    /** GET /panel/api/socios/cambios?sede=ID -> ultimos cambios y su estado */
    public function cambios(Request $request): JsonResponse
    {
        $request->validate(['sede' => ['required', 'integer', 'exists:sedes,id']]);

        $filas = DB::table('gm_cambios as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.sede_id', $request->integer('sede'))
            ->orderByDesc('c.id')->limit(30)
            ->get(['c.id', 'c.tipo', 'c.dni', 'c.accion', 'c.datos', 'c.estado', 'c.resultado', 'c.created_at', 'c.aplicado_at', 'u.name as usuario']);

        $filas->transform(function ($f) {
            $f->datos = json_decode($f->datos, true);

            return $f;
        });

        $sede = Sede::find($request->integer('sede'));

        return response()->json([
            'cambios' => $filas,
            'agente_online' => $sede?->agenteOnline() ?? false,
        ]);
    }

    /** GET /panel/api/actividades?sede=ID -> actividades con precio y dias */
    public function actividades(Request $request, ActividadesSede $actividades): JsonResponse
    {
        $request->validate(['sede' => ['required', 'integer', 'exists:sedes,id']]);

        return response()->json(['actividades' => $actividades->lista($request->integer('sede'))]);
    }

    /** POST /panel/api/actividades/config {sede_id, actividad_id, meses|dias, clases} (solo admin) */
    public function guardarActividad(Request $request, ActividadesSede $actividades): JsonResponse
    {
        $d = $request->validate([
            'sede_id' => ['required', 'integer', 'exists:sedes,id'],
            'actividad_id' => ['required', 'integer'],
            'meses' => ['nullable', 'integer', 'min:1', 'max:120'],
            'dias' => ['nullable', 'integer', 'min:1', 'max:3660'],
            'clases' => ['nullable', 'integer', 'min:1', 'max:999'],
        ]);
        if (empty($d['meses']) && empty($d['dias'])) {
            throw ValidationException::withMessages(['meses' => 'Poné la duración en meses o en días.']);
        }
        $actividades->guardar((int) $d['sede_id'], (int) $d['actividad_id'], $d['meses'] ?? null, $d['dias'] ?? null, $d['clases'] ?? null);

        return response()->json(['ok' => true, 'actividades' => $actividades->lista((int) $d['sede_id'])]);
    }

    /** POST /panel/api/puerta {sede_id} -> el agente abre el molinete */
    public function abrirPuerta(Request $request, CambiosSocios $cambios): JsonResponse
    {
        $d = $request->validate(['sede_id' => ['required', 'integer', 'exists:sedes,id']]);
        $id = $cambios->encolarPuerta((int) $d['sede_id'], $request->user()->id);

        return response()->json(['ok' => true, 'id' => $id]);
    }

    private function nombreCompleto(): string
    {
        return DB::getDriverName() === 'sqlite'
            ? "(COALESCE(apellido,'') || ' ' || COALESCE(nombre,''))"
            : "CONCAT(COALESCE(apellido,''),' ',COALESCE(nombre,''))";
    }

    /** data:image/jpeg;base64,... -> bytes JPEG (valida que sea una imagen de verdad) */
    private function decodificarFoto(string $dataUrl): string
    {
        if (! preg_match('#^data:image/jpe?g;base64,([A-Za-z0-9+/=]+)$#', $dataUrl, $m)) {
            throw ValidationException::withMessages(['foto' => 'La foto no es válida.']);
        }
        $bin = base64_decode($m[1], true);
        $info = $bin ? @getimagesizefromstring($bin) : false;
        if (! $info || $info[2] !== IMAGETYPE_JPEG || strlen($bin) > 2_000_000) {
            throw ValidationException::withMessages(['foto' => 'La foto no es válida.']);
        }

        return $bin;
    }
}

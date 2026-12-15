<?php

namespace App\Http\Controllers\Agente;

use App\Http\Controllers\Controller;
use App\Models\Sede;
use App\Services\Gym\CambiosSocios;
use App\Services\Gym\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Throwable;

class SyncController extends Controller
{
    public function ping(Request $request): JsonResponse
    {
        $sede = $this->sede($request);
        if (! $sede) {
            return response()->json(['ok' => false, 'error' => 'Token invalido'], 401);
        }

        return response()->json(['ok' => true, 'sede' => $sede->nombre, 'hora_servidor' => now()->format('Y-m-d H:i:s')]);
    }

    public function sync(Request $request, SyncService $service): JsonResponse
    {
        $sede = $this->sede($request);
        if (! $sede) {
            return response()->json(['ok' => false, 'error' => 'Token invalido'], 401);
        }

        $payload = $request->json()->all();

        try {
            $res = $service->procesar($sede, $payload);
        } catch (InvalidArgumentException $e) {
            return response()->json(['ok' => false, 'error' => $e->getMessage()], 422);
        } catch (Throwable $e) {
            Log::error('Agente gym: error procesando lote', [
                'sede' => $sede->codigo,
                'tabla' => $payload['tabla'] ?? null,
                'modo' => $payload['modo'] ?? null,
                'error' => $e->getMessage(),
            ]);

            return response()->json(['ok' => false, 'error' => 'Error interno'], 500);
        }

        return response()->json(['ok' => true] + $res);
    }

    /** POST /api/agente/cambios -> altas/cambios de socios para escribir en Gym-Manager (texto plano, ver CambiosSocios::formatoAgente) */
    public function cambios(Request $request, CambiosSocios $cambios): Response|JsonResponse
    {
        $sede = $this->sede($request);
        if (! $sede) {
            return response()->json(['ok' => false, 'error' => 'Token invalido'], 401);
        }

        try {
            $lista = $cambios->paraAgente($sede);
        } catch (Throwable $e) {
            Log::error('Agente gym: error armando cambios', ['sede' => $sede->codigo, 'error' => $e->getMessage()]);

            return response()->json(['ok' => false, 'error' => 'Error interno'], 500);
        }

        return response($cambios->formatoAgente($lista), 200)
            ->header('Content-Type', 'text/plain; charset=windows-1252');
    }

    /** POST /api/agente/cambios/resultado {"resultados":[{"id":1,"ok":true,"msg":"","vence":"2026-12-31"}]} */
    public function resultadoCambios(Request $request, CambiosSocios $cambios): JsonResponse
    {
        $sede = $this->sede($request);
        if (! $sede) {
            return response()->json(['ok' => false, 'error' => 'Token invalido'], 401);
        }

        $n = $cambios->registrarResultados($sede, (array) $request->json('resultados', []));

        return response()->json(['ok' => true, 'registrados' => $n]);
    }

    /** POST /api/agente/foto {"id": cambio} -> JPEG de la foto del socio (el agente la guarda en images\\DNI.jpg) */
    public function foto(Request $request): Response|JsonResponse
    {
        $sede = $this->sede($request);
        if (! $sede) {
            return response()->json(['ok' => false, 'error' => 'Token invalido'], 401);
        }
        $cambio = DB::table('gm_cambios')->where('sede_id', $sede->id)->where('tipo', 'foto')
            ->where('id', (int) $request->input('id'))->first();
        $path = $cambio ? DB::table('socio_fotos')->where('sede_id', $sede->id)->where('dni', $cambio->dni)->value('path') : null;
        if (! $path || ! Storage::disk('local')->exists($path)) {
            return response()->json(['ok' => false, 'error' => 'Foto no encontrada'], 404);
        }

        return response(Storage::disk('local')->get($path), 200, ['Content-Type' => 'image/jpeg']);
    }

    private function sede(Request $request): ?Sede
    {
        $sede = Sede::porToken($request->bearerToken());
        if ($sede) {
            $sede->forceFill([
                'ultimo_contacto_at' => now(),
                'agente_version' => mb_substr((string) $request->input('agente_version', ''), 0, 20) ?: $sede->agente_version,
                'agente_ip' => $request->ip(),
            ])->save();
        }

        return $sede;
    }
}

<?php

namespace App\Http\Controllers\Agente;

use App\Http\Controllers\Controller;
use App\Models\Sede;
use App\Services\Gym\SyncService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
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

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Uso en rutas: ->middleware('rol:admin') o 'rol:admin,cajero' */
class Rol
{
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        if ($user && in_array($user->rol ?? 'admin', $roles, true)) {
            return $next($request);
        }

        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => 'No tenés permiso para esto'], 403);
        }

        return redirect()->route('panel.socios');
    }
}

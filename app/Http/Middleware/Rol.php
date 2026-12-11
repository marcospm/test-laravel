<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Acceso por rol. Uso en rutas: ->middleware('rol:admin') o 'rol:mando' (admin o supervisor).
 * Sin permiso se vuelve al inicio con un aviso, como hacía el router de la app original.
 */
class Rol
{
    public function handle(Request $request, Closure $next, string $rol): Response
    {
        $user = $request->user();
        $ok = match ($rol) {
            'admin' => (bool) $user?->isAdmin(),
            'mando' => (bool) ($user?->isAdmin() || $user?->isSupervisor()),
            default => false,
        };

        if (! $ok) {
            if ($request->expectsJson()) {
                abort(403, 'No tienes permiso para esta acción.');
            }

            return redirect()->route('dashboard')->withErrors(['permiso' => 'No tienes permiso para entrar en ese apartado.']);
        }

        return $next($request);
    }
}

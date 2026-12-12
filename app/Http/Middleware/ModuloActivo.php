<?php

namespace App\Http\Middleware;

use App\Support\AppState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Un módulo desmarcado en Configuraciones → «Menú del inicio» queda desactivado: no sale en el
 * inicio y tampoco se puede abrir escribiendo su dirección. El administrador sí entra, para poder
 * revisar o resolver lo que hubiera pendiente. Uso: ->middleware('modulo:vacaciones').
 */
class ModuloActivo
{
    public const MENSAJE = 'Ese apartado está desactivado.';

    public function __construct(private AppState $state) {}

    public function handle(Request $request, Closure $next, string $modulo): Response
    {
        // 'modulo:@tipo' → el módulo es el parámetro {tipo} de la ruta (vestuario | armamento).
        if (str_starts_with($modulo, '@')) {
            $modulo = (string) $request->route(substr($modulo, 1));
        }
        $user = $request->user();
        if (! $user || $user->isAdmin() || $this->state->moduloVisible($modulo)) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            abort(403, self::MENSAJE);
        }

        return redirect()->route('dashboard')->withErrors(['modulo' => self::MENSAJE]);
    }
}

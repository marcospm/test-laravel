<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Cierra la sesión si pasan más de 5 minutos sin una petición, como en la app original. */
class Inactividad
{
    public const MINUTOS = 5;

    public const CLAVE = 'ultimo_uso';

    public const MENSAJE = 'La sesión ha expirado por inactividad (más de 5 minutos sin uso).';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if (! $user) {
            return $next($request);
        }

        $ultimo = (int) $request->session()->get(self::CLAVE, 0);
        if ($ultimo > 0 && (time() - $ultimo) > self::MINUTOS * 60) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => self::MENSAJE], 401);
            }

            return redirect()->route('login')->withErrors(['username' => self::MENSAJE]);
        }

        $request->session()->put(self::CLAVE, time());

        return $next($request);
    }
}

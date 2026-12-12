<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;

/**
 * PIN de Configuraciones (configPin.js): aunque seas administrador, hace falta el PIN para entrar.
 * Se activa poniendo CONFIGURACIONES_PIN en el entorno. Desbloquea 15 minutos.
 */
class PinConfiguracion
{
    public const MINUTOS = 15;

    public function handle(Request $request, Closure $next): Response
    {
        $pin = (string) config('services.configuraciones_pin');
        if ($pin === '') {
            return $next($request);
        }
        if ((int) $request->session()->get('config_pin_hasta', 0) > time()) {
            return $next($request);
        }
        if ($request->isMethod('post') && $request->has('config_pin')) {
            // Pocos intentos por minuto, venga el PIN por la ruta que venga.
            $clave = 'config-pin:'.($request->user()?->id ?? $request->ip());
            if (RateLimiter::tooManyAttempts($clave, 5)) {
                return back()->withErrors(['pin' => 'Demasiados intentos. Espera '.RateLimiter::availableIn($clave).' segundos.']);
            }
            RateLimiter::hit($clave, 60);
            if (hash_equals($pin, trim((string) $request->input('config_pin')))) {
                RateLimiter::clear($clave);
                $request->session()->put('config_pin_hasta', time() + self::MINUTOS * 60);

                $volver = (string) $request->input('volver');

                return redirect(str_starts_with($volver, url('/').'/') ? $volver : route('configuraciones'));
            }
            Log::warning('PIN de configuraciones incorrecto', ['usuario' => $request->user()?->id]);

            return back()->withErrors(['pin' => 'PIN incorrecto.']);
        }
        if ($request->isMethod('post')) {
            return redirect($request->url())->withErrors(['pin' => 'Han pasado más de '.self::MINUTOS.' minutos: vuelve a escribir el PIN. Los cambios no se han guardado.']);
        }

        return response()->view('configuraciones.pin', ['volver' => $request->fullUrl()]);
    }
}

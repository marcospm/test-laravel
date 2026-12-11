<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Si el agente se ha desactivado o eliminado, su sesión se cierra en la siguiente petición. */
class AgenteActivo
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user && ($user->eliminado || $user->activo === false)) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors(['username' => 'Tu usuario está desactivado. Habla con un administrador.']);
        }

        return $next($request);
    }
}

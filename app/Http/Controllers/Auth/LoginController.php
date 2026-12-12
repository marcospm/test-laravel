<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Policia;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Login con las mismas credenciales que la app original:
 * nº de usuario + contraseña de Supabase Auth (auth.users, enlazado por policias.auth_user_id).
 */
class LoginController extends Controller
{
    public function show()
    {
        return view('auth.login', ['dominio' => config('cuadrante.auth_email_domain')]);
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'username' => ['required', 'string', 'max:100'],
            'password' => ['required', 'string', 'max:200'],
        ]);

        // Acepta "82" o "82@plsapobla.local".
        $usuario = trim(explode('@', $data['username'])[0]);

        // Como policiaByUsername() de la app original: sin distinguir mayúsculas.
        $policia = Policia::query()->whereRaw('lower(username) = ?', [mb_strtolower($usuario)])->orderBy('id')->first();

        if (! $policia || $policia->eliminado || $policia->activo === false || ! $policia->auth_user_id) {
            throw $this->credencialesIncorrectas();
        }

        $hash = DB::table('auth.users')
            ->where('id', $policia->auth_user_id)
            ->whereNull('deleted_at')
            ->value('encrypted_password');

        // Supabase Auth guarda bcrypt ($2a$…), que password_verify entiende.
        if (! $hash || ! password_verify($data['password'], $hash)) {
            throw $this->credencialesIncorrectas();
        }

        Auth::login($policia);
        $request->session()->regenerate();

        try {
            \App\Support\ComoUsuario::run($policia, fn () => DB::table('policias')->where('id', $policia->id)->update(['ultimo_login' => now()]));
        } catch (\Throwable $e) {
            report($e);
        }

        // Al entrar se ve el cuadrante propio; si venía de un enlace concreto, vuelve a él.
        return redirect()->intended(route('cuadrante', ['mine' => 1]));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $mensaje = match ((string) $request->input('motivo')) {
            'inactividad' => \App\Http\Middleware\Inactividad::MENSAJE,
            'otra' => 'La sesión se ha cerrado en otra pestaña.',
            default => null,
        };

        return $mensaje
            ? redirect()->route('login')->withErrors(['username' => $mensaje])
            : redirect()->route('login');
    }

    private function credencialesIncorrectas(): ValidationException
    {
        return ValidationException::withMessages([
            'username' => 'Usuario o contraseña incorrectos.',
        ]);
    }
}

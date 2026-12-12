<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Throwable;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();
        $ocultos = ['ROLE_RESPONSABLE_VESTUARIO', 'ROLE_RESPONSABLE_ARMAMENTO'];
        $etiquetas = [
            'ROLE_POLICIA' => 'Usuario',
            'ROLE_SUPERVISOR' => 'Supervisor',
            'ROLE_ADMIN' => 'Administrador',
            'ROLE_POLICIA_TUTOR' => 'Policía tutor',
        ];
        $roles = array_map(fn ($r) => $etiquetas[$r] ?? $r, array_diff($user->roles(), $ocultos));

        return view('perfil', [
            'user' => $user,
            'roles' => $roles ? implode(' · ', $roles) : 'Usuario',
            'botTelegram' => config('services.telegram.bot_username'),
        ]);
    }

    public function telegram(Request $request)
    {
        $data = $request->validate(['telegram_chat_id' => ['nullable', 'string', 'max:64', 'regex:/^(-?\d+|@[A-Za-z0-9_]{4,})$/']], [
            'telegram_chat_id.regex' => 'El chat ID debe ser un número (p. ej. 401628454) o el @ de un canal.',
        ]);
        $chat = trim((string) ($data['telegram_chat_id'] ?? '')) ?: null;

        $this->actualizarPolicia($request, ['telegram_chat_id' => $chat]);

        return back()->with('status', $chat ? 'Chat ID de Telegram guardado.' : 'Chat ID de Telegram borrado.');
    }

    public function probarTelegram(Request $request)
    {
        $user = $request->user();
        $token = config('services.telegram.bot_token');
        if (! $token) {
            return back()->withErrors(['telegram' => 'El bot de Telegram no está configurado en esta versión (falta TELEGRAM_BOT_TOKEN).']);
        }
        if (! $user->telegram_chat_id) {
            return back()->withErrors(['telegram' => 'Guarda primero tu chat ID.']);
        }
        $tg = app(\App\Support\Reglas::class)->telegram();
        if (! $tg['enabled']) {
            return back()->withErrors(['telegram' => 'Los avisos de Telegram están desactivados en Configuraciones: no se envía nada.']);
        }
        if ($tg['redirectAll']) {
            return back()->withErrors(['telegram' => 'Telegram está en modo prueba (todo se redirige a un chat): no se envía a tu chat.']);
        }

        try {
            $res = Http::timeout(10)->post("https://api.telegram.org/bot{$token}/sendMessage", [
                'chat_id' => $user->telegram_chat_id,
                'text' => "✅ Prueba de avisos del Cuadrante · Policía Local de Sa Pobla.\nSi lees esto, tu chat ID es correcto.",
            ]);
        } catch (Throwable $e) {
            report($e);

            return back()->withErrors(['telegram' => 'No se pudo contactar con Telegram.']);
        }

        if (! $res->successful()) {
            return back()->withErrors(['telegram' => 'Telegram rechazó el envío: '.($res->json('description') ?: 'error desconocido').'. ¿Le has escrito antes al bot?']);
        }

        return back()->with('status', 'Mensaje de prueba enviado a tu Telegram.');
    }

    public function antiguedad(Request $request)
    {
        $data = $request->validate(['fecha_antiguedad' => ['nullable', 'date_format:Y-m-d']], [
            'fecha_antiguedad.date_format' => 'Fecha de antigüedad no válida.',
        ]);
        $fecha = $data['fecha_antiguedad'] ?? null;

        $this->actualizarPolicia($request, ['fecha_antiguedad' => $fecha]);

        return back()->with('status', $fecha
            ? 'Antigüedad actualizada ('.date('d/m/Y', strtotime($fecha)).').'
            : 'Antigüedad borrada.');
    }

    /** Cambia la contraseña de Supabase Auth (la misma con la que se entra en la app original). */
    public function password(Request $request)
    {
        if ($request->session()->has('impersonador_id')) {
            return back()->withErrors(['actual' => 'Sal de la impersonación antes de cambiar la contraseña.']);
        }
        $data = $request->validate([
            'actual' => ['required', 'string'],
            'nueva' => ['required', 'string', 'min:8', 'max:72', 'same:nueva2', 'different:actual'],
            'nueva2' => ['required', 'string'],
        ], [
            'nueva.min' => 'La nueva contraseña debe tener al menos 8 caracteres.',
            'nueva.same' => 'Las contraseñas nuevas no coinciden.',
            'nueva.different' => 'La nueva contraseña debe ser distinta de la actual.',
        ]);

        $user = $request->user();
        $hash = DB::table('auth.users')->where('id', $user->auth_user_id)->value('encrypted_password');
        if (! $hash || ! password_verify($data['actual'], $hash)) {
            return back()->withErrors(['actual' => 'La contraseña actual no es correcta.']);
        }

        // Mismo formato bcrypt que Supabase Auth ($2a$).
        $nuevo = '$2a$'.substr(password_hash($data['nueva'], PASSWORD_BCRYPT, ['cost' => 10]), 4);
        DB::table('auth.users')->where('id', $user->auth_user_id)->update([
            'encrypted_password' => $nuevo,
            'updated_at' => now(),
        ]);

        return back()->with('status', 'Contraseña actualizada.');
    }

    private function actualizarPolicia(Request $request, array $cambios): void
    {
        $user = $request->user();
        // Como el propio agente (RLS: puede guardar su ficha si no cambia roles).
        // rev y actualizado_en los pone el trigger app_bump_rev de la base.
        \App\Support\ComoUsuario::run($user, fn () => DB::table('policias')->where('id', $user->id)->update($cambios));
        foreach ($cambios as $k => $v) {
            $user->setAttribute($k, $v);
        }
    }
}

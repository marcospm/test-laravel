<?php

namespace App\Http\Controllers;

use App\Support\AppState;
use App\Support\ComoUsuario;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Mis notificaciones (campana) y preferencias de avisos por tipo (app y Telegram). */
class NotificacionController extends Controller
{
    public const CLAVES = [
        'cuadrante' => 'Cuadrante', 'cambios' => 'Cambios de turno', 'ap' => 'AP', 'bajas' => 'Bajas', 'vacaciones' => 'Vacaciones',
        'prolongacion' => 'Prolongación', 'turnos-especificos' => 'Turnos/horas especiales', 'turnos-extra' => 'Turnos extra',
        'hojas-servicio' => 'Hojas de servicio', 'ordenes-servicio' => 'Órdenes de servicio', 'vestuario' => 'Vestuario',
        'armamento' => 'Armamento', 'sugerencias' => 'Buzón de sugerencias', 'configuraciones' => 'Configuraciones', 'policias' => 'Policías',
    ];

    public function index(Request $request, Reglas $reglas)
    {
        $u = $request->user();
        $lista = DB::table('app_notificaciones')->where('user_id', $u->id)->orderBy('read')->orderByDesc('created_at')->paginate(25);

        return view('notificaciones.index', ['lista' => $lista, 'prefs' => $reglas->prefsAvisos((int) $u->id)]);
    }

    /** Traduce el «hash» guardado (rutas de la app anterior o de esta) a una URL de esta aplicación. */
    public static function url(?string $hash): string
    {
        $h = '/'.ltrim(preg_replace('/^#/', '', (string) $hash), '/');
        $h = preg_replace('#^/solicitudes/#', '/', $h);
        $h = preg_replace('#^/especificos#', '/turnos-especificos', $h);
        if (preg_match('#^/turnos-extra/(\d+)$#', $h, $m)) {
            $h = "/turnos-extra/local-{$m[1]}";
        }
        $validas = '#^/(ap|bajas|compensacion|vacaciones|cambios|prolongacion|turnos-especificos|turnos-extra|hojas-horas-extra|cuadrante|perfil|prioridad|notificaciones|sugerencias|ordenes-servicio|vestuario|armamento|policias|configuraciones|inicio)(/[\w-]+)*$#';

        return preg_match($validas, $h) ? url($h) : route('dashboard');
    }

    public function abrir(Request $request, string $id)
    {
        $n = DB::table('app_notificaciones')->where('id', $id)->where('user_id', $request->user()->id)->first() ?? abort(404);
        if (! $n->read) {
            ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('id', $id)->update(['read' => true, 'read_at' => now()]));
        }

        return redirect(self::url($n->hash));
    }

    public function leerTodas(Request $request)
    {
        ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('user_id', $request->user()->id)->where('read', false)->update(['read' => true, 'read_at' => now()]));

        return redirect()->route('notificaciones')->with('status', 'Todas marcadas como leídas.');
    }

    public function borrarLeidas(Request $request)
    {
        ComoUsuario::run($request->user(), fn () => DB::table('app_notificaciones')->where('user_id', $request->user()->id)->where('read', true)->delete());

        return redirect()->route('notificaciones')->with('status', 'Notificaciones leídas borradas.');
    }

    public function preferencias(Request $request, AppState $state)
    {
        $u = $request->user();
        $app = [];
        $tg = [];
        foreach (array_keys(self::CLAVES) as $k) {
            $app[$k] = ! empty($request->input("app.{$k}"));
            $tg[$k] = ! empty($request->input("tg.{$k}"));
        }
        $state->actualizar($u, function (array &$pl) use ($u, $app, $tg, $request) {
            $pl['meta']['notifPrefsByUser'][(string) $u->id] = ['appEnabled' => $request->boolean('app_enabled'), 'appByKey' => $app, 'telegramByKey' => $tg];
        });

        return redirect()->route('notificaciones')->with('status', 'Preferencias guardadas.');
    }

    /** Número de avisos sin leer (para la campana de la barra). */
    public static function sinLeer(int $uid): int
    {
        try {
            return DB::table('app_notificaciones')->where('user_id', $uid)->where('read', false)->count();
        } catch (\Throwable) {
            return 0;
        }
    }
}

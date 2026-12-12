<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\PoliciaAdminService;
use App\Support\ErrorNegocio;
use App\Support\Reglas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Policías (solo admin; rutas con middleware rol:admin) e impersonación. */
class PoliciaAdminController extends Controller
{
    public function __construct(private PoliciaAdminService $svc) {}

    /** Lista como policia.js: todos los no eliminados; los filtros se aplican al momento en el navegador. */
    public function index()
    {
        $lista = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
        $reglas = app(Reglas::class);
        $rules = app(\App\Support\AppState::class)->rules();
        $resp = [];
        foreach (['vestuario' => 'ROLE_RESPONSABLE_VESTUARIO', 'armamento' => 'ROLE_RESPONSABLE_ARMAMENTO'] as $t => $rol) {
            $ids = array_map('intval', (array) ($rules[$t]['destinatariosIds'] ?? []));
            $resp[$t] = $ids ?: $lista->filter(fn ($p) => in_array($rol, $p->roles(), true))->pluck('id')->map(fn ($i) => (int) $i)->all();
        }
        // Años con cupo: los del cuadrante de cada agente (máx. 5) y los que tienen AP, vacaciones o compensación.
        $anios = [];
        foreach (DB::table('app_cuadrantes')->get(['policia_id', 'fecha_inicio', 'fecha_fin']) as $c) {
            $a = (int) substr($c->fecha_inicio, 0, 4);
            $f = min((int) substr($c->fecha_fin, 0, 4), $a + 5);
            for ($y = $a; $y <= max($a, $f); $y++) {
                $anios[(int) $c->policia_id][$y] = true;
            }
        }
        foreach (DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->whereIn('d.tipo', ['ap', 'vacaciones', 'compensacion'])
            ->selectRaw('c.policia_id, extract(year from d.fecha)::int as y')->distinct()->get() as $r) {
            $anios[(int) $r->policia_id][(int) $r->y] = true;
        }
        $ap = app(\App\Services\ApService::class);
        $vac = app(\App\Services\VacacionesService::class);
        $comp = app(\App\Services\CompensacionService::class);
        $cupos = [];
        foreach ($lista as $p) {
            $ys = array_keys($anios[(int) $p->id] ?? [(int) date('Y') => true]);
            sort($ys);
            foreach ($ys as $y) {
                $apT = $ap->totalDias($p, $y);
                $apR = $ap->diasRestantes($p, $y);
                $vT = $vac->maxDiasAnuales($p, $y);
                $cS = $comp->saldo($p, $y);
                $cupos[$p->id][] = ['anio' => $y, 'ap' => ['total' => $apT, 'usados' => $apT - $apR, 'restantes' => $apR],
                    'compensacion' => $cS, 'vacaciones' => ['total' => $vT, 'usados' => $vac->diasUsados((int) $p->id, $y), 'restantes' => max(0, $vT - $vac->diasUsados((int) $p->id, $y))]];
            }
        }

        return view('policias.index', ['lista' => $lista, 'grupos' => $lista->pluck('grupo')->filter(fn ($g) => $g !== null && $g !== '')->unique()->sort()->values(),
            'nums' => $lista->pluck('numero_interno', 'id'), 'resp' => $resp, 'cupos' => $cupos, 'yo' => (int) auth()->id(),
            'cuotaPropia' => fn ($p) => $p->dias_ap_defecto !== null || $p->dias_por_bloque !== null || $p->bloques_anuales_defecto !== null]);
    }

    /** Imprimir / PDF con la distribución de grupos (activos salvo la cuenta admin). */
    public function grupos()
    {
        $pl = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT));

        return view('policias.grupos', ['porGrupo' => $pl->filter(fn ($p) => $p->grupo !== null)->groupBy('grupo')->sortKeys(), 'sinGrupo' => $pl->filter(fn ($p) => $p->grupo === null), 'total' => $pl->count()]);
    }

    private function formulario(?Policia $p)
    {
        $anio = (int) date('Y');
        $reglas = app(Reglas::class);

        return view('policias.form', [
            'p' => $p, 'anio' => $anio, 'cuota' => $p ? DB::table('app_cuotas')->where('policia_id', $p->id)->where('anio', $anio)->first() : null,
            'responsables' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")
                ->when($p, fn ($q) => $q->where('id', '!=', $p->id))->get()->sortBy(fn ($x) => str_pad((string) $x->numero_interno, 10, '0', STR_PAD_LEFT)),
            'general' => ['ap' => $reglas->ap()['diasApDefecto'], 'bloques' => $reglas->vacaciones()['maxBloquesAnualesDefecto'] ?? null, 'diasBloque' => $reglas->vacaciones()['diasPorBloque'] ?? null],
            'tutor' => $p ? DB::table('app_policia_tutor')->where('policia_id', $p->id)->orderBy('fecha_inicio')->get() : collect(),
            'tieneAcceso' => $p && $p->auth_user_id,
        ]);
    }

    /** Mensaje de prueba al chat de un agente (respeta el interruptor y el modo prueba de Telegram). */
    public function probarTelegram(Request $request, int $id, \App\Support\Avisos $avisos)
    {
        $p = Policia::find($id) ?? abort(404);
        $tg = app(Reglas::class)->telegram();
        if (! $tg['enabled']) {
            throw new ErrorNegocio('Telegram está desactivado en Configuraciones: no se ha enviado nada.');
        }
        if (! Reglas::chatId($p->telegram_chat_id)) {
            throw new ErrorNegocio('Este policía no tiene un chat de Telegram válido guardado. Escríbelo y guarda la ficha antes de probar.');
        }
        $ok = $avisos->telegram($p, '🧪 Prueba de avisos de la app del cuadrante. Si lo ves, tu Telegram está bien vinculado.', 'prueba', null, true);

        if (! $ok) {
            throw new ErrorNegocio('Telegram no aceptó el mensaje. Comprueba que el agente ha escrito antes al bot y que el chat ID es correcto.');
        }

        return back()->with('status', 'Mensaje de prueba enviado'.($tg['redirectAll'] ? ' (modo prueba: al chat de pruebas).' : '.'));
    }

    public function create()
    {
        return $this->formulario(null);
    }

    public function edit(int $id)
    {
        $p = Policia::find($id);
        if (! $p || $p->eliminado) {
            abort(404);
        }

        return $this->formulario($p);
    }

    public function store(Request $request)
    {
        $id = $this->svc->guardar($request->user(), null, $request->all());

        return redirect()->route('policias.edit', $id)->with('status', 'Policía creado. Si no tiene acceso todavía, ponle una contraseña inicial abajo.');
    }

    public function update(Request $request, int $id)
    {
        $this->svc->guardar($request->user(), $id, $request->all());

        return redirect()->route('policias.index')->with('status', 'Policía actualizado.');
    }

    public function destroy(Request $request, int $id)
    {
        $this->svc->eliminar($request->user(), $id);

        return redirect()->route('policias.index')->with('status', 'Policía marcado como eliminado. Su historial se conserva.');
    }

    public function acceso(Request $request, int $id)
    {
        $request->validate(['password' => ['required', 'string', 'min:8', 'max:72', 'confirmed']], [
            'password.min' => 'La contraseña debe tener al menos 8 caracteres.', 'password.confirmed' => 'Las dos contraseñas no coinciden.',
        ]);
        $this->svc->establecerAcceso($request->user(), $id, (string) $request->input('password'));

        return redirect()->route('policias.edit', $id)->with('status', 'Acceso guardado. Comunica la contraseña al agente por un canal seguro y pídele que la cambie en su perfil.');
    }

    /** Entrar como otro usuario (queda en auditoría). */
    public function impersonar(Request $request, int $id)
    {
        $admin = $request->user();
        $obj = Policia::find($id);
        if (! $obj || $obj->eliminado || $obj->activo === false || (int) $obj->id === (int) $admin->id) {
            throw new ErrorNegocio('Elige otro usuario activo.');
        }
        if ($request->session()->has('impersonador_id')) {
            throw new ErrorNegocio('Vuelve primero a tu cuenta.');
        }
        if (self::esCuentaSistema($obj)) {
            throw new ErrorNegocio('No se puede impersonar la cuenta de sistema.');
        }
        // Como la app original: app_impersonar deja la marca en el servidor y la entrada en auditoría.
        if (! $this->rpcImpersonar($admin, (int) $obj->id, true)) {
            DB::table('app_auditoria')->insert(['accion' => 'impersonar', 'actor_id' => $admin->id, 'actor_label' => $admin->nombre ?: $admin->username, 'objetivo_id' => $obj->id,
                'objetivo_label' => $obj->nombre ?: $obj->username, 'resumen' => ($admin->nombre ?: $admin->username).' entra como '.($obj->nombre ?: $obj->username), 'detalle' => 'Inicio de impersonación (app Laravel).', 'canal' => 'impersonate']);
        }
        Auth::login($obj);
        $request->session()->regenerate();
        $request->session()->put('impersonador_id', (int) $admin->id);

        return redirect()->route('dashboard')->with('status', 'Ahora actúas como Nº '.$obj->etiqueta().'. Todo lo que hagas quedará a su nombre.');
    }

    public function dejarImpersonar(Request $request)
    {
        $adminId = (int) $request->session()->pull('impersonador_id');
        if (! $adminId) {
            // Ya no se está actuando como otro (p. ej. doble clic en «Volver a mi cuenta»): no se cierra la sesión.
            return redirect()->route('dashboard');
        }
        $admin = Policia::find($adminId);
        if (! $admin || ! $admin->isAdmin() || $admin->eliminado || $admin->activo === false) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }
        $obj = $request->user();
        if (! $this->rpcImpersonar($admin, (int) $obj?->id, false)) {
            DB::table('app_auditoria')->insert(['accion' => 'dejar_impersonar', 'actor_id' => $admin->id, 'actor_label' => $admin->nombre ?: $admin->username, 'objetivo_id' => $obj?->id,
                'objetivo_label' => $obj ? ($obj->nombre ?: $obj->username) : null, 'resumen' => ($admin->nombre ?: $admin->username).' deja de actuar como '.($obj ? ($obj->nombre ?: $obj->username) : '—'), 'detalle' => 'Fin de impersonación.', 'canal' => 'impersonate']);
        }
        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->route('policias.index')->with('status', 'Has vuelto a tu cuenta.');
    }

    /** Cuenta técnica «admin» (esCuentaAdminSistema de la app original): no es un agente del plantel. */
    private static function esCuentaSistema(Policia $p): bool
    {
        return strtolower(trim((string) $p->username)) === 'admin' || strtolower(trim((string) $p->nombre)) === 'admin';
    }

    /**
     * Llama a app_impersonar como el administrador. Devuelve false si la base no tiene la función
     * (entonces se audita a mano); los rechazos de la función se enseñan al usuario.
     */
    private function rpcImpersonar(Policia $admin, int $objetivo, bool $iniciar): bool
    {
        $existe = rescue(fn () => (bool) DB::selectOne("select to_regprocedure('public.app_impersonar(bigint, boolean)') is not null as hay")->hay, false, false);
        if (! $existe || ! $admin->auth_user_id || ! \App\Support\ComoUsuario::hayTablaImpersonacion()) {
            return false;
        }
        \App\Support\ComoUsuario::run($admin, fn () => DB::select('select public.app_impersonar(?, ?)', [$objetivo, $iniciar]));

        return true;
    }

    public function tutorCrear(Request $request, int $id, \App\Services\PoliciaTutorService $tutor)
    {
        $r = $tutor->crear($request->user(), $id, (string) $request->input('fecha_inicio'), (string) $request->input('fecha_fin'), (string) $request->input('hora_inicio'), (string) $request->input('hora_fin'), $request->boolean('publicar_extras'));
        $msg = 'Periodo de policía tutor guardado.';
        if ($r['solapes']) {
            $msg .= " Tapa {$r['solapes']} turno(s) de trabajo".($r['extras'] ? "; se han publicado {$r['extras']} turno(s) extra para cubrirlos." : ' (no se han publicado turnos extra).');
        }

        return redirect()->route('policias.edit', $id)->with('status', $msg);
    }

    public function tutorQuitar(Request $request, int $id, int $periodo, \App\Services\PoliciaTutorService $tutor)
    {
        if (! DB::table('app_policia_tutor')->where('id', $periodo)->where('policia_id', $id)->exists()) {
            throw new ErrorNegocio('Periodo no encontrado.');
        }
        $tutor->quitar($request->user(), $periodo);

        return redirect()->route('policias.edit', $id)->with('status', 'Periodo quitado. El cuadrante vuelve a mostrar el turno de esos días (los turnos extra publicados siguen activos).');
    }
}

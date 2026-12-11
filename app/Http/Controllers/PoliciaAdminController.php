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

    public function index(Request $request)
    {
        $f = ['texto' => trim((string) $request->query('texto', '')), 'rol' => (string) $request->query('rol', 'all'), 'grupo' => (string) $request->query('grupo', 'all'), 'estado' => (string) $request->query('estado', 'activos')];
        $lista = Policia::query()->where(fn ($q) => $f['estado'] === 'eliminados' ? $q->where('eliminado', true) : $q->whereNull('eliminado')->orWhere('eliminado', false))->get()
            ->filter(function ($p) use ($f) {
                if ($f['estado'] === 'activos' && $p->activo === false) {
                    return false;
                }
                if ($f['estado'] === 'inactivos' && $p->activo !== false) {
                    return false;
                }
                if ($f['rol'] !== 'all' && ! in_array($f['rol'], $p->roles(), true)) {
                    return false;
                }
                if ($f['grupo'] !== 'all' && (string) $p->grupo !== ($f['grupo'] === 'sin' ? '' : $f['grupo'])) {
                    return false;
                }
                $t = mb_strtolower($f['texto']);

                return $t === '' || str_contains(mb_strtolower($p->numero_interno.' '.$p->username.' '.$p->nombre.' '.$p->categoria), $t);
            })->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return view('policias.index', ['lista' => $lista, 'f' => $f, 'grupos' => Policia::query()->whereNotNull('grupo')->distinct()->orderBy('grupo')->pluck('grupo'),
            'nums' => Policia::pluck('numero_interno', 'id')]);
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
        DB::table('app_auditoria')->insert(['accion' => 'impersonar', 'actor_id' => $admin->id, 'actor_label' => $admin->nombre ?: $admin->username, 'objetivo_id' => $obj->id,
            'objetivo_label' => $obj->nombre ?: $obj->username, 'resumen' => ($admin->nombre ?: $admin->username).' entra como '.($obj->nombre ?: $obj->username), 'detalle' => 'Inicio de impersonación (app Laravel).', 'canal' => 'impersonate']);
        Auth::login($obj);
        $request->session()->regenerate();
        $request->session()->put('impersonador_id', (int) $admin->id);

        return redirect()->route('dashboard')->with('status', 'Ahora actúas como Nº '.$obj->etiqueta().'. Todo lo que hagas quedará a su nombre.');
    }

    public function dejarImpersonar(Request $request)
    {
        $adminId = (int) $request->session()->pull('impersonador_id');
        $admin = $adminId ? Policia::find($adminId) : null;
        if (! $admin || ! $admin->isAdmin() || $admin->eliminado || $admin->activo === false) {
            Auth::logout();
            $request->session()->invalidate();

            return redirect()->route('login');
        }
        $obj = $request->user();
        DB::table('app_auditoria')->insert(['accion' => 'dejar_impersonar', 'actor_id' => $admin->id, 'actor_label' => $admin->nombre ?: $admin->username, 'objetivo_id' => $obj?->id,
            'objetivo_label' => $obj ? ($obj->nombre ?: $obj->username) : null, 'resumen' => ($admin->nombre ?: $admin->username).' deja de actuar como '.($obj ? ($obj->nombre ?: $obj->username) : '—'), 'detalle' => 'Fin de impersonación.', 'canal' => 'impersonate']);
        Auth::login($admin);
        $request->session()->regenerate();

        return redirect()->route('policias.index')->with('status', 'Has vuelto a tu cuenta.');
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

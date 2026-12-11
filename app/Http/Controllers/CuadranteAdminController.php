<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CuadranteAdminService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;

/** Cuadrantes: generar, borrar y ajustar días a mano (solo admin; middleware rol:admin). */
class CuadranteAdminController extends Controller
{
    public function __construct(private CuadranteAdminService $svc) {}

    public function index()
    {
        $anio = (int) substr(Fechas::hoy(), 0, 4);

        return view('cuadrantes.admin', [
            'grupos' => $this->svc->grupos(), 'resumen' => $this->svc->resumen(), 'fases' => CuadranteAdminService::fases(),
            'desde' => "{$anio}-01-01", 'hasta' => "{$anio}-12-31",
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
                ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT)),
        ]);
    }

    public function generar(Request $request)
    {
        $d = $request->validate(['grupo' => ['nullable', 'integer'], 'desde' => ['required', 'date_format:Y-m-d'], 'hasta' => ['required', 'date_format:Y-m-d'], 'fase' => ['nullable', 'integer', 'min:0', 'max:5']]);
        $r = $this->svc->generar($request->user(), isset($d['grupo']) ? (int) $d['grupo'] : null, $d['desde'], $d['hasta'], isset($d['fase']) ? (int) $d['fase'] : null, $request->boolean('forzar'));

        return redirect()->route('cuadrantes.admin')->with('status', "Cuadrante generado: {$r['agentes']} agente(s), {$r['dias']} días.");
    }

    public function eliminar(Request $request)
    {
        $d = $request->validate(['alcance' => ['required', 'in:todo,grupo,agente'], 'grupo' => ['nullable', 'integer'], 'policia_id' => ['nullable', 'integer'], 'confirmacion' => ['required', 'in:BORRAR']],
            ['confirmacion.in' => 'Escribe BORRAR para confirmar.', 'confirmacion.required' => 'Escribe BORRAR para confirmar.']);
        $r = $this->svc->eliminar($request->user(), $d['alcance'], isset($d['grupo']) ? (int) $d['grupo'] : null, isset($d['policia_id']) ? (int) $d['policia_id'] : null);

        return redirect()->route('cuadrantes.admin')->with('status', "Cuadrante eliminado ({$r['agentes']} agente(s), {$r['dias']} días). Las solicitudes no se han modificado.");
    }

    public function ajuste(Request $request)
    {
        $pid = (int) $request->query('policia');
        $f = (string) $request->query('fecha', Fechas::hoy());
        $p = $pid ? Policia::find($pid) : null;
        $valida = $p && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f);

        return view('cuadrantes.ajuste', [
            'p' => $p, 'fecha' => $f, 'dias' => $valida ? $this->svc->diasDe($pid, $f) : collect(), 'aj' => $valida ? $this->svc->ajuste($pid, $f) : null,
            'cupos' => $valida ? collect(['ap', 'vacaciones', 'compensacion'])->mapWithKeys(fn ($m) => [$m => $this->svc->cupo($p, $f, $m)])->all() : [],
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
                ->sortBy(fn ($x) => str_pad((string) $x->numero_interno, 10, '0', STR_PAD_LEFT)),
        ]);
    }

    public function aplicarAjuste(Request $request)
    {
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d'], 'modo' => ['required', 'string'], 'motivo' => ['nullable', 'string', 'max:300']]);
        $volver = redirect()->route('cuadrantes.ajuste', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']]);
        try {
            $this->svc->aplicarAjuste($request->user(), (int) $d['policia_id'], $d['fecha'], $d['modo'], $d['motivo'] ?? null, $request->boolean('sin_cupo'));
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['ajuste' => $e->getMessage()])->withInput();
        }

        return $volver->with('status', 'Día cambiado y registrado en auditoría.');
    }

    public function quitarAjuste(Request $request)
    {
        $d = $request->validate(['policia_id' => ['required', 'integer'], 'fecha' => ['required', 'date_format:Y-m-d']]);
        $this->svc->quitarAjuste($request->user(), (int) $d['policia_id'], $d['fecha']);

        return redirect()->route('cuadrantes.ajuste', ['policia' => $d['policia_id'], 'fecha' => $d['fecha']])->with('status', 'Ajuste quitado: el día vuelve a como estaba.');
    }
}

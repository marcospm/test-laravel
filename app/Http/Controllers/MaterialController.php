<?php

namespace App\Http\Controllers;

use App\Services\MaterialService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class MaterialController extends Controller
{
    public function __construct(private MaterialService $svc) {}

    private static function tipo(Request $r): string
    {
        return $r->route('tipo') === 'armamento' ? 'armamento' : 'vestuario';
    }

    public function index(Request $request)
    {
        $t = self::tipo($request);
        $u = $request->user();
        $tabla = MaterialService::TIPOS[$t]['tabla'];
        $vista = in_array($request->query('vista'), ['pendientes', 'historial'], true) ? $request->query('vista') : 'mias';
        if (($vista === 'pendientes' && ! $this->svc->esResponsable($t, $u)) || ($vista === 'historial' && ! $this->svc->puedeVerHistorial($t, $u))) {
            return redirect()->route('material.index', $t)->withErrors(['permiso' => "No tienes acceso a esa lista de {$t}."]);
        }
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
        $q = ['estado' => (string) $request->query('estado', 'all'), 'desde' => $fecha($request->query('desde')), 'hasta' => $fecha($request->query('hasta')), 'texto' => trim((string) $request->query('texto', ''))];
        $lista = DB::table($tabla.' as s')->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')->select('s.*')
            ->when($vista === 'mias', fn ($w) => $w->where('s.solicitante_id', $u->id))
            ->when($vista === 'pendientes', fn ($w) => $w->where('s.estado', 'pendiente_aprobacion'))
            ->when($vista === 'historial', fn ($w) => $w->where('s.estado', '!=', 'pendiente_aprobacion'))
            ->when($vista !== 'pendientes' && $q['estado'] !== 'all', fn ($w) => $w->where('s.estado', $q['estado']))
            ->when($q['desde'], fn ($w) => $w->where('s.fecha', '>=', $q['desde']))->when($q['hasta'], fn ($w) => $w->where('s.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('p.numero_interno', 'ilike', '%'.$q['texto'].'%')->orWhereRaw('s.lineas::text ilike ?', ['%'.$q['texto'].'%'])->orWhereRaw('s.fecha::text like ?', ['%'.$q['texto'].'%'])))
            ->when($vista === 'pendientes', fn ($w) => $w->orderBy('s.fecha'), fn ($w) => $w->orderByDesc('s.id'))->paginate(10)->withQueryString();

        return view('material.index', ['tipo' => $t, 'vista' => $vista, 'q' => $q, 'lista' => $lista,
            'nums' => \App\Models\Policia::pluck('numero_interno', 'id'), 'hayResponsables' => $this->svc->responsables($t)->isNotEmpty()]);
    }

    public function create(Request $request)
    {
        $t = self::tipo($request);

        return view('material.form', ['tipo' => $t, 'catalogo' => $this->svc->catalogo($t), 'hoy' => Fechas::hoy()]);
    }

    public function store(Request $request)
    {
        $t = self::tipo($request);
        $id = $this->svc->crear($t, $request->user(), (string) $request->input('fecha'), (array) $request->input('lineas', []), $request->input('observaciones'), $request->boolean('firma'));

        return redirect()->route('material.show', [$t, $id])->with('status', 'Petición enviada.');
    }

    public function show(Request $request, string $tipo, int $id)
    {
        $t = self::tipo($request);
        $s = DB::table(MaterialService::TIPOS[$t]['tabla'])->where('id', $id)->first() ?? abort(404);
        abort_unless($this->svc->puedeVer($t, $s, $request->user()), 403);

        $u = $request->user();
        $otro = $this->svc->responsables($t)->contains(fn ($p) => (int) $p->id !== (int) $u->id);

        return view('material.show', ['tipo' => $t, 's' => $s, 'agente' => \App\Models\Policia::find($s->solicitante_id),
            'responsable' => $this->svc->esResponsable($t, $u) && ((int) $s->solicitante_id !== (int) $u->id || ! $otro)]);
    }

    public function accion(Request $request, string $tipo, int $id, string $accion)
    {
        $t = self::tipo($request);
        try {
            match ($accion) {
                'aprobar' => $this->svc->resolver($t, $request->user(), $id, true, null),
                'rechazar' => $this->svc->resolver($t, $request->user(), $id, false, (string) $request->input('motivo')),
                'cancelar' => $this->svc->cancelar($t, $request->user(), $id),
                default => abort(404),
            };
        } catch (ErrorNegocio $e) {
            return redirect()->route('material.show', [$t, $id])->withErrors(['m' => $e->getMessage()]);
        }

        return redirect()->route('material.show', [$t, $id])->with('status', ['aprobar' => 'Petición aprobada.', 'rechazar' => 'Petición rechazada.', 'cancelar' => 'Petición cancelada.'][$accion]);
    }
}

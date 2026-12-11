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

        return view('material.index', ['tipo' => $t, 'mias' => DB::table($tabla)->where('solicitante_id', $u->id)->orderByDesc('id')->limit(50)->get(),
            'pendientes' => $this->svc->esResponsable($t, $u) ? DB::table($tabla)->where('estado', 'pendiente_aprobacion')->orderBy('fecha')->get() : collect(),
            'historial' => $this->svc->puedeVerHistorial($t, $u) ? DB::table($tabla)->where('estado', '!=', 'pendiente_aprobacion')->orderByDesc('id')->limit(100)->get() : collect(),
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

        return view('material.show', ['tipo' => $t, 's' => $s, 'agente' => \App\Models\Policia::find($s->solicitante_id),
            'responsable' => $this->svc->esResponsable($t, $request->user())]);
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

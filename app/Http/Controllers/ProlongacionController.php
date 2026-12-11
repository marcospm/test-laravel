<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ProlongacionService;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ProlongacionController extends Controller
{
    public function __construct(private ProlongacionService $pro) {}

    public function index(Request $request)
    {
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
            'agente' => (string) $request->query('agente', (string) $request->user()->id),
        ];
        $f = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $lista = DB::table(ProlongacionService::TABLA.' as s')->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')
            ->select('s.*', 'p.numero_interno')
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when(is_numeric($q['agente']), fn ($w) => $w->where('s.solicitante_id', (int) $q['agente']))
            ->when($f($q['desde']), fn ($w) => $w->where('s.fecha', '>=', $q['desde']))
            ->when($f($q['hasta']), fn ($w) => $w->where('s.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('p.numero_interno', 'ilike', '%'.$q['texto'].'%')->orWhere('s.motivo', 'ilike', '%'.$q['texto'].'%')))
            ->orderByDesc('s.id')->paginate(10)->withQueryString();

        return view('prolongacion.index', ['lista' => $lista, 'q' => $q, 'agentesFiltro' => self::agentesFiltro(), 'puedeAsignar' => $this->pro->puedeAsignar($request->user())]);
    }

    /** Agentes activos para el filtro «Agente» (como listAgentesActivos). */
    public static function agentesFiltro()
    {
        return Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    private function agentesAsignables(Policia $u)
    {
        return Policia::query()
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->when(! $u->isAdmin() && ! $u->isSupervisor(), fn ($w) => $w->where('depende_de_id', $u->id))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function create(Request $request)
    {
        return view('prolongacion.form', ['modo' => 'nueva', 's' => null, 'agentes' => [], 'hoy' => Fechas::hoy()]);
    }

    public function asignarForm(Request $request)
    {
        if (! $this->pro->puedeAsignar($request->user())) {
            return redirect()->route('prolongacion.index')->withErrors(['permiso' => 'No tienes permiso para asignar prolongaciones.']);
        }

        return view('prolongacion.form', ['modo' => 'asignar', 's' => null, 'agentes' => $this->agentesAsignables($request->user()), 'hoy' => Fechas::hoy()]);
    }

    /** Turnos de trabajo de un agente en una fecha. */
    public function turnos(Request $request)
    {
        $pid = $request->query('policia') ? (int) $request->query('policia') : (int) $request->user()->id;
        $f = (string) $request->query('fecha', '');
        $t = preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? Jornada::turnosTrabajo($pid, $f) : [];

        return response()->json(['dia' => Fechas::conDia($f), 'turnos' => array_map(fn ($x) => [
            'value' => CuadranteMensual::normalizar($x), 'label' => CuadranteMensual::labelTurno($x),
        ], $t)]);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'string', 'max:40'],
            'horas' => ['nullable', 'string', 'max:5'],
            'minutos' => ['nullable', 'string', 'max:5'],
            'motivo' => ['required', 'string', 'max:1000'],
            'policia_id' => ['nullable', 'integer'],
            'cuenta_para_prioridad' => ['nullable'],
        ], ['turno.required' => 'Debes indicar el turno que se prolonga (día o noche).']);
    }

    public function store(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->pro->crear($request->user(), $d['fecha'], $d['turno'], $d['horas'] ?? '', $d['minutos'] ?? '', $d['motivo']);

        return redirect()->route('prolongacion.show', $s->id)->with('status', $s->estado === 'aprobada' ? 'Prolongación registrada y aprobada.' : 'Prolongación comunicada. Queda pendiente de aprobación.');
    }

    public function asignar(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->pro->asignar($request->user(), (int) ($d['policia_id'] ?? 0), $d['fecha'], $d['turno'], $d['horas'] ?? '', $d['minutos'] ?? '', $d['motivo'], $request->boolean('cuenta_para_prioridad'));

        return redirect()->route('prolongacion.show', $s->id)->with('status', 'Prolongación asignada.');
    }

    public function show(Request $request, int $id)
    {
        $u = $request->user();
        $s = $this->pro->find($id) ?? abort(404);

        return view('prolongacion.show', [
            's' => $s, 'agente' => Policia::find($s->solicitante_id), 'creador' => Policia::find($s->creado_por_id),
            'puedeAprobar' => $this->pro->puedeAprobar($s, $u), 'puedeCancelar' => $this->pro->puedeCancelar($s, $u),
            'puedeEditar' => $this->pro->puedeEditar($s, $u),
        ]);
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->pro->find($id) ?? abort(404);
        if (! $this->pro->puedeEditar($s, $request->user())) {
            return redirect()->route('prolongacion.show', $id)->withErrors(['permiso' => 'No tienes permiso para editar esta prolongación.']);
        }

        return view('prolongacion.form', ['modo' => 'editar', 's' => $s, 'agentes' => [], 'hoy' => Fechas::hoy()]);
    }

    public function update(Request $request, int $id)
    {
        $d = $this->datos($request);
        $this->pro->editar($request->user(), $id, $d['fecha'], $d['turno'], $d['horas'] ?? '', $d['minutos'] ?? '', $d['motivo'], $request->boolean('cuenta_para_prioridad'));

        return redirect()->route('prolongacion.show', $id)->with('status', 'Prolongación actualizada.');
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->pro->aprobar($request->user(), $id, $request->boolean('cuenta_para_prioridad', true)), $id, 'Prolongación aprobada.');
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->pro->rechazar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Prolongación rechazada.');
    }

    public function cancelar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->pro->cancelar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Prolongación cancelada.');
    }

    private function accion(callable $fn, int $id, string $ok)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('prolongacion.show', $id)->withErrors(['prolongacion' => $e->getMessage()]);
        }

        return redirect()->route('prolongacion.show', $id)->with('status', $ok);
    }
}

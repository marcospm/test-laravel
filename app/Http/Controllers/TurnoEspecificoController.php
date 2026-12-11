<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\EspecialidadService;
use App\Services\TurnoEspecificoService;
use App\Support\Ausencias;
use App\Support\ErrorNegocio;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class TurnoEspecificoController extends Controller
{
    public function __construct(private TurnoEspecificoService $svc, private EspecialidadService $esp) {}

    public function index(Request $request)
    {
        $u = $request->user();
        $q = ['estado' => (string) $request->query('estado', 'all'), 'desde' => (string) $request->query('desde', ''), 'hasta' => (string) $request->query('hasta', ''), 'texto' => trim((string) $request->query('texto', '')),
            'agente' => (string) $request->query('agente', (string) $u->id)];
        $f = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);
        $lista = DB::table(TurnoEspecificoService::TABLA.' as s')->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')->leftJoin('app_especialidades as e', 'e.id', '=', 's.especialidad_id')
            ->select('s.*', 'p.numero_interno', 'e.nombre as esp_nombre')
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when(is_numeric($q['agente']), fn ($w) => $w->where('s.solicitante_id', (int) $q['agente']))
            ->when($f($q['desde']), fn ($w) => $w->where('s.fecha', '>=', $q['desde']))
            ->when($f($q['hasta']), fn ($w) => $w->where('s.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w->where('p.numero_interno', 'ilike', '%'.$q['texto'].'%')->orWhere('e.nombre', 'ilike', '%'.$q['texto'].'%')->orWhere('s.motivo', 'ilike', '%'.$q['texto'].'%')))
            ->orderByDesc('s.id')->paginate(10)->withQueryString();

        return view('turnos-especificos.index', ['lista' => $lista, 'q' => $q, 'agentesFiltro' => ProlongacionController::agentesFiltro(), 'puedeAdminEsp' => $u->isAdmin(), 'puedeAsignar' => $this->svc->puedeAsignar($u), 'puedeReportar' => $this->esp->dePolicia((int) $u->id)->isNotEmpty()]);
    }

    private function agentes(Policia $u)
    {
        return Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->when(! $this->svc->asignaACualquiera($u), fn ($w) => $w->where('depende_de_id', $u->id))
            ->whereIn('id', DB::table('app_especialidades_asignacion')->select('policia_id'))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function create(Request $request)
    {
        $mias = $this->esp->dePolicia((int) $request->user()->id);
        if ($mias->isEmpty()) {
            return redirect()->route('turnos-especificos.index')->withErrors(['esp' => 'No tienes ninguna especialidad asignada. Pide al administrador que te la asigne.']);
        }

        return view('turnos-especificos.form', ['modo' => 'nuevo', 's' => null, 'especialidades' => $mias, 'agentes' => [], 'mapa' => []]);
    }

    public function asignarForm(Request $request)
    {
        $u = $request->user();
        if (! $this->svc->puedeAsignar($u)) {
            return redirect()->route('turnos-especificos.index')->withErrors(['permiso' => 'No tienes permiso para asignar turnos específicos.']);
        }
        $agentes = $this->agentes($u);
        $mapa = DB::table('app_especialidades_asignacion')->whereIn('policia_id', $agentes->pluck('id'))->get()->groupBy('policia_id')->map(fn ($g) => $g->pluck('especialidad_id')->all())->all();

        return view('turnos-especificos.form', ['modo' => 'asignar', 's' => null, 'especialidades' => $this->esp->todas(true), 'agentes' => $agentes, 'mapa' => $mapa]);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'], 'especialidad_id' => ['required', 'integer'],
            'horas' => ['nullable', 'string', 'max:5'], 'minutos' => ['nullable', 'string', 'max:5'],
            'motivo' => ['nullable', 'string', 'max:1000'], 'policia_id' => ['nullable', 'integer'],
            'motivo_no_prioridad' => ['nullable', 'string', 'max:500'],
        ], ['especialidad_id.required' => 'Selecciona la especialidad.']);
    }

    public function store(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->svc->crear($request->user(), $d['fecha'], (int) $d['especialidad_id'], $d['horas'] ?? '', $d['minutos'] ?? '', $d['motivo'] ?? '');

        return redirect()->route('turnos-especificos.show', $s->id)->with('status', $s->estado === 'aprobada' ? 'Horas registradas y aprobadas.' : 'Horas reportadas. Quedan pendientes de aprobación.');
    }

    public function asignar(Request $request)
    {
        $d = $this->datos($request);
        $s = $this->svc->asignar($request->user(), (int) ($d['policia_id'] ?? 0), $d['fecha'], (int) $d['especialidad_id'], $d['horas'] ?? '', $d['minutos'] ?? '', $d['motivo'] ?? '', $request->boolean('cuenta_para_prioridad'), $d['motivo_no_prioridad'] ?? null);

        return redirect()->route('turnos-especificos.show', $s->id)->with('status', 'Turno específico asignado.');
    }

    public function show(Request $request, int $id)
    {
        $u = $request->user();
        $s = $this->svc->find($id) ?? abort(404);

        return view('turnos-especificos.show', ['s' => $s, 'esp' => $this->svc->nombreEsp((int) $s->especialidad_id), 'agente' => Policia::find($s->solicitante_id), 'creador' => Policia::find($s->creado_por_id),
            'puedeAprobar' => $this->svc->puedeAprobar($s, $u), 'puedeCancelar' => $this->svc->puedeCancelar($s, $u), 'puedeEditar' => $this->svc->puedeEditar($s, $u)]);
    }

    public function edit(Request $request, int $id)
    {
        $s = $this->svc->find($id) ?? abort(404);
        if (! $this->svc->puedeEditar($s, $request->user())) {
            return redirect()->route('turnos-especificos.show', $id)->withErrors(['permiso' => 'No tienes permiso para editar este turno específico.']);
        }

        return view('turnos-especificos.form', ['modo' => 'editar', 's' => $s, 'especialidades' => $this->esp->dePolicia((int) $s->solicitante_id), 'agentes' => [], 'mapa' => []]);
    }

    public function update(Request $request, int $id)
    {
        $d = $this->datos($request);
        $this->svc->editar($request->user(), $id, $d['fecha'], (int) $d['especialidad_id'], $d['horas'] ?? '', $d['minutos'] ?? '', $d['motivo'] ?? '', $request->boolean('cuenta_para_prioridad'), $d['motivo_no_prioridad'] ?? null);

        return redirect()->route('turnos-especificos.show', $id)->with('status', 'Turno específico actualizado.');
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->svc->aprobar($request->user(), $id, $request->boolean('cuenta_para_prioridad'), $request->input('motivo_no_prioridad')), $id, 'Turno específico aprobado.');
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->svc->rechazar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Turno específico rechazado.');
    }

    public function cancelar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->svc->cancelar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Turno específico cancelado.');
    }

    private function accion(callable $fn, int $id, string $ok)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('turnos-especificos.show', $id)->withErrors(['te' => $e->getMessage()])->withInput();
        }

        return redirect()->route('turnos-especificos.show', $id)->with('status', $ok);
    }
}

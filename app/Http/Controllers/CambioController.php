<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\CambioTurnoService;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CambioController extends Controller
{
    public function __construct(private CambioTurnoService $cambios) {}

    private function base(Request $request, bool $historial = false)
    {
        $u = $request->user();
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
            'policia' => (string) $request->query('policia', 'all'),
        ];
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);

        $query = DB::table(CambioTurnoService::TABLA.' as s')
            ->leftJoin('policias as ps', 'ps.id', '=', 's.solicitante_id')
            ->leftJoin('policias as pd', 'pd.id', '=', 's.destinatario_id')
            ->select('s.*', 'ps.numero_interno as num_sol', 'ps.grupo as grupo_sol', 'pd.numero_interno as num_dest', 'pd.grupo as grupo_dest')
            ->when(! $u->isAdmin() && ! $u->isSupervisor(), fn ($w) => $w->where(fn ($w) => $w
                ->where('s.solicitante_id', $u->id)->orWhere('s.destinatario_id', $u->id)->orWhere('ps.depende_de_id', $u->id)))
            ->when($q['estado'] !== 'all' && isset(CambioTurnoService::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when($historial && is_numeric($q['policia']), fn ($w) => $w->where(fn ($w) => $w->where('s.solicitante_id', (int) $q['policia'])->orWhere('s.destinatario_id', (int) $q['policia'])))
            ->when($fecha($q['desde']), fn ($w) => $w->where(fn ($w) => $w->where('s.fecha_solicitante', '>=', $q['desde'])->orWhere('s.fecha_destinatario', '>=', $q['desde'])))
            ->when($fecha($q['hasta']), fn ($w) => $w->where(fn ($w) => $w->where('s.fecha_solicitante', '<=', $q['hasta'])->orWhere('s.fecha_destinatario', '<=', $q['hasta'])))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('ps.numero_interno', 'ilike', '%'.$q['texto'].'%')->orWhere('pd.numero_interno', 'ilike', '%'.$q['texto'].'%')
                ->orWhere('ps.nombre', 'ilike', '%'.$q['texto'].'%')->orWhere('pd.nombre', 'ilike', '%'.$q['texto'].'%')->orWhereRaw('s.id::text = ?', [$q['texto']])
                ->orWhere('s.motivo', 'ilike', '%'.$q['texto'].'%')));

        return [$u, $q, $query];
    }

    public function index(Request $request)
    {
        [$u, $q, $query] = $this->base($request);
        // Arriba, lo que espera una acción tuya (aceptar como compañero o aprobar como responsable).
        $pendientesMios = (clone $query)->whereIn('s.estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])->orderByDesc('s.id')->get()
            ->filter(fn ($s) => $this->cambios->puedeAceptar($s, $u) || $this->cambios->puedeAprobar($s, $u))->values();
        $lista = $query->whereNotIn('s.id', $pendientesMios->pluck('id'))->orderByDesc('s.id')->paginate(10)->withQueryString();

        return view('cambios.index', ['lista' => $lista, 'pendientes' => $pendientesMios, 'q' => $q, 'historial' => false, 'agentes' => []]);
    }

    public function historial(Request $request)
    {
        [, $q, $query] = $this->base($request, true);
        $agentes = Policia::query()->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return view('cambios.index', ['lista' => $query->orderByDesc('s.id')->paginate(10)->withQueryString(),
            'pendientes' => collect(), 'q' => $q, 'historial' => true, 'agentes' => $agentes, 'total' => DB::table(CambioTurnoService::TABLA)->count()]);
    }

    public function create(Request $request)
    {
        $u = $request->user();
        $agentes = Policia::query()->where('id', '!=', $u->id)
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return view('cambios.nueva', ['agentes' => $agentes, 'hoy' => Fechas::hoy(), 'horas' => $this->cambios->horasAntelacion()]);
    }

    /** Asignaciones de un agente en una fecha (yo o el compañero elegido). */
    public function asignaciones(Request $request)
    {
        $pid = $request->query('policia') ? (int) $request->query('policia') : (int) $request->user()->id;
        $fecha = (string) $request->query('fecha', '');

        return response()->json($this->cambios->asignaciones($pid, $fecha) + ['dia' => Fechas::conDia($fecha)]);
    }

    /** Intercambios factibles con el turno que el agente quiere ceder. */
    public function sugerencias(Request $request)
    {
        return response()->json($this->cambios->sugerir(
            $request->user(),
            (string) $request->query('fecha', ''),
            (string) $request->query('turno', ''),
        ));
    }

    public function store(Request $request)
    {
        $d = $request->validate([
            'destinatario_id' => ['required', 'integer'],
            'fecha_solicitante' => ['required', 'date_format:Y-m-d'],
            'turno_solicitante' => ['required', 'string', 'max:40'],
            'fecha_destinatario' => ['required', 'date_format:Y-m-d'],
            'turno_destinatario' => ['required', 'string', 'max:40'],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ], [
            'turno_solicitante.required' => 'Elige tu turno de ese día.',
            'turno_destinatario.required' => 'Elige el turno de tu compañero.',
        ]);
        $s = $this->cambios->crear($request->user(), (int) $d['destinatario_id'], $d['fecha_solicitante'], $d['turno_solicitante'],
            $d['fecha_destinatario'], $d['turno_destinatario'], (string) ($d['motivo'] ?? ''));

        return redirect()->route('cambios.show', $s->id)->with('status', 'Solicitud de cambio enviada a tu compañero.');
    }

    public function show(Request $request, int $id)
    {
        $u = $request->user();
        $s = $this->cambios->find($id) ?? abort(404);
        if (! $this->cambios->puedeVer($u, $s)) {
            return redirect()->route('cambios.index')->withErrors(['permiso' => 'No tienes permiso para ver esta solicitud.']);
        }

        return view('cambios.show', [
            's' => $s, 'sol' => Policia::find($s->solicitante_id), 'dest' => Policia::find($s->destinatario_id),
            'aprobador' => $s->aprobacion_supervisor_solicitante_por_id ? Policia::find($s->aprobacion_supervisor_solicitante_por_id) : null,
            'puedeAceptar' => $this->cambios->puedeAceptar($s, $u), 'puedeAprobar' => $this->cambios->puedeAprobar($s, $u),
            'puedeRechazar' => $this->cambios->puedeRechazar($s, $u), 'puedeCancelar' => $this->cambios->puedeCancelar($s, $u),
        ]);
    }

    public function aceptar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->cambios->aceptar($request->user(), $id), $id, 'Has aceptado el cambio. Falta la aprobación del responsable.');
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->cambios->aprobar($request->user(), $id), $id, 'Cambio aprobado y aplicado en el cuadrante.');
    }

    public function rechazar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->cambios->rechazar($request->user(), $id, (string) $request->input('motivo', '')), $id, 'Cambio rechazado.');
    }

    public function cancelar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->cambios->cancelar($request->user(), $id), $id, 'Cambio cancelado.');
    }

    private function accion(callable $fn, int $id, string $ok)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('cambios.show', $id)->withErrors(['cambio' => $e->getMessage()]);
        }

        return redirect()->route('cambios.show', $id)->with('status', $ok);
    }
}

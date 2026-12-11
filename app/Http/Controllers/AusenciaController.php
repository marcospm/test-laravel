<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\AusenciaService;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Pantallas comunes de AP, compensación y bajas: listado, nueva, detalle y acciones.
 * Cada hija define su servicio y sus textos en cfg().
 */
abstract class AusenciaController extends Controller
{
    abstract protected function servicio(): AusenciaService;

    /**
     * ruta (prefijo de nombres), modo (turno|rango), titulo, corto, nueva, clave (conflictos),
     * aplicada (texto del paso 3), y textos de los mensajes.
     */
    abstract protected function cfg(): array;

    abstract protected function crear(Policia $user, array $data): object;

    /** Línea bajo el título del listado (días que quedan…). */
    protected function resumen(Policia $user): ?string
    {
        return null;
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $cfg = $this->cfg();
        $svc = $this->servicio();
        $rango = $cfg['modo'] === 'rango';
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
        ];
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', $v);

        $qBase = DB::table($svc::TABLA.' as s')
            ->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')
            ->select('s.*', 'p.numero_interno', 'p.nombre')
            ->when(! $user->isAdmin() && ! $user->isSupervisor(), fn ($w) => $w->where(fn ($w) => $w
                ->where('s.solicitante_id', $user->id)->orWhere('p.depende_de_id', $user->id)))
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when($fecha($q['desde']), fn ($w) => $w->where($rango ? 's.fecha_fin' : 's.fecha', '>=', $q['desde']))
            ->when($fecha($q['hasta']), fn ($w) => $w->where($rango ? 's.fecha_inicio' : 's.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('p.numero_interno', 'ilike', '%'.$q['texto'].'%')
                ->orWhere('p.nombre', 'ilike', '%'.$q['texto'].'%')
                ->orWhere('s.motivo', 'ilike', '%'.$q['texto'].'%')))
            ->orderByDesc('s.id');

        // Arriba, lo que espera tu aprobación (sin el paso del compañero de un cambio de turno).
        $pendientes = collect();
        if ($cfg['flujoAprobacion'] ?? false) {
            $pendientes = (clone $qBase)->where('s.estado', 'pendiente_aprobacion')->orderByDesc('s.id')->get()
                ->filter(fn ($s) => $svc->puedeAprobar($s, $user))->values();
            if ($pendientes->isNotEmpty()) {
                $qBase->whereNotIn('s.id', $pendientes->pluck('id'));
            }
        }
        $lista = $qBase->paginate(10)->withQueryString();

        return view('ausencias.index', [
            'lista' => $lista, 'pendientes' => $pendientes, 'q' => $q, 'cfg' => $cfg, 'resumen' => $this->resumen($user),
        ]);
    }

    public function create()
    {
        return view('ausencias.nueva', ['cfg' => $this->cfg(), 'hoy' => Fechas::hoy(), 's' => null]);
    }

    /** Turnos de trabajo del día y avisos de conflicto (formulario de nueva solicitud). */
    public function turnos(Request $request, Ausencias $ausencias)
    {
        $fecha = (string) $request->query('fecha', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return response()->json(['turnos' => [], 'dia' => '', 'conflictos' => []]);
        }
        $uid = (int) $request->user()->id;
        $hasta = (string) $request->query('hasta', '');
        $hasta = preg_match('/^\d{4}-\d{2}-\d{2}$/', $hasta) && $hasta >= $fecha ? $hasta : null;

        return response()->json([
            'dia' => Fechas::conDia($fecha),
            'turnos' => array_map(fn ($t) => ['value' => $t, 'label' => CuadranteMensual::labelTurno($t)], $ausencias->turnosTrabajo($uid, $fecha)),
            'conflictos' => $ausencias->conflictos($this->cfg()['clave'], $uid, $fecha, $hasta),
        ]);
    }

    public function store(Request $request)
    {
        $rango = $this->cfg()['modo'] === 'rango';
        $data = $request->validate($rango ? [
            'fecha_inicio' => ['required', 'date_format:Y-m-d'],
            'fecha_fin' => ['required', 'date_format:Y-m-d'],
            'motivo' => [($this->cfg()['sinMotivo'] ?? false) ? 'nullable' : 'required', 'string', 'max:1000'],
        ] : [
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'string', 'max:40'],
            'motivo' => [$this->cfg()['motivoObligatorio'] ?? true ? 'required' : 'nullable', 'string', 'max:1000'],
        ], ['turno.required' => 'Indica un día y turno de trabajo válidos.']);

        try {
            $s = $this->crear($request->user(), $data);
        } catch (ErrorNegocio $e) {
            if ($e->solicitudId) {
                return redirect()->route($this->cfg()['ruta'].'.show', $e->solicitudId)->withErrors(['solicitud' => $e->getMessage()]);
            }

            return back()->withInput()->withErrors(['solicitud' => $e->getMessage()]);
        }

        return redirect()->route($this->cfg()['ruta'].'.show', $s->id)
            ->with('status', $s->estado === 'aprobada' ? $this->cfg()['creadaAprobada'] : $this->cfg()['creada']);
    }

    public function show(Request $request, int $id, Ausencias $ausencias)
    {
        $user = $request->user();
        $cfg = $this->cfg();
        $svc = $this->servicio();
        $s = $svc->find($id) ?? abort(404);
        if (! $svc->puedeVer($user, (int) $s->solicitante_id)) {
            return redirect()->route($cfg['ruta'].'.index')->withErrors(['solicitud' => 'No tienes permiso para ver esta solicitud.']);
        }
        $puedeAprobar = $svc->puedeAprobar($s, $user);
        $rango = $cfg['modo'] === 'rango';
        $excluir = [$cfg['excluir'] => $id];

        return view('ausencias.show', [
            's' => $s,
            'cfg' => $cfg,
            'agente' => Policia::find($s->solicitante_id),
            'puedeAprobar' => $puedeAprobar,
            'puedeCancelar' => $svc->puedeCancelar($s, $user),
            'puedeEditar' => method_exists($svc, 'puedeEditar') && $svc->puedeEditar($s, $user),
            'avisos' => $puedeAprobar
                ? $ausencias->conflictos($cfg['clave'], (int) $s->solicitante_id,
                    substr($rango ? $s->fecha_inicio : $s->fecha, 0, 10), $rango ? substr($s->fecha_fin, 0, 10) : null, $excluir)
                : [],
        ]);
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->servicio()->aprobar($request->user(), $id), $id, $this->cfg()['aprobada']);
    }

    public function rechazar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->accion(fn () => $this->servicio()->rechazar($request->user(), $id, $motivo), $id, 'Solicitud rechazada.');
    }

    public function cancelar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->accion(fn () => $this->servicio()->cancelar($request->user(), $id, $motivo), $id, 'Solicitud cancelada.', true);
    }

    protected function accion(callable $fn, int $id, string $ok, bool $alListado = false)
    {
        $ruta = $this->cfg()['ruta'];
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route("{$ruta}.show", $id)->withErrors(['solicitud' => $e->getMessage()]);
        }

        return $alListado
            ? redirect()->route("{$ruta}.index")->with('status', $ok)
            : redirect()->route("{$ruta}.show", $id)->with('status', $ok);
    }
}

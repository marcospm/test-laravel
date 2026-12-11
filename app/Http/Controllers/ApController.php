<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\ApService;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ApController extends Controller
{
    public function __construct(private ApService $ap) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $q = [
            'estado' => (string) $request->query('estado', 'all'),
            'desde' => (string) $request->query('desde', ''),
            'hasta' => (string) $request->query('hasta', ''),
            'texto' => trim((string) $request->query('texto', '')),
        ];

        $lista = DB::table(ApService::TABLA.' as s')
            ->leftJoin('policias as p', 'p.id', '=', 's.solicitante_id')
            ->select('s.*', 'p.numero_interno', 'p.nombre')
            ->when(! $user->isAdmin() && ! $user->isSupervisor(), fn ($w) => $w->where(fn ($w) => $w
                ->where('s.solicitante_id', $user->id)
                ->orWhere('p.depende_de_id', $user->id)))
            ->when($q['estado'] !== 'all' && isset(Ausencias::ESTADOS[$q['estado']]), fn ($w) => $w->where('s.estado', $q['estado']))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['desde']), fn ($w) => $w->where('s.fecha', '>=', $q['desde']))
            ->when(preg_match('/^\d{4}-\d{2}-\d{2}$/', $q['hasta']), fn ($w) => $w->where('s.fecha', '<=', $q['hasta']))
            ->when($q['texto'] !== '', fn ($w) => $w->where(fn ($w) => $w
                ->where('p.numero_interno', 'ilike', '%'.$q['texto'].'%')
                ->orWhere('p.nombre', 'ilike', '%'.$q['texto'].'%')
                ->orWhere('s.motivo', 'ilike', '%'.$q['texto'].'%')))
            ->orderByDesc('s.id')
            ->paginate(10)
            ->withQueryString();

        return view('ap.index', [
            'lista' => $lista,
            'q' => $q,
            'restantes' => $this->ap->diasRestantes($user, (int) substr(Fechas::hoy(), 0, 4)),
        ]);
    }

    public function create()
    {
        return view('ap.nueva', ['hoy' => Fechas::hoy()]);
    }

    /** Turnos de trabajo de ese día y avisos de conflicto (para el formulario). */
    public function turnos(Request $request, Ausencias $ausencias)
    {
        $fecha = (string) $request->query('fecha', '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            return response()->json(['turnos' => [], 'dia' => '', 'conflictos' => []]);
        }
        $uid = (int) $request->user()->id;

        return response()->json([
            'dia' => Fechas::conDia($fecha),
            'turnos' => array_map(fn ($t) => ['value' => $t, 'label' => CuadranteMensual::labelTurno($t)], $ausencias->turnosTrabajo($uid, $fecha)),
            'conflictos' => $ausencias->conflictos('ap', $uid, $fecha),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'turno' => ['required', 'string', 'max:40'],
            'motivo' => ['required', 'string', 'max:1000'],
        ], [
            'turno.required' => 'Indica un día y turno de trabajo válidos.',
        ]);

        try {
            $s = $this->ap->crear($request->user(), $data['fecha'], $data['turno'], $data['motivo']);
        } catch (ErrorNegocio $e) {
            if ($e->solicitudId) {
                return redirect()->route('ap.show', $e->solicitudId)->withErrors(['ap' => $e->getMessage()]);
            }

            return back()->withInput()->withErrors(['ap' => $e->getMessage()]);
        }

        return redirect()->route('ap.show', $s->id)->with('status', $s->estado === 'aprobada'
            ? 'Solicitud de AP creada y aprobada.'
            : 'Solicitud de AP creada.');
    }

    public function show(Request $request, int $id, Ausencias $ausencias)
    {
        $user = $request->user();
        $s = $this->ap->find($id) ?? abort(404);
        if (! $this->ap->puedeVer($user, (int) $s->solicitante_id)) {
            return redirect()->route('ap.index')->withErrors(['ap' => 'No tienes permiso para ver esta solicitud.']);
        }
        $puedeAprobar = $this->ap->puedeAprobar($s, $user);

        return view('ap.show', [
            's' => $s,
            'agente' => Policia::find($s->solicitante_id),
            'puedeAprobar' => $puedeAprobar,
            'puedeCancelar' => $this->ap->puedeCancelar($s, $user),
            'avisos' => $puedeAprobar
                ? $ausencias->conflictos('ap', (int) $s->solicitante_id, substr($s->fecha, 0, 10), null, ['apId' => $id])
                : [],
        ]);
    }

    public function aprobar(Request $request, int $id)
    {
        return $this->accion(fn () => $this->ap->aprobar($request->user(), $id), $id, 'AP aprobada y aplicada.');
    }

    public function rechazar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->accion(fn () => $this->ap->rechazar($request->user(), $id, $motivo), $id, 'Solicitud rechazada.');
    }

    public function cancelar(Request $request, int $id)
    {
        $motivo = (string) $request->input('motivo', '');

        return $this->accion(fn () => $this->ap->cancelar($request->user(), $id, $motivo), $id, 'Solicitud cancelada.', true);
    }

    private function accion(callable $fn, int $id, string $ok, bool $alListado = false)
    {
        try {
            $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('ap.show', $id)->withErrors(['ap' => $e->getMessage()]);
        }

        return $alListado
            ? redirect()->route('ap.index')->with('status', $ok)
            : redirect()->route('ap.show', $id)->with('status', $ok);
    }
}

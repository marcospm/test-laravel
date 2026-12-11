<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Services\TurnoExtraService;
use App\Services\TurnoMunicipalService;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Prioridad;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra: una sola pantalla para los de Sa Pobla (local-ID) y los de otros municipios (mun-ID).
 */
class TurnoExtraController extends Controller
{
    public function __construct(private TurnoExtraService $local, private TurnoMunicipalService $mun) {}

    private static function ref(string $ref): array
    {
        if (preg_match('/^(local|mun)-(\d+)$/', $ref, $m)) {
            return [$m[1], (int) $m[2]];
        }
        abort(404);
    }

    private static function nums(iterable $ids): array
    {
        $ids = collect($ids)->filter()->map(fn ($i) => (int) $i)->unique()->values();

        return $ids->isEmpty() ? [] : Policia::query()->whereIn('id', $ids)->pluck('numero_interno', 'id')->all();
    }

    /** Fila de listado común a los dos orígenes. */
    private function itemLocal(array $g, int $yo): array
    {
        $insc = $this->local->inscritos($g);

        return [
            'ref' => "local-{$g['rep']}", 'municipio' => 'Sa Pobla', 'fecha' => $g['fecha'], 'fechaFin' => $g['fecha'],
            'horario' => CuadranteMensual::labelTurno($g['turno']), 'motivo' => $g['motivo'], 'urgente' => $g['urgente'],
            'plazas' => $g['plazasTotales'], 'asignados' => $g['asignadas']->pluck('policia_asignado_id')->map(fn ($i) => (int) $i)->all(),
            'inscritos' => $insc->map(fn ($i) => (int) $i->policia->id)->all(), 'estado' => $g['estado'], 'limite' => $g['limite'],
            'yoInscrito' => $insc->contains(fn ($i) => (int) $i->policia->id === $yo),
            'yoAsignado' => $g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === $yo),
        ];
    }

    private function itemMun(object $t, Collection $insc, int $yo): array
    {
        return [
            'ref' => "mun-{$t->id}", 'municipio' => $t->municipio, 'fecha' => substr($t->fecha_inicio, 0, 10), 'fechaFin' => substr($t->fecha_fin, 0, 10),
            'horario' => "{$t->hora_inicio}–{$t->hora_fin}", 'motivo' => $t->detalle, 'urgente' => (bool) $t->urgente,
            'plazas' => $t->plazas === null ? null : (int) $t->plazas,
            'asignados' => $insc->where('estado', 'asignado')->pluck('policia_id')->map(fn ($i) => (int) $i)->all(),
            'inscritos' => $insc->where('estado', 'inscrito')->pluck('policia_id')->map(fn ($i) => (int) $i)->all(),
            'estado' => TurnoMunicipalService::estado($t, $insc), 'limite' => $t->inscripcion_hasta,
            'yoInscrito' => $insc->contains(fn ($i) => (int) $i->policia_id === $yo && $i->estado === 'inscrito'),
            'yoAsignado' => $insc->contains(fn ($i) => (int) $i->policia_id === $yo && $i->estado === 'asignado'),
        ];
    }

    public function index(Request $request)
    {
        $u = $request->user();
        $yo = (int) $u->id;
        $vista = in_array($request->query('vista'), ['abiertos', 'historial', 'mios'], true) ? $request->query('vista') : 'abiertos';
        $q = trim((string) $request->query('q', ''));
        $hoy = Fechas::hoy();
        $desde = $vista === 'abiertos' ? date('Y-m-d', strtotime("{$hoy} -1 day")) : date('Y-m-d', strtotime("{$hoy} -6 months"));

        $items = [];
        $vac = DB::table(TurnoExtraService::TABLA)->where('fecha', '>=', $desde)->orderBy('fecha')->orderBy('id')->get();
        foreach ($vac->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.$v->turno) as $filas) {
            $g = $this->local->grupoDe(substr($filas->first()->fecha, 0, 10), (string) $filas->first()->turno);
            $items[] = $this->itemLocal($g, $yo);
        }
        $turnos = DB::table(TurnoMunicipalService::T)->where('fecha_fin', '>=', $desde)->orderBy('fecha_inicio')->get();
        $insc = $turnos->isEmpty() ? collect() : DB::table(TurnoMunicipalService::I)->whereIn('turno_municipal_id', $turnos->pluck('id'))->get()->groupBy('turno_municipal_id');
        foreach ($turnos as $t) {
            $items[] = $this->itemMun($t, $insc[$t->id] ?? collect(), $yo);
        }

        $items = collect($items)->filter(fn ($it) => match ($vista) {
            'abiertos' => $it['estado'] === 'abierto' && $it['fechaFin'] >= $hoy,
            'historial' => $it['estado'] !== 'abierto' || $it['asignados'],
            'mios' => $it['yoInscrito'] || $it['yoAsignado'],
        });
        if ($q !== '') {
            $nq = mb_strtolower($q);
            $items = $items->filter(fn ($it) => str_contains(mb_strtolower($it['municipio'].' '.$it['motivo'].' '.$it['horario'].' '.Fechas::corta($it['fecha'])), $nq));
        }
        $items = $vista === 'abiertos' ? $items->sortBy(fn ($it) => $it['fecha'].$it['horario'])->values() : $items->sortByDesc(fn ($it) => $it['fecha'].$it['horario'])->values();

        return view('turnos-extra.index', [
            'items' => $items, 'vista' => $vista, 'q' => $q,
            'nums' => self::nums($items->flatMap(fn ($it) => $it['asignados'])),
            'puedeCrear' => $this->local->puedeGestionar($u), 'yo' => $yo,
        ]);
    }

    public function create(Request $request)
    {
        $u = $request->user();
        if (! $this->local->puedeGestionar($u)) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'No tienes permiso para crear turnos extra.']);
        }

        return view('turnos-extra.form', ['modo' => 'nuevo', 'd' => [], 'puedeMunicipal' => $this->mun->puedeCrear($u), 'origen' => 'local', 'ref' => null]);
    }

    private function datos(Request $request): array
    {
        return $request->validate([
            'municipio' => ['nullable', 'string', 'max:120'], 'modalidad' => ['required', 'in:turno12,rango'],
            'fecha' => ['required', 'date_format:Y-m-d'], 'fecha_fin' => ['nullable', 'date_format:Y-m-d'],
            'turno' => ['nullable', 'in:dia,noche'], 'hora_inicio' => ['nullable', 'date_format:H:i'], 'hora_fin' => ['nullable', 'date_format:H:i'],
            'plazas' => ['nullable', 'integer', 'min:1', 'max:50'], 'motivo' => ['required', 'string', 'max:500'],
            'inscripcion_hasta' => ['nullable', 'date'], 'urgente' => ['nullable'],
        ], [
            'modalidad.required' => 'Elige turno de 12 h o un rango de horas.', 'motivo.required' => 'Indica el motivo o detalle del turno extra.',
            'plazas.min' => 'Las plazas deben estar entre 1 y 50, o dejarse vacías (sin límite).', 'plazas.max' => 'Las plazas deben estar entre 1 y 50, o dejarse vacías (sin límite).',
        ]) + ['urgente' => $request->boolean('urgente')];
    }

    /** Datos del formulario en el formato del servicio municipal (turno 12 h → horas fijas). */
    private static function datosMunicipal(array $d): array
    {
        if ($d['modalidad'] === 'turno12') {
            if (! in_array($d['turno'] ?? null, ['dia', 'noche'], true)) {
                throw new ErrorNegocio('Elige día o noche.');
            }
            [$d['hora_inicio'], $d['hora_fin']] = $d['turno'] === 'dia' ? ['06:00', '18:00'] : ['18:00', '06:00'];
            $d['fecha_fin'] = $d['fecha'];
        }

        return ['municipio' => $d['municipio'], 'plazas' => $d['plazas'] ?? null, 'fecha_inicio' => $d['fecha'], 'fecha_fin' => $d['fecha_fin'] ?: $d['fecha'],
            'hora_inicio' => $d['hora_inicio'] ?? null, 'hora_fin' => $d['hora_fin'] ?? null, 'detalle' => $d['motivo'],
            'inscripcion_hasta' => $d['inscripcion_hasta'] ?? null, 'urgente' => $d['urgente']];
    }

    private static function esSaPobla(?string $m): bool
    {
        $m = mb_strtolower(trim((string) $m));

        return $m === '' || $m === 'sa pobla';
    }

    public function store(Request $request)
    {
        $d = $this->datos($request);
        $u = $request->user();
        if (self::esSaPobla($d['municipio'] ?? null)) {
            if (($d['fecha_fin'] ?? null) && $d['fecha_fin'] !== $d['fecha']) {
                throw new ErrorNegocio('En Sa Pobla el turno entra en el cuadrante y debe ser de un solo día. Para varios días usa otro municipio.');
            }
            $ref = 'local-'.$this->local->crear($u, $d);
        } else {
            $ref = 'mun-'.$this->mun->crear($u, self::datosMunicipal($d));
        }

        return redirect()->route('turnos-extra.show', $ref)->with('status', 'Turno extra publicado. Se ha avisado a la plantilla.');
    }

    public function show(Request $request, string $ref)
    {
        [$origen, $id] = self::ref($ref);
        $u = $request->user();
        $base = ['ref' => $ref, 'puedeAsignar' => $this->local->puedeAsignar($u), 'puedeEditar' => $origen === 'local' ? $this->local->puedeEliminar($u) : $this->mun->puedeCrear($u),
            'agentes' => Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
                ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values()];

        if ($origen === 'local') {
            $g = $this->local->grupo($id) ?? abort(404);
            $stats = Prioridad::stats((int) substr($g['fecha'], 0, 4));
            $empezado = Fechas::inicioTurno($g['fecha'], $g['turno']) <= new \DateTimeImmutable('now', Fechas::tz());
            $otros = $base['puedeAsignar'] ? DB::table(TurnoExtraService::TABLA)->whereNotNull('policia_asignado_id')->where('fecha', '>=', Fechas::hoy())
                ->whereNotIn('id', $g['asignadas']->pluck('id'))->orderBy('fecha')->limit(60)->get() : collect();

            return view('turnos-extra.show-local', $base + [
                'g' => $g, 'item' => $this->itemLocal($g, (int) $u->id), 'candidatos' => $this->local->candidatos($g, $stats), 'stats' => $stats,
                'miValidacion' => $this->local->validar($g['fecha'], $g['turno'], $u), 'empezado' => $empezado,
                'plazoAbierto' => TurnoExtraService::plazoAbierto($g['limite']), 'otrosAsignados' => $otros,
                'nums' => self::nums($g['asignadas']->pluck('policia_asignado_id')->merge($otros->pluck('policia_asignado_id'))->push($g['creadoPorId'])),
            ]);
        }

        $t = $this->mun->find($id) ?? abort(404);
        $insc = $this->mun->inscripciones($id);
        $stats = Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));

        return view('turnos-extra.show-mun', $base + [
            't' => $t, 'insc' => $insc, 'item' => $this->itemMun($t, $insc, (int) $u->id), 'candidatos' => $this->mun->candidatos($t, $insc, $stats), 'stats' => $stats,
            'mia' => $insc->firstWhere('policia_id', $u->id), 'estado' => TurnoMunicipalService::estado($t, $insc),
            'empezado' => new \DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) <= new \DateTimeImmutable('now', Fechas::tz()),
            'plazoAbierto' => TurnoExtraService::plazoAbierto($t->inscripcion_hasta),
            'nums' => self::nums($insc->pluck('policia_id')->push($t->creado_por_id)),
            'snapshot' => is_string($t->prioridad_snapshot) ? json_decode($t->prioridad_snapshot, true) : $t->prioridad_snapshot,
        ]);
    }

    public function edit(Request $request, string $ref)
    {
        [$origen, $id] = self::ref($ref);
        $u = $request->user();
        if ($origen === 'local') {
            if (! $this->local->puedeEliminar($u)) {
                return redirect()->route('turnos-extra.show', $ref)->withErrors(['permiso' => 'Solo el administrador o el supervisor pueden editar turnos extra.']);
            }
            $g = $this->local->grupo($id) ?? abort(404);
            $rango = preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', $g['turno'], $m);
            $d = ['municipio' => 'Sa Pobla', 'modalidad' => $rango ? 'rango' : 'turno12', 'fecha' => $g['fecha'], 'turno' => $rango ? null : $g['turno'],
                'hora_inicio' => $m[1] ?? null, 'hora_fin' => $m[2] ?? null, 'plazas' => $g['plazasTotales'], 'motivo' => $g['motivo'], 'urgente' => $g['urgente'], 'limite' => $g['limite']];
        } else {
            if (! $this->mun->puedeCrear($u)) {
                return redirect()->route('turnos-extra.show', $ref)->withErrors(['permiso' => 'Solo el administrador o el supervisor pueden editar turnos extra.']);
            }
            $t = $this->mun->find($id) ?? abort(404);
            $d = ['municipio' => $t->municipio, 'modalidad' => 'rango', 'fecha' => substr($t->fecha_inicio, 0, 10), 'fecha_fin' => substr($t->fecha_fin, 0, 10),
                'hora_inicio' => $t->hora_inicio, 'hora_fin' => $t->hora_fin, 'plazas' => $t->plazas, 'motivo' => $t->detalle, 'urgente' => (bool) $t->urgente, 'limite' => $t->inscripcion_hasta];
        }
        if (! empty($d['limite'])) {
            $d['inscripcion_hasta'] = (new \DateTimeImmutable($d['limite']))->setTimezone(Fechas::tz())->format('Y-m-d\TH:i');
        }

        return view('turnos-extra.form', ['modo' => 'editar', 'd' => $d, 'puedeMunicipal' => false, 'origen' => $origen, 'ref' => $ref]);
    }

    public function update(Request $request, string $ref)
    {
        [$origen, $id] = self::ref($ref);
        $d = $this->datos($request);
        if ($origen === 'local') {
            $ref = 'local-'.$this->local->actualizar($request->user(), $id, $d);
        } else {
            $this->mun->actualizar($request->user(), $id, self::datosMunicipal($d));
        }

        return redirect()->route('turnos-extra.show', $ref)->with('status', 'Turno extra actualizado.');
    }

    /** Acciones POST sobre una convocatoria; los errores de negocio vuelven al detalle. */
    public function accion(Request $request, string $ref, string $accion)
    {
        [$origen, $id] = self::ref($ref);
        $u = $request->user();
        $pid = (int) $request->input('policia_id');
        $acciones = $origen === 'local' ? [
            'apuntarse' => [fn () => $this->local->inscribirse($u, $id), 'Te has apuntado. Se asignará por prioridad entre los apuntados.'],
            'desapuntarse' => [fn () => $this->local->cancelarInscripcion($u, $id), 'Ya no estás apuntado a este turno.'],
            'asignar' => [fn () => $this->local->asignar($u, $id, $pid, $request->boolean('manual'), $request->boolean('forzar')), 'Plaza asignada.'],
            'desasignar' => [fn () => $this->local->desasignar($u, $this->plazaDe($id, (int) $request->input('vacante_id'))), 'Asignación anulada.'],
            'cubrir' => [fn () => $this->local->cubrir($u, $id), 'Turno extra marcado como cubierto.'],
            'intercambiar' => [fn () => $this->local->intercambiar($u, $this->plazaDe($id, (int) $request->input('vacante_id')), (int) $request->input('otra_id')), 'Intercambio realizado (Art. 13).'],
            'eliminar' => [fn () => $this->local->eliminar($u, $id), null],
        ] : [
            'apuntarse' => [fn () => $this->mun->inscribirse($u, $id), 'Te has apuntado. Se asignará por prioridad entre los apuntados.'],
            'desapuntarse' => [fn () => $this->mun->cancelarInscripcion($u, $id), 'Ya no estás apuntado a este turno.'],
            'asignar' => [fn () => $request->boolean('manual')
                ? $this->mun->asignarManual($u, $id, $pid, $request->boolean('forzar'))
                : $this->mun->asignar($u, $this->inscripcionDe($id, (int) $request->input('inscripcion_id'))), 'Plaza asignada.'],
            'desasignar' => [fn () => $this->mun->desasignar($u, $this->inscripcionDe($id, (int) $request->input('inscripcion_id'))), 'Asignación anulada.'],
            'rechazar' => [fn () => $this->mun->rechazar($u, $this->inscripcionDe($id, (int) $request->input('inscripcion_id'))), 'Inscripción rechazada.'],
            'cubrir' => [fn () => $this->mun->cubrir($u, $id), 'Turno extra marcado como cubierto.'],
            'cerrar' => [fn () => $this->mun->cerrar($u, $id), 'Convocatoria cerrada.'],
        ];
        [$fn, $ok] = $acciones[$accion] ?? abort(404);
        try {
            $r = $fn();
        } catch (ErrorNegocio $e) {
            return redirect()->route('turnos-extra.show', $ref)->withErrors(['turno' => $e->getMessage()])->withInput();
        }
        if ($accion === 'eliminar') {
            return redirect()->route('turnos-extra.index')->with('status', "Turno extra eliminado ({$r['eliminadas']} plaza(s); {$r['desasignados']} asignación(es) anulada(s)).");
        }
        // Tras desasignar, la plaza puede haberse borrado: volver por otra del mismo turno.
        if ($origen === 'local' && ! DB::table(TurnoExtraService::TABLA)->where('id', $id)->exists()) {
            $g = $this->local->grupoDe((string) $request->input('_fecha'), (string) $request->input('_turno'));
            if (! $g) {
                return redirect()->route('turnos-extra.index')->with('status', $ok);
            }
            $ref = "local-{$g['rep']}";
        }

        return redirect()->route('turnos-extra.show', $ref)->with('status', $ok);
    }

    /** La plaza tiene que ser de la misma convocatoria que la URL. */
    private function plazaDe(int $repId, int $vacanteId): int
    {
        $a = DB::table(TurnoExtraService::TABLA)->where('id', $repId)->first(['fecha', 'turno']);
        $b = DB::table(TurnoExtraService::TABLA)->where('id', $vacanteId)->first(['fecha', 'turno']);
        if (! $a || ! $b || $a->fecha !== $b->fecha || $a->turno !== $b->turno) {
            throw new ErrorNegocio('Plaza no encontrada en este turno extra.');
        }

        return $vacanteId;
    }

    /** La inscripción tiene que pertenecer a este turno (evita manipular otro desde la URL). */
    private function inscripcionDe(int $turnoId, int $inscripcionId): int
    {
        if (! DB::table(TurnoMunicipalService::I)->where('id', $inscripcionId)->where('turno_municipal_id', $turnoId)->exists()) {
            throw new ErrorNegocio('Inscripción no encontrada.');
        }

        return $inscripcionId;
    }

    /** Sugerencias de turnos extra para cubrir vacaciones aprobadas. */
    public function vacaciones(Request $request)
    {
        if (! $this->local->puedeGestionar($request->user())) {
            return redirect()->route('turnos-extra.index')->withErrors(['permiso' => 'No tienes permiso para crear turnos extra.']);
        }
        $desde = (string) $request->query('desde', Fechas::hoy());
        $hasta = (string) $request->query('hasta', date('Y-m-d', strtotime(Fechas::hoy().' +30 days')));
        try {
            $r = $this->local->sugerenciasVacaciones($desde, $hasta);
        } catch (ErrorNegocio $e) {
            $r = ['sugerencias' => [], 'sinIdentificar' => 0, 'error' => $e->getMessage()];
        }

        return view('turnos-extra.vacaciones', $r + ['desde' => $desde, 'hasta' => $hasta, 'hoy' => Fechas::hoy()]);
    }

    public function publicarVacacion(Request $request)
    {
        $d = $request->validate(['fecha' => ['required', 'date_format:Y-m-d'], 'turno' => ['required', 'in:dia,noche'], 'policia_id' => ['required', 'integer']]);
        $volver = redirect()->route('turnos-extra.vacaciones', $request->only('desde', 'hasta'));
        try {
            $this->local->publicarVacacion($request->user(), $d['fecha'], $d['turno'], (int) $d['policia_id']);
        } catch (ErrorNegocio $e) {
            return $volver->withErrors(['vac' => $e->getMessage()]);
        }

        return $volver->with('status', 'Turno extra publicado el '.Fechas::corta($d['fecha']).' ('.CuadranteMensual::labelTurno($d['turno']).').');
    }
}

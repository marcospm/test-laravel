<?php

namespace App\Http\Controllers;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Fechas;
use App\Support\Prioridad;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Rueda de prioridad de horas extra (prioridadExtra.js) y detalle de coberturas por agente. */
class PrioridadController extends Controller
{
    private static function anio(Request $r): int
    {
        $actual = (int) substr(Fechas::hoy(), 0, 4);
        $a = (int) $r->query('anio', $actual);

        return $a >= $actual - 5 && $a <= $actual + 1 ? $a : $actual;
    }

    public function index(Request $request, AppState $state)
    {
        $anio = self::anio($request);
        $cat = in_array($request->query('cat'), ['Policía', 'Oficial'], true) ? $request->query('cat') : 'all';
        $texto = trim((string) $request->query('q', ''));
        $stats = Prioridad::stats($anio);
        // Ranking completo (el número de prioridad no cambia al filtrar). Subinspector y la cuenta «admin» no entran en la rueda.
        $ranking = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->where(fn ($q) => $q->whereNull('categoria')->orWhere('categoria', '!=', 'Subinspector'))->get()
            ->sort(fn ($a, $b) => Prioridad::comparar($a, $b, $stats))->values();

        $r = (array) ($state->rules()['prioridadExtra'] ?? []);
        $minH = is_numeric($r['desbalanceMinHoras'] ?? null) ? max(0, (float) $r['desbalanceMinHoras']) : 6;
        $pct = (is_numeric($r['desbalancePctMedia'] ?? null) ? max(0, (float) $r['desbalancePctMedia']) : 35) / 100;
        $minP = is_numeric($r['desbalanceMinPersonasGrupo'] ?? null) ? max(0, (int) $r['desbalanceMinPersonasGrupo']) : 3;
        $desbalance = [];
        foreach ($ranking->groupBy(fn ($p) => $p->grupo ?? 'sin') as $grupo) {
            if ($grupo->count() < $minP) {
                continue;
            }
            $media = $grupo->avg(fn ($p) => $stats[(int) $p->id]['total'] ?? 0);
            if ($media <= 0) {
                continue;
            }
            foreach ($grupo as $p) {
                if (($stats[(int) $p->id]['total'] ?? 0) >= $media + max($minH, $media * $pct)) {
                    $desbalance[(int) $p->id] = true;
                }
            }
        }
        $filas = $ranking->map(fn ($p, $i) => ['p' => $p, 's' => $stats[(int) $p->id] ?? Prioridad::vacio(), 'prioridad' => $i + 1]);
        $conteo = ['all' => $ranking->count(), 'Policía' => $ranking->where('categoria', 'Policía')->count(), 'Oficial' => $ranking->where('categoria', 'Oficial')->count()];
        if ($cat !== 'all') {
            $filas = $filas->filter(fn ($f) => $f['p']->categoria === $cat);
        }
        if ($texto !== '') {
            $filas = $filas->filter(fn ($f) => str_contains(mb_strtolower("{$f['p']->numero_interno} {$f['p']->nombre} {$f['p']->username}"), mb_strtolower($texto)));
        }
        $u = $request->user();
        $pos = $ranking->search(fn ($p) => (int) $p->id === (int) $u->id);

        return view('prioridad.index', [
            'anio' => $anio, 'cat' => $cat, 'texto' => $texto, 'filas' => $filas->values(), 'desbalance' => $desbalance, 'conteo' => $conteo,
            'actual' => (int) substr(Fechas::hoy(), 0, 4), 'total' => $ranking->count(), 'todosCero' => $ranking->isNotEmpty() && $ranking->every(fn ($p) => ($stats[(int) $p->id]['total'] ?? 0) == 0),
            'fueraRueda' => strtolower((string) $u->username) === 'admin' ? 'cuenta admin' : ($u->categoria === 'Subinspector' ? 'categoría subinspector' : null),
            'pos' => $pos === false ? null : $pos + 1, 'mias' => $stats[(int) $u->id] ?? Prioridad::vacio(),
        ]);
    }

    public const TIPOS = ['all' => 'Todos', 'extra' => 'Turno extra (Sa Pobla)', 'municipal' => 'Otro municipio', 'prolongacion' => 'Prolongación', 'especifico' => 'Turno específico'];

    /** Detalle de coberturas de un agente (renderCoberturaAgente). */
    public function show(Request $request, int $id)
    {
        $p = Policia::find($id) ?? abort(404);
        $anio = self::anio($request);
        [$ini, $fin] = ["{$anio}-01-01", "{$anio}-12-31"];
        $CM = \App\Support\CuadranteMensual::class;
        $dur = fn (float $h) => \App\Services\ProlongacionService::duracion((int) round($h * 60));
        $filas = collect();
        foreach (DB::table('app_vacantes')->where('policia_asignado_id', $id)->whereBetween('fecha', [$ini, $fin])->get() as $v) {
            $h = Prioridad::horasExtraLocal($v->turno);
            $filas->push(['tipo' => 'extra', 'fecha' => substr($v->fecha, 0, 10), 'fechaFin' => substr($v->fecha, 0, 10), 'lugar' => 'Sa Pobla', 'horario' => $CM::labelTurno($v->turno), 'detalle' => (string) $v->motivo, 'cuenta' => true, 'duracion' => $dur($h), 'url' => route('turnos-extra.show', "local-{$v->id}")]);
        }
        if (Schema::hasTable('turnos_municipales_inscripciones')) {
            foreach (DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')->where('i.policia_id', $id)->where('i.estado', 'asignado')
                ->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $ini)->get(['t.*']) as $t) {
                $f0 = substr($t->fecha_inicio, 0, 10);
                $f1 = substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10);
                $filas->push(['tipo' => 'municipal', 'fecha' => $f0, 'fechaFin' => $f1, 'lugar' => $t->municipio ?: 'Otro municipio', 'horario' => ($t->hora_inicio ?: '—').'–'.($t->hora_fin ?: '—'),
                    'detalle' => implode(' · ', array_filter([$f0 === $f1 ? Fechas::corta($f0) : Fechas::corta($f0).' – '.Fechas::corta($f1), $t->detalle])), 'cuenta' => true, 'duracion' => $dur(Prioridad::horasMunicipal($t)), 'url' => route('turnos-extra.show', "mun-{$t->id}")]);
            }
        }
        $esp = Schema::hasTable('app_especialidades') ? DB::table('app_especialidades')->pluck('nombre', 'id') : collect();
        foreach (['app_solicitudes_prolongacion' => ['prolongacion', 'prolongacion.show'], 'app_solicitudes_turno_especifico' => ['especifico', 'turnos-especificos.show']] as $tabla => [$tipo, $ruta]) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            foreach (DB::table($tabla)->where('solicitante_id', $id)->where('estado', 'aprobada')->whereBetween('fecha', [$ini, $fin])->get() as $s) {
                $filas->push(['tipo' => $tipo, 'fecha' => substr($s->fecha, 0, 10), 'fechaFin' => substr($s->fecha, 0, 10),
                    'lugar' => $tipo === 'especifico' ? ($esp[$s->especialidad_id] ?? 'Específico') : 'Sa Pobla', 'horario' => isset($s->turno) && $s->turno ? $CM::labelTurno($s->turno) : '—',
                    'detalle' => (string) $s->motivo, 'cuenta' => $s->cuenta_para_prioridad !== false, 'duracion' => \App\Services\ProlongacionService::duracion((int) $s->minutos), 'url' => route($ruta, $s->id)]);
            }
        }
        $todas = $filas->sortBy([['fecha', 'desc'], ['tipo', 'asc']])->values();
        $fecha = fn ($v) => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $v) ? (string) $v : '';
        $q = ['tipo' => isset(self::TIPOS[$request->query('tipo')]) ? $request->query('tipo') : 'all', 'cuenta' => in_array($request->query('cuenta'), ['si', 'no'], true) ? $request->query('cuenta') : 'all',
            'desde' => $fecha($request->query('desde')), 'hasta' => $fecha($request->query('hasta')), 'texto' => trim((string) $request->query('texto', ''))];
        $filtradas = $todas->filter(function ($r) use ($q) {
            if ($q['tipo'] !== 'all' && $r['tipo'] !== $q['tipo']) {
                return false;
            }
            if (($q['cuenta'] === 'si' && ! $r['cuenta']) || ($q['cuenta'] === 'no' && $r['cuenta'])) {
                return false;
            }
            if (($q['desde'] && $r['fechaFin'] < $q['desde']) || ($q['hasta'] && $r['fecha'] > $q['hasta'])) {
                return false;
            }

            return $q['texto'] === '' || str_contains(mb_strtolower(implode(' ', [self::TIPOS[$r['tipo']], $r['lugar'], $r['horario'], $r['detalle'], $r['duracion'], $r['cuenta'] ? 'cuenta' : 'no cuenta'])), mb_strtolower($q['texto']));
        })->values();
        $pagina = max(1, (int) $request->query('page', 1));
        $paginas = max(1, (int) ceil($filtradas->count() / 10));
        $pagina = min($pagina, $paginas);

        return view('prioridad.show', ['p' => $p, 'anio' => $anio, 'actual' => (int) substr(Fechas::hoy(), 0, 4), 'q' => $q, 'filas' => $filtradas->slice(($pagina - 1) * 10, 10)->values(),
            'total' => $filtradas->count(), 'todas' => $todas->count(), 'pagina' => $pagina, 'paginas' => $paginas, 'st' => Prioridad::stats($anio)[$id] ?? Prioridad::vacio()]);
    }
}

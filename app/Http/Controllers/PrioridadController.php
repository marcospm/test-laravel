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
        $stats = Prioridad::stats($anio);
        // Subinspector y la cuenta técnica «admin» no entran en la rueda.
        $agentes = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->where(fn ($q) => $q->whereNull('categoria')->orWhere('categoria', '!=', 'Subinspector'))
            ->when($cat !== 'all', fn ($q) => $q->where('categoria', $cat))->get()
            ->sort(fn ($a, $b) => Prioridad::comparar($a, $b, $stats))->values();

        $r = (array) ($state->rules()['prioridadExtra'] ?? []);
        $minH = is_numeric($r['desbalanceMinHoras'] ?? null) ? max(0, (float) $r['desbalanceMinHoras']) : 6;
        $pct = (is_numeric($r['desbalancePctMedia'] ?? null) ? max(0, (float) $r['desbalancePctMedia']) : 35) / 100;
        $minP = is_numeric($r['desbalanceMinPersonasGrupo'] ?? null) ? max(0, (int) $r['desbalanceMinPersonasGrupo']) : 3;
        $desbalance = [];
        foreach ($agentes->groupBy(fn ($p) => $p->grupo ?? 'sin') as $grupo) {
            if ($grupo->count() < $minP) {
                continue;
            }
            $media = $grupo->avg(fn ($p) => $stats[(int) $p->id]['total'] ?? 0);
            foreach ($grupo as $p) {
                if (($stats[(int) $p->id]['total'] ?? 0) >= $media + max($minH, $media * $pct) && $media + max($minH, $media * $pct) > 0) {
                    $desbalance[(int) $p->id] = true;
                }
            }
        }

        return view('prioridad.index', compact('anio', 'cat', 'stats', 'agentes', 'desbalance') + ['actual' => (int) substr(Fechas::hoy(), 0, 4)]);
    }

    public function show(Request $request, int $id)
    {
        $p = Policia::find($id) ?? abort(404);
        $anio = self::anio($request);
        [$ini, $fin] = ["{$anio}-01-01", "{$anio}-12-31"];
        $filas = collect();
        foreach (DB::table('app_vacantes')->where('policia_asignado_id', $id)->whereBetween('fecha', [$ini, $fin])->get() as $v) {
            $filas->push(['tipo' => 'Turno extra Sa Pobla', 'fecha' => substr($v->fecha, 0, 10), 'detalle' => \App\Support\CuadranteMensual::labelTurno($v->turno).($v->motivo ? " · {$v->motivo}" : ''), 'horas' => Prioridad::horasExtraLocal($v->turno), 'cuenta' => true, 'url' => route('turnos-extra.show', "local-{$v->id}")]);
        }
        if (Schema::hasTable('turnos_municipales_inscripciones')) {
            foreach (DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')->where('i.policia_id', $id)->where('i.estado', 'asignado')
                ->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $ini)->get(['t.*']) as $t) {
                $filas->push(['tipo' => "Turno extra {$t->municipio}", 'fecha' => substr($t->fecha_inicio, 0, 10), 'detalle' => "{$t->hora_inicio}–{$t->hora_fin}".($t->detalle ? " · {$t->detalle}" : ''), 'horas' => Prioridad::horasMunicipal($t), 'cuenta' => true, 'url' => route('turnos-extra.show', "mun-{$t->id}")]);
            }
        }
        foreach (['app_solicitudes_prolongacion' => ['Prolongación', 'prolongacion.show'], 'app_solicitudes_turno_especifico' => ['Turno específico', null]] as $tabla => [$tipo, $ruta]) {
            if (! Schema::hasTable($tabla)) {
                continue;
            }
            foreach (DB::table($tabla)->where('solicitante_id', $id)->where('estado', 'aprobada')->whereBetween('fecha', [$ini, $fin])->get() as $s) {
                $filas->push(['tipo' => $tipo, 'fecha' => substr($s->fecha, 0, 10), 'detalle' => (string) $s->motivo, 'horas' => Prioridad::redondear($s->minutos / 60), 'cuenta' => $s->cuenta_para_prioridad !== false, 'url' => $ruta ? route($ruta, $s->id) : null]);
            }
        }

        return view('prioridad.show', ['p' => $p, 'anio' => $anio, 'filas' => $filas->sortByDesc('fecha')->values(), 'st' => Prioridad::stats($anio)[$id] ?? Prioridad::vacio()]);
    }
}

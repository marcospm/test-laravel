<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\CuadranteMensual;
use App\Support\Fechas;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reportes (reportes.js + renderTurnosExtraReporte, renderProlongacionReporte, renderReporte de específicos).
 * Cada reporte devuelve "partidas" seleccionables; el resumen agrupa por agente con sus líneas y horas.
 * Partida: [id, lugar, detalle, fecha, horario, horas, dias?, agentes => [pid...], extra?]
 */
class ReporteService
{
    public const TIPOS = [
        'turnos-extra' => ['Turnos extra', 'Extras locales y de otro municipio en estado Cubierto. Filtra por fechas y selecciona turnos.'],
        'prolongacion' => ['Prolongación de jornada', 'Prolongaciones aprobadas. Filtra por fechas y prioridad.'],
        'turnos-especificos' => ['Turnos específicos', 'Horas de especialidades (VIOGEN, etc.) aprobadas.'],
        'policia-tutor' => ['Policía tutor', 'Horas de policía tutor. Filtra por fechas, selecciona periodos y genera el resumen.'],
    ];

    private static function existe(string $t): bool
    {
        try {
            return Schema::hasTable($t);
        } catch (\Throwable) {
            return false;
        }
    }

    private static function bool(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 1 || $v === '1';
    }

    public static function etiqueta(?Policia $p, int $pid): string
    {
        if (! $p) {
            return "Agente {$pid}";
        }
        $num = $p->numero_interno ?: ($p->username ?: (string) $p->id);

        return $p->nombre ? "{$num} · {$p->nombre}" : (string) $num;
    }

    public function partidas(string $tipo, ?string $desde, ?string $hasta, array $f = []): array
    {
        if ($desde && $hasta && $hasta < $desde) {
            return [];
        }

        return match ($tipo) {
            'turnos-extra' => $this->turnosExtra($desde, $hasta),
            'prolongacion' => $this->prolongaciones($desde, $hasta, $f['prioridad'] ?? ''),
            'turnos-especificos' => $this->especificos($desde, $hasta),
            'policia-tutor' => $this->tutor($desde, $hasta),
            default => [],
        };
    }

    private function turnosExtra(?string $desde, ?string $hasta): array
    {
        $out = [];
        $q = DB::table('app_vacantes')->when($desde, fn ($q) => $q->where('fecha', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha', '<=', $hasta))->orderByDesc('fecha')->orderBy('id');
        foreach ($q->get()->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.$v->turno) as $k => $vs) {
            $pend = $vs->filter(fn ($v) => $v->policia_asignado_id === null && ! self::bool($v->cubierto_manual));
            $asig = $vs->pluck('policia_asignado_id')->filter()->map(fn ($x) => (int) $x)->values()->all();
            if (! $asig || ! ($pend->isEmpty() || $vs->contains(fn ($v) => self::bool($v->cubierto_manual)))) {
                continue;
            }
            [$fecha, $turno] = explode('|', $k, 2);
            $b = $vs->first();
            $motivo = TurnoExtraService::motivoVisible($b->motivo) ?: ($b->solicitud_ap_id ? 'AP' : ($b->solicitud_baja_id ? 'Baja' : ($b->solicitud_vacaciones_id ? 'Vacaciones' : '')));
            $plazas = $vs->contains(fn ($v) => self::bool($v->sin_limite_plazas)) ? null : $vs->count();
            $out[] = ['id' => 'L'.$b->id, 'lugar' => 'Sa Pobla', 'detalle' => trim('Local'.($motivo ? ' · '.$motivo : '')), 'fecha' => Fechas::corta($fecha), 'orden' => $fecha,
                'horario' => CuadranteMensual::labelTurno($turno), 'horas' => Prioridad::horasExtraLocal($turno), 'agentes' => $asig, 'plazas' => $plazas];
        }
        if (self::existe('turnos_municipales')) {
            $ts = DB::table('turnos_municipales')->when($desde, fn ($q) => $q->where('fecha_fin', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha_inicio', '<=', $hasta))->get();
            $insc = DB::table('turnos_municipales_inscripciones')->whereIn('turno_municipal_id', $ts->pluck('id')->all() ?: [0])->where('estado', 'asignado')->get()->groupBy('turno_municipal_id');
            foreach ($ts as $t) {
                $asig = collect($insc[$t->id] ?? [])->pluck('policia_id')->map(fn ($x) => (int) $x)->unique()->values()->all();
                $cub = $t->cubierto_en || ($t->plazas !== null && count($asig) >= (int) $t->plazas);
                if (! $asig || ! $cub) {
                    continue;
                }
                $d0 = substr($t->fecha_inicio, 0, 10);
                $d1 = substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10);
                $out[] = ['id' => 'M'.$t->id, 'lugar' => $t->municipio ?: '—', 'detalle' => trim('Otro municipio'.($t->detalle ? ' · '.$t->detalle : '')), 'orden' => $d0,
                    'fecha' => Fechas::corta($d0).($d1 !== $d0 ? ' – '.Fechas::corta($d1) : ''), 'horario' => ($t->hora_inicio ?: '—').'–'.($t->hora_fin ?: '—'),
                    'horas' => Prioridad::horasMunicipal($t), 'agentes' => $asig, 'plazas' => $t->plazas];
            }
        }
        usort($out, fn ($a, $b) => strcmp($b['orden'], $a['orden']));

        return $out;
    }

    private function prolongaciones(?string $desde, ?string $hasta, string $prioridad): array
    {
        if (! self::existe('app_solicitudes_prolongacion')) {
            return [];
        }
        $q = DB::table('app_solicitudes_prolongacion')->where('estado', 'aprobada')->when($desde, fn ($q) => $q->where('fecha', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha', '<=', $hasta))
            ->when($prioridad === 'si', fn ($q) => $q->where(fn ($w) => $w->where('cuenta_para_prioridad', true)->orWhereNull('cuenta_para_prioridad')))
            ->when($prioridad === 'no', fn ($q) => $q->where('cuenta_para_prioridad', false))->orderByDesc('fecha')->orderByDesc('id');

        return $q->get()->map(fn ($s) => ['id' => 'P'.$s->id, 'lugar' => 'Prolongación', 'detalle' => trim(($s->motivo ?: '').($s->cuenta_para_prioridad === false ? ' · No cuenta para prioridad' : ''), ' ·'),
            'fecha' => Fechas::corta($s->fecha), 'horario' => CuadranteMensual::labelTurno($s->turno), 'horas' => Prioridad::redondear(((int) $s->minutos) / 60), 'agentes' => [(int) $s->solicitante_id]])->all();
    }

    private function especificos(?string $desde, ?string $hasta): array
    {
        if (! self::existe('app_solicitudes_turno_especifico')) {
            return [];
        }
        $esp = DB::table('app_especialidades')->pluck('nombre', 'id');
        $q = DB::table('app_solicitudes_turno_especifico')->where('estado', 'aprobada')->when($desde, fn ($q) => $q->where('fecha', '>=', $desde))->when($hasta, fn ($q) => $q->where('fecha', '<=', $hasta))->orderByDesc('fecha')->orderByDesc('id');

        return $q->get()->map(fn ($s) => ['id' => 'E'.$s->id, 'lugar' => $esp[$s->especialidad_id] ?? 'Especialidad', 'detalle' => trim(($s->motivo ?: '').($s->cuenta_para_prioridad === false ? ' · No cuenta para prioridad' : ''), ' ·'),
            'fecha' => Fechas::corta($s->fecha), 'horario' => Prioridad::formatoHoras(((int) $s->minutos) / 60).' h', 'horas' => Prioridad::redondear(((int) $s->minutos) / 60), 'agentes' => [(int) $s->solicitante_id]])->all();
    }

    private function tutor(?string $desde, ?string $hasta): array
    {
        if (! self::existe('app_policia_tutor')) {
            return [];
        }
        $out = [];
        $q = DB::table('app_policia_tutor')->when($desde, fn ($q) => $q->where(fn ($w) => $w->where('fecha_fin', '>=', $desde)->orWhereNull('fecha_fin')))->when($hasta, fn ($q) => $q->where('fecha_inicio', '<=', $hasta))->orderByDesc('fecha_inicio');
        foreach ($q->get() as $t) {
            $a = max(substr($t->fecha_inicio, 0, 10), $desde ?: '0000-00-00');
            $fin = substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10);
            $b = min($fin, $hasta ?: '9999-12-31');
            if ($b < $a) {
                continue;
            }
            $dias = (int) (new DateTimeImmutable($a))->diff(new DateTimeImmutable($b))->days + 1;
            $hd = Prioridad::horasEntre($t->hora_inicio, $t->hora_fin);
            $ini = substr($t->fecha_inicio, 0, 10);
            $out[] = ['id' => 'T'.$t->id, 'lugar' => 'Policía tutor', 'detalle' => '', 'fecha' => Fechas::corta($ini).($fin !== $ini ? ' – '.Fechas::corta($fin) : ''),
                'horario' => ($t->hora_inicio ?: '—').'–'.($t->hora_fin ?: '—'), 'dias' => $dias, 'horas' => Prioridad::redondear($dias * $hd), 'agentes' => [(int) $t->policia_id]];
        }

        return $out;
    }

    /** Resumen por agente de las partidas seleccionadas (orden: más horas primero). */
    public function resumen(array $partidas): array
    {
        $pol = Policia::whereIn('id', collect($partidas)->pluck('agentes')->flatten()->unique()->all() ?: [0])->get()->keyBy('id');
        $map = [];
        $tot = 0.0;
        $n = 0;
        foreach ($partidas as $it) {
            foreach ($it['agentes'] as $pid) {
                $map[$pid] ??= ['label' => self::etiqueta($pol[$pid] ?? null, $pid), 'total' => 0, 'horas' => 0.0, 'dias' => 0, 'lineas' => []];
                $map[$pid]['total']++;
                $map[$pid]['horas'] = Prioridad::redondear($map[$pid]['horas'] + $it['horas']);
                $map[$pid]['dias'] += $it['dias'] ?? 0;
                $map[$pid]['lineas'][] = $it;
                $tot = Prioridad::redondear($tot + $it['horas']);
                $n++;
            }
        }
        $ag = array_values($map);
        usort($ag, fn ($a, $b) => [$b['horas'], $b['total'], $a['label']] <=> [$a['horas'], $a['total'], $b['label']]);

        return ['agentes' => $ag, 'totalHoras' => $tot, 'asignaciones' => $n, 'partidas' => count($partidas)];
    }

    /** Balance de servicios: horas por tipo y agente (en el mes, o en el año en curso). */
    public function balance(?string $mes, string $q = '', string $cat = 'all', ?int $anio = null): array
    {
        $anio ??= (int) substr(Fechas::hoy(), 0, 4);
        [$ini, $fin] = $mes ? ["{$mes}-01", date('Y-m-t', strtotime("{$mes}-01"))] : ["{$anio}-01-01", "{$anio}-12-31"];
        $stats = Prioridad::statsEntre($ini, $fin);
        $pol = Policia::where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))->where('activo', true)->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()->all();
        usort($pol, fn ($a, $b) => Prioridad::comparar($a, $b, $stats));
        $filas = [];
        foreach ($pol as $i => $p) {
            $filas[] = ['p' => $p, 's' => $stats[(int) $p->id] ?? Prioridad::vacio(), 'prioridad' => $i + 1];
        }
        if ($cat !== 'all') {
            $filas = array_values(array_filter($filas, fn ($r) => $r['p']->categoria === $cat));
        }
        if ($q !== '') {
            $filas = array_values(array_filter($filas, fn ($r) => str_contains(mb_strtolower("{$r['p']->numero_interno} {$r['p']->nombre} {$r['p']->username}"), mb_strtolower($q))));
        }

        return ['filas' => $filas, 'ini' => $ini, 'fin' => $fin];
    }
}

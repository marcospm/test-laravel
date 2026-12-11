<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Prioridad para horas extra (policiaPrioridadService.js, Art. 12): menos horas de cobertura en el año;
 * empate → mayor antigüedad; después, quien no está en prácticas; después, menor número.
 */
class Prioridad
{
    public static function redondear(float $h): float
    {
        return round($h * 10) / 10;
    }

    public static function formatoHoras(float $h): string
    {
        $v = self::redondear($h);

        return floor($v) == $v ? (string) (int) $v : str_replace('.', ',', (string) $v);
    }

    private static function minutosHm(?string $hm): ?int
    {
        return preg_match('/^(\d{1,2}):(\d{2})$/', trim((string) $hm), $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
    }

    public static function horasEntre(?string $ini, ?string $fin): float
    {
        $a = self::minutosHm($ini);
        $b = self::minutosHm($fin);
        if ($a === null || $b === null) {
            return 0;
        }
        $m = $b - $a;

        return self::redondear(($m <= 0 ? $m + 1440 : $m) / 60);
    }

    /** Día/noche = 12 h; rango extra@HH:MM-HH:MM = su duración. */
    public static function horasExtraLocal(?string $turno): float
    {
        if (preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) $turno, $m)) {
            return self::horasEntre($m[1], $m[2]) ?: 12;
        }

        return 12;
    }

    public static function horasMunicipal(object $t): float
    {
        $d0 = substr((string) $t->fecha_inicio, 0, 10);
        $d1 = substr((string) ($t->fecha_fin ?: $t->fecha_inicio), 0, 10);
        if ($d0 !== $d1 && $t->hora_inicio && $t->hora_fin) {
            $a = strtotime("{$d0} ".str_pad($t->hora_inicio, 5, '0', STR_PAD_LEFT));
            $b = strtotime("{$d1} ".str_pad($t->hora_fin, 5, '0', STR_PAD_LEFT));
            if ($a && $b && $b > $a) {
                return self::redondear(($b - $a) / 3600);
            }
        }

        return self::horasEntre($t->hora_inicio, $t->hora_fin);
    }

    private static function existe(string $tabla): bool
    {
        static $cache = [];
        try {
            return $cache[$tabla] ??= Schema::hasTable($tabla);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Horas de cobertura por agente en el año.
     *
     * @return array<int, array{extra: float, mun: float, prol: float, prolSin: float, esp: float, espSin: float, total: float}>
     */
    public static function stats(int $anio): array
    {
        return self::statsEntre("{$anio}-01-01", "{$anio}-12-31");
    }

    /** Igual que stats() pero para cualquier periodo (balance de servicios por mes). */
    public static function statsEntre(string $ini, string $fin): array
    {
        $out = [];
        $sumar = function (int $pid, string $k, float $h) use (&$out) {
            $out[$pid] ??= ['extra' => 0.0, 'mun' => 0.0, 'prol' => 0.0, 'prolSin' => 0.0, 'esp' => 0.0, 'espSin' => 0.0, 'total' => 0.0];
            $out[$pid][$k] += $h;
        };

        foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$ini, $fin])->get(['policia_asignado_id', 'turno']) as $v) {
            $sumar((int) $v->policia_asignado_id, 'extra', self::horasExtraLocal($v->turno));
        }
        if (self::existe('turnos_municipales_inscripciones')) {
            $rows = DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
                ->where('i.estado', 'asignado')->where('t.fecha_inicio', '<=', $fin)->where('t.fecha_fin', '>=', $ini)
                ->get(['i.policia_id', 't.fecha_inicio', 't.fecha_fin', 't.hora_inicio', 't.hora_fin']);
            foreach ($rows as $r) {
                $sumar((int) $r->policia_id, 'mun', self::horasMunicipal($r));
            }
        }
        foreach (['app_solicitudes_prolongacion' => 'prol', 'app_solicitudes_turno_especifico' => 'esp'] as $tabla => $k) {
            if (! self::existe($tabla)) {
                continue;
            }
            foreach (DB::table($tabla)->where('estado', 'aprobada')->whereBetween('fecha', [$ini, $fin])->get(['solicitante_id', 'minutos', 'cuenta_para_prioridad']) as $s) {
                $sumar((int) $s->solicitante_id, $s->cuenta_para_prioridad === false ? "{$k}Sin" : $k, self::redondear(((int) $s->minutos) / 60));
            }
        }
        foreach ($out as &$st) {
            foreach ($st as $k => $v) {
                $st[$k] = self::redondear($v);
            }
            $st['total'] = self::redondear($st['extra'] + $st['mun'] + $st['prol'] + $st['esp']);
        }

        return $out;
    }

    public static function vacio(): array
    {
        return ['extra' => 0.0, 'mun' => 0.0, 'prol' => 0.0, 'prolSin' => 0.0, 'esp' => 0.0, 'espSin' => 0.0, 'total' => 0.0];
    }

    private static function fechaAnt(object $p): ?string
    {
        $f = substr(trim((string) ($p->fecha_antiguedad ?? '')), 0, 10);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) ? $f : null;
    }

    private static function numero(object $p): int
    {
        $n = trim((string) ($p->numero_interno ?? ''));

        return ctype_digit($n) ? (int) $n : PHP_INT_MAX;
    }

    public static function comparar(object $a, object $b, array $stats): int
    {
        $ta = $stats[(int) $a->id]['total'] ?? 0;
        $tb = $stats[(int) $b->id]['total'] ?? 0;
        if ($ta != $tb) {
            return $ta <=> $tb;
        }
        $fa = self::fechaAnt($a);
        $fb = self::fechaAnt($b);
        if ($fa !== $fb) {
            if ($fa && $fb) {
                return $fa <=> $fb;
            }

            return $fa ? -1 : 1;
        }
        $pa = (bool) ($a->en_practicas ?? false);
        $pb = (bool) ($b->en_practicas ?? false);
        if ($pa !== $pb) {
            return $pa ? 1 : -1;
        }

        return self::numero($a) <=> self::numero($b);
    }

    /**
     * Por qué $este va detrás de $delante (o por qué va primero, si $delante es null).
     * Misma regla que comparar(): horas, antigüedad, prácticas y número.
     */
    public static function motivoFrenteA(?object $delante, object $este, array $stats, int $anio): string
    {
        $st = $stats[(int) $este->id] ?? self::vacio();
        $h = self::formatoHoras((float) ($st['total'] ?? 0));
        if (! $delante) {
            return "Va primero: {$h} h de cobertura en {$anio}, las menos entre los que se pueden asignar.";
        }
        $sd = $stats[(int) $delante->id] ?? self::vacio();
        $hd = self::formatoHoras((float) ($sd['total'] ?? 0));
        $num = $delante->numero_interno ?: $delante->id;
        if (($st['total'] ?? 0) != ($sd['total'] ?? 0)) {
            return "Detrás de Nº {$num} porque tiene más horas ({$h} h frente a {$hd} h).";
        }
        $fa = self::fechaAnt($este);
        $fb = self::fechaAnt($delante);
        if ($fa !== $fb) {
            $ea = $fa ? Fechas::corta($fa) : 'sin fecha';
            $eb = $fb ? Fechas::corta($fb) : 'sin fecha';

            return "Empata en horas con Nº {$num} ({$h} h) y va detrás por antigüedad ({$ea} frente a {$eb}).";
        }
        if ((bool) ($este->en_practicas ?? false) !== (bool) ($delante->en_practicas ?? false)) {
            return "Empata en horas y antigüedad con Nº {$num}; va detrás porque está en prácticas.";
        }

        return "Empata en horas, antigüedad y prácticas con Nº {$num}; va detrás por el número de agente.";
    }

    /**
     * Ranking congelado al cubrir (mismo formato JSON que la app anterior).
     *
     * @param  array<int, array{policia: object, ok: bool, motivo: ?string, estado: string}>  $participantes
     */
    public static function snapshot(int $anio, array $stats, array $participantes): array
    {
        $ranking = [];
        $asignados = [];
        foreach ($participantes as $x) {
            $p = $x['policia'];
            $st = $stats[(int) $p->id] ?? self::vacio();
            $ranking[] = [
                'policiaId' => (int) $p->id, 'numeroInterno' => $p->numero_interno, 'nombre' => $p->nombre ?: $p->username,
                'totalCoberturas' => $st['total'], 'extra' => $st['extra'], 'mun' => $st['mun'], 'prol' => $st['prol'], 'esp' => $st['esp'],
                'antiguedad' => self::fechaAnt($p), 'enPracticas' => (bool) $p->en_practicas,
                'elegible' => $x['ok'], 'motivoNoElegible' => $x['ok'] ? null : ($x['motivo'] ?: 'No elegible'), 'estado' => $x['estado'],
            ];
            if ($x['estado'] === 'asignado') {
                $asignados[] = ['policiaId' => (int) $p->id, 'numeroInterno' => $p->numero_interno, 'nombre' => $p->nombre ?: $p->username];
            }
        }
        usort($ranking, function ($a, $b) {
            if ($a['elegible'] !== $b['elegible']) {
                return $a['elegible'] ? -1 : 1;
            }
            $pa = (object) ['id' => $a['policiaId'], 'fecha_antiguedad' => $a['antiguedad'], 'en_practicas' => $a['enPracticas'], 'numero_interno' => $a['numeroInterno']];
            $pb = (object) ['id' => $b['policiaId'], 'fecha_antiguedad' => $b['antiguedad'], 'en_practicas' => $b['enPracticas'], 'numero_interno' => $b['numeroInterno']];

            return self::comparar($pa, $pb, [$a['policiaId'] => ['total' => $a['totalCoberturas']], $b['policiaId'] => ['total' => $b['totalCoberturas']]]);
        });

        return ['cerradoEn' => date(DATE_ATOM), 'anio' => $anio, 'asignados' => $asignados, 'ranking' => $ranking];
    }
}

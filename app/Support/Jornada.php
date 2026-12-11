<?php

namespace App\Support;

use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Jornada y descanso (jornadaService.js): bloque ≤ 16 h (Art. 1), bloques seguidos ≤ 16 h,
 * descanso ≥ 11 h entre jornadas y sin 24 h encadenadas (día + noche o noche → día).
 */
class Jornada
{
    private const MAX_JORNADA = 16 * 3600;

    private const MIN_DESCANSO = 11 * 3600;

    private const TOQUE = 2;

    /** Turnos de trabajo del agente ese día según el cuadrante. */
    public static function turnosTrabajo(int $pid, string $fecha): array
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $fecha)->where('d.tipo', 'trabajo')
            ->whereNotNull('d.turno')->where('d.turno', '!=', 'libre')->orderBy('d.id')->pluck('d.turno')->all();
    }

    /** [inicio, fin] reales del turno (la noche y algunos extra cruzan medianoche). */
    public static function intervalo(string $fecha, string $turno): array
    {
        $ini = Fechas::inicioTurno($fecha, $turno);
        $n = CuadranteMensual::normalizar($turno);
        if ($n === 'extra') {
            if (! preg_match('/^extra@\d{2}:\d{2}-(\d{2}:\d{2})$/', $turno, $m)) {
                throw new ErrorNegocio('Turno extra sin horas.');
            }
            $fin = new DateTimeImmutable(substr($fecha, 0, 10).' '.$m[1], Fechas::tz());
            if ($fin <= $ini) {
                $fin = $fin->modify('+1 day');
            }
        } elseif ($n === 'noche') {
            $fin = (new DateTimeImmutable(substr($fecha, 0, 10).' 06:00', Fechas::tz()))->modify('+1 day');
        } else {
            $fin = new DateTimeImmutable(substr($fecha, 0, 10).' 18:00', Fechas::tz());
        }

        return [$ini, $fin, $fecha, $turno];
    }

    private static function sumar(string $f, int $n): string
    {
        return (new DateTimeImmutable($f))->modify(($n >= 0 ? '+' : '')."{$n} day")->format('Y-m-d');
    }

    private static function hora(DateTimeImmutable $d): string
    {
        return $d->format('H:i');
    }

    private static function duracion(int $s): string
    {
        $min = intdiv(max(0, $s), 60);
        $h = intdiv($min, 60);
        $m = $min % 60;

        return $h <= 0 ? "{$m} min" : ($m === 0 ? "{$h} h" : "{$h} h {$m} min");
    }

    private static function describir(array $b): string
    {
        [$ini, $fin, $fecha, $turno] = $b;
        $label = CuadranteMensual::labelTurno($turno);
        if ($fin->format('Y-m-d') !== substr($fecha, 0, 10)) {
            return "{$label} (".self::hora($ini).' del '.Fechas::corta($fecha).' → '.self::hora($fin).' del '.Fechas::corta($fin->format('Y-m-d')).')';
        }

        return "{$label} del ".Fechas::corta($fecha);
    }

    /**
     * Valida la agenda de un agente en unas fechas con los turnos que devuelve $turnos($fecha).
     *
     * @param  callable(string): string[]  $turnos
     */
    public static function assertAgenda(string $quien, array $fechas, callable $turnos): void
    {
        sort($fechas);
        $bloques = [];
        foreach ($fechas as $f) {
            foreach ($turnos($f) as $t) {
                if ($t && $t !== 'libre') {
                    $bloques[] = self::intervalo($f, $t);
                }
            }
        }
        usort($bloques, fn ($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        $cadena = [];
        $cerrar = function () use (&$cadena, $quien) {
            if (count($cadena) >= 2) {
                $total = $cadena[count($cadena) - 1][1]->getTimestamp() - $cadena[0][0]->getTimestamp();
                if ($total > self::MAX_JORNADA + 1) {
                    throw new ErrorNegocio("Nº {$quien}: más de 16 h seguidas (".self::duracion($total).'): '.implode(' + ', array_map([self::class, 'describir'], $cadena)).'.');
                }
            }
            $cadena = [];
        };

        foreach ($bloques as $i => $cur) {
            $dur = $cur[1]->getTimestamp() - $cur[0]->getTimestamp();
            if ($dur > self::MAX_JORNADA + 1) {
                throw new ErrorNegocio("Nº {$quien}: la jornada no puede superar 16 h (Art. 1). ".CuadranteMensual::labelTurno($cur[3]).' del '.Fechas::corta($cur[2]).' dura '.self::duracion($dur).'.');
            }
            if ($i === 0) {
                $cadena = [$cur];

                continue;
            }
            $prev = $bloques[$i - 1];
            $solape = $prev[1]->getTimestamp() - $cur[0]->getTimestamp();
            if ($solape > self::TOQUE) {
                throw new ErrorNegocio("Nº {$quien}: solape entre ".self::describir($prev).' y '.self::describir($cur).'.');
            }
            if ($solape >= -self::TOQUE) {
                $cadena[] = $cur;
                $total = $cur[1]->getTimestamp() - $cadena[0][0]->getTimestamp();
                if ($total > self::MAX_JORNADA + 1) {
                    throw new ErrorNegocio("Nº {$quien}: más de 16 h seguidas (".self::duracion($total).'): '.implode(' + ', array_map([self::class, 'describir'], $cadena)).'.');
                }

                continue;
            }
            $cerrar();
            $descanso = $cur[0]->getTimestamp() - $prev[1]->getTimestamp();
            if ($descanso < self::MIN_DESCANSO - 1) {
                throw new ErrorNegocio("Nº {$quien}: descanso insuficiente (".self::duracion($descanso).'; mínimo 11 h). Tras '
                    .CuadranteMensual::labelTurno($prev[3]).' del '.Fechas::corta($prev[2]).' (hasta '.self::hora($prev[1]).') no cabe '
                    .CuadranteMensual::labelTurno($cur[3]).' del '.Fechas::corta($cur[2]).' (desde '.self::hora($cur[0]).').');
            }
            $cadena = [$cur];
        }
        $cerrar();

        // 24 h encadenadas: día + noche el mismo día, o noche → día siguiente (los extras no cuentan).
        foreach ($fechas as $f) {
            $norm = fn ($x) => array_map([CuadranteMensual::class, 'normalizar'], $turnos($x));
            $hoy = $norm($f);
            if (in_array('dia', $hoy, true) && in_array('noche', $hoy, true)) {
                throw new ErrorNegocio("Nº {$quien}: quedarían turnos de 24 horas el ".Fechas::corta($f).' (día 06:00–18:00 y noche 18:00–06:00 el mismo día civil).');
            }
            $manana = self::sumar($f, 1);
            if (in_array('noche', $hoy, true) && in_array('dia', $norm($manana), true)) {
                throw new ErrorNegocio("Nº {$quien}: el cambio encadenaría noche el ".Fechas::corta($f).' con día el '.Fechas::corta($manana).' (24 h seguidas).');
            }
            $ayer = self::sumar($f, -1);
            if (in_array('dia', $hoy, true) && in_array('noche', $norm($ayer), true)) {
                throw new ErrorNegocio("Nº {$quien}: el cambio encadenaría noche el ".Fechas::corta($ayer).' con día el '.Fechas::corta($f).' (24 h seguidas).');
            }
        }
    }

    /** Simula el cuadrante tras un intercambio (o cobertura) y valida a los dos agentes. */
    public static function assertTrasCambio(object $sol, object $dest, string $fSol, string $tSol, ?string $fDest, ?string $tDest, bool $cobertura = false): void
    {
        $overlay = [];
        $poner = function (int $pid, string $f, array $t) use (&$overlay) {
            $overlay["{$pid}|{$f}"] = array_values(array_filter($t, fn ($x) => $x && $x !== 'libre'));
        };
        if ($cobertura) {
            $poner((int) $sol->id, $fSol, []);
            $poner((int) $dest->id, $fSol, [$tSol]);
        } else {
            $poner((int) $sol->id, $fSol, []);
            $poner((int) $sol->id, $fDest, [$tDest]);
            $poner((int) $dest->id, $fDest, []);
            $poner((int) $dest->id, $fSol, [$tSol]);
        }
        foreach ([$sol, $dest] as $p) {
            $fechas = [self::sumar($fSol, -1), $fSol, self::sumar($fSol, 1)];
            if (! $cobertura) {
                array_push($fechas, self::sumar($fDest, -1), $fDest, self::sumar($fDest, 1));
            }
            $pid = (int) $p->id;
            self::assertAgenda((string) ($p->numero_interno ?: $p->id), array_values(array_unique($fechas)),
                fn ($f) => $overlay["{$pid}|{$f}"] ?? self::turnosTrabajo($pid, $f));
        }
    }

    /** Añadir un bloque (p. ej. turno extra) a la agenda del agente. */
    public static function assertAlAnadir(object $p, string $fecha, string $turno, string $contexto = 'la asignación'): void
    {
        $pid = (int) $p->id;
        $fechas = [self::sumar($fecha, -2), self::sumar($fecha, -1), $fecha, self::sumar($fecha, 1), self::sumar($fecha, 2)];
        try {
            self::assertAgenda((string) ($p->numero_interno ?: $p->id), $fechas,
                fn ($f) => $f === $fecha ? [...self::turnosTrabajo($pid, $f), $turno] : self::turnosTrabajo($pid, $f));
        } catch (ErrorNegocio $e) {
            $msg = preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage());
            $msg = str_replace('el cambio encadenaría', "{$contexto} encadenaría", $msg);
            throw new ErrorNegocio('Nº '.($p->numero_interno ?: $p->id).': '.$msg);
        }
    }
}

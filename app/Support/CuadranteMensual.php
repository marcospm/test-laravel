<?php

namespace App\Support;

/**
 * Construye la vista mensual del cuadrante (plantel y "mi cuadrante").
 *
 * Traducción a PHP de buildVistaMensual / celdaMensualFromDias de la app original
 * (js/services/cuadranteService.js). Es PHP puro: recibe filas ya leídas de la BD.
 *
 * Pendiente de fases siguientes: vacantes de turnos extra,
 * marca de servicio extraordinario (D*) y excepción de ajustes manuales.
 * La alerta de menos de 3 policías se calcula en CuadranteRepository.
 */
class CuadranteMensual
{
    public const MESES = [
        1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio',
        'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    private const INICIALES = ['L', 'M', 'X', 'J', 'V', 'S', 'D'];

    /**
     * @param  array<int, array{policia_id:int|string, numero_interno:?string, cuadrante_id:int|string, fecha_inicio:?string, fecha_fin:?string, grupo_id:int|string|null, fecha:string, tipo:string, turno:?string}>  $dias
     * @param  array<int, array{policia_id:int|string, fecha_inicio:string, fecha_fin:string, tipo:string}>  $ausencias  bajas/vacaciones aprobadas
     * @param  array<int, array{policia_id:int|string, numero_interno:?string, nombre:?string}>  $caps  subinspectores sin grupo
     * @param  array<string, int>  $ordenMiembro  clave "grupo:policia" => posición
     */
    public static function build(int $year, int $month, string $hoy, array $dias, array $ausencias = [], array $caps = [], array $ordenMiembro = []): array
    {
        $month = max(1, min(12, $month));
        $nDays = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $mesInicio = sprintf('%04d-%02d-01', $year, $month);
        $mesFin = sprintf('%04d-%02d-%02d', $year, $month, $nDays);
        $esMesActual = substr($hoy, 0, 7) === substr($mesInicio, 0, 7);

        $columnas = [];
        for ($day = 1; $day <= $nDays; $day++) {
            $fecha = sprintf('%04d-%02d-%02d', $year, $month, $day);
            $dow = (int) date('N', strtotime($fecha));
            $columnas[] = [
                'day' => $day,
                'fecha' => $fecha,
                'inicial' => self::INICIALES[$dow - 1],
                'isSabado' => $dow === 6,
                'isDomingo' => $dow === 7,
                'isHoy' => $esMesActual && $fecha === $hoy,
            ];
        }

        $porPolicia = [];
        foreach ($dias as $dia) {
            $f = substr((string) $dia['fecha'], 0, 10);
            if ($f < $mesInicio || $f > $mesFin) {
                continue;
            }
            $pid = (int) $dia['policia_id'];
            $gid = $dia['grupo_id'] === null || $dia['grupo_id'] === '' ? null : (int) $dia['grupo_id'];
            if (! isset($porPolicia[$pid])) {
                $porPolicia[$pid] = [
                    'policiaId' => $pid,
                    'numeroInterno' => (string) ($dia['numero_interno'] ?? ''),
                    'cuadranteId' => (int) $dia['cuadrante_id'],
                    'cuadranteFin' => (string) ($dia['fecha_fin'] ?? ''),
                    'grupoId' => $gid,
                    'dias' => [],
                ];
            } elseif ((int) $dia['cuadrante_id'] !== $porPolicia[$pid]['cuadranteId']) {
                // Si un agente tiene varios cuadrantes, se queda el que cubre el mes y acaba más tarde.
                $fin = (string) ($dia['fecha_fin'] ?? '');
                $ini = (string) ($dia['fecha_inicio'] ?? '');
                $nuevoCubre = $ini !== '' && $fin !== '' && $ini <= $mesFin && $fin >= $mesInicio;
                if ($nuevoCubre && $fin > $porPolicia[$pid]['cuadranteFin']) {
                    $porPolicia[$pid]['cuadranteId'] = (int) $dia['cuadrante_id'];
                    $porPolicia[$pid]['cuadranteFin'] = $fin;
                    $porPolicia[$pid]['grupoId'] = $gid;
                }
            }
            $porPolicia[$pid]['dias'][(int) substr($f, 8, 2)][] = $dia;
        }

        $filas = array_values($porPolicia);
        usort($filas, function ($a, $b) use ($ordenMiembro) {
            $ga = $a['grupoId'] ?? 9999;
            $gb = $b['grupoId'] ?? 9999;
            if ($ga !== $gb) {
                return $ga <=> $gb;
            }
            $oa = $ordenMiembro["{$ga}:{$a['policiaId']}"] ?? 999;
            $ob = $ordenMiembro["{$gb}:{$b['policiaId']}"] ?? 999;
            if ($oa !== $ob) {
                return $oa <=> $ob;
            }

            return strnatcmp($a['numeroInterno'], $b['numeroInterno']);
        });

        $mapaAusencias = self::mapaAusencias($ausencias, $mesInicio, $mesFin);

        foreach ($filas as &$fila) {
            $celdas = [];
            for ($day = 1; $day <= $nDays; $day++) {
                $celda = isset($fila['dias'][$day]) ? self::celda($fila['dias'][$day]) : null;
                // Baja / vacaciones aprobadas prevalecen sobre turnos y libres, pero no sobre AP ni compensación.
                $aus = $mapaAusencias[$fila['policiaId']][$day] ?? null;
                if ($aus && ! in_array($celda['clase'] ?? '', ['celda-ap', 'celda-compensacion'], true)) {
                    $celda = $aus === 'vacaciones'
                        ? ['codigo' => 'V', 'clase' => 'celda-vacaciones', 'title' => 'Vacaciones']
                        : ['codigo' => 'B', 'clase' => 'celda-baja', 'title' => 'Baja'];
                }
                $celdas[$day] = $celda;
            }
            $fila['celdas'] = $celdas;
            unset($fila['dias'], $fila['cuadranteFin']);
        }
        unset($fila);

        $presentes = array_flip(array_column($filas, 'policiaId'));
        $capsFiltrados = array_values(array_filter($caps, fn ($c) => ! isset($presentes[(int) $c['policia_id']])));
        usort($capsFiltrados, fn ($a, $b) => strnatcmp((string) $a['numero_interno'], (string) $b['numero_interno']));

        $prev = $month === 1 ? [$year - 1, 12] : [$year, $month - 1];
        $next = $month === 12 ? [$year + 1, 1] : [$year, $month + 1];

        return [
            'year' => $year,
            'month' => $month,
            'mes' => sprintf('%04d-%02d', $year, $month),
            'monthLabel' => mb_strtoupper(self::MESES[$month]).' '.$year,
            'daysInMonth' => $nDays,
            'prevMonth' => sprintf('%04d-%02d', ...$prev),
            'nextMonth' => sprintf('%04d-%02d', ...$next),
            'columnas' => $columnas,
            'filas' => $filas,
            'caps' => $capsFiltrados,
        ];
    }

    /** Prioridad: compensación > AP > baja > vacaciones > turnos > libre. */
    public static function celda(array $dias): array
    {
        if (! $dias) {
            return ['codigo' => '—', 'clase' => 'celda-vacia', 'title' => ''];
        }

        $especiales = [
            'compensacion' => ['DC', 'celda-compensacion', 'Compensación'],
            'ap' => ['AP', 'celda-ap', 'Asuntos personales'],
            'baja' => ['B', 'celda-baja', 'Baja'],
            'vacaciones' => ['V', 'celda-vacaciones', 'Vacaciones'],
        ];
        foreach ($especiales as $tipo => [$codigo, $clase, $label]) {
            foreach ($dias as $dia) {
                if ($dia['tipo'] === $tipo) {
                    $extra = $dia['turno'] ? ' ('.self::labelTurno($dia['turno']).')' : '';

                    return ['codigo' => $codigo, 'clase' => $clase, 'title' => $label.$extra];
                }
            }
        }

        $turnos = [];
        foreach ($dias as $dia) {
            if ($dia['tipo'] === 'trabajo' && $dia['turno']) {
                $turnos[] = $dia['turno'];
            }
        }

        if (! $turnos) {
            $dia = $dias[0];
            if ($dia['tipo'] === 'libre') {
                return ['codigo' => 'L', 'clase' => 'celda-libre', 'title' => 'Libre'];
            }

            return self::celdaTurno($dia['turno'] ?? null);
        }

        usort($turnos, fn ($a, $b) => self::ordenDia($a) <=> self::ordenDia($b));

        if (count($turnos) === 1) {
            return self::celdaTurno($turnos[0]);
        }

        $hayExtra = false;
        $hayBase = false;
        $partes = [];
        foreach ($turnos as $t) {
            $n = self::normalizar($t);
            $hayExtra = $hayExtra || $n === 'extra';
            $hayBase = $hayBase || in_array($n, ['dia', 'noche'], true);
            $partes[] = [
                'codigo' => self::codigo($t),
                'clase' => match ($n) {
                    'dia' => 'celda-parte-dia',
                    'noche' => 'celda-parte-noche',
                    'extra' => 'celda-parte-extra',
                    default => 'celda-parte-otro',
                },
                'turno' => $t,
            ];
        }

        return [
            'codigo' => implode('+', array_column($partes, 'codigo')),
            'partes' => $partes,
            'clase' => ($hayExtra && ! $hayBase) ? 'celda-extra' : 'celda-combo',
            'title' => implode(' + ', array_map(fn ($t) => self::labelTurno($t), $turnos)),
        ];
    }

    private static function celdaTurno(?string $turno): array
    {
        if (! $turno) {
            return ['codigo' => '—', 'clase' => 'celda-vacia', 'title' => 'Trabajo'];
        }
        $n = self::normalizar($turno);
        $clase = match ($n) {
            'extra' => 'celda-extra',
            'dia' => 'celda-dia celda-manana',
            default => 'celda-'.$n,
        };

        return ['codigo' => self::codigo($turno), 'clase' => $clase, 'title' => self::labelTurno($turno)];
    }

    /** Color de fondo de cada mitad para celdas con dos turnos (D+N, D+E…). */
    public static function estiloCombo(array $celda): string
    {
        if (count($celda['partes'] ?? []) < 2) {
            return '';
        }
        $color = function (array $p) {
            $c = $p['clase'];

            return match (true) {
                str_contains($c, 'extra') => 'var(--cuad-extra-bg)',
                str_contains($c, 'noche') => 'var(--cuad-noche-bg)',
                str_contains($c, 'dia') => 'var(--cuad-manana-bg)',
                default => 'var(--cuad-vacia-bg)',
            };
        };
        $c1 = $color($celda['partes'][0]);
        $c2 = $color($celda['partes'][1]);

        return "background: linear-gradient(135deg, {$c1} 0%, {$c1} calc(50% - 0.7px), #475569 calc(50% - 0.7px), #475569 calc(50% + 0.7px), {$c2} calc(50% + 0.7px), {$c2} 100%);";
    }

    public static function normalizar(?string $turno): ?string
    {
        if ($turno === 'manana' || $turno === 'tarde') {
            return 'dia';
        }
        if ($turno === 'extra' || str_starts_with((string) $turno, 'extra@')) {
            return 'extra';
        }

        return $turno;
    }

    public static function codigo(?string $turno): string
    {
        return match (self::normalizar($turno)) {
            'dia' => 'D',
            'noche' => 'N',
            'libre' => 'L',
            'extra' => 'E',
            default => '',
        };
    }

    public static function labelTurno(?string $turno): string
    {
        return match (self::normalizar($turno)) {
            'dia' => 'Día (06:00–18:00)',
            'noche' => 'Noche (18:00–06:00)',
            'libre' => 'Día libre',
            'extra' => preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) $turno, $m)
                ? "Extra ({$m[1]}–{$m[2]})"
                : 'Turno extra',
            default => (string) $turno,
        };
    }

    private static function ordenDia(string $turno): int
    {
        return match (self::normalizar($turno)) {
            'dia' => 6 * 60,
            'noche' => 18 * 60,
            'extra' => preg_match('/^extra@(\d{2}):(\d{2})-/', $turno, $m) ? ((int) $m[1] * 60 + (int) $m[2]) : 19 * 60,
            'libre' => -1,
            default => 99 * 60,
        };
    }

    /** @return array<int, array<int, string>> policía => día => baja|vacaciones (vacaciones gana) */
    private static function mapaAusencias(array $ausencias, string $mesInicio, string $mesFin): array
    {
        $out = [];
        foreach ($ausencias as $a) {
            $ini = substr((string) $a['fecha_inicio'], 0, 10);
            $fin = substr((string) $a['fecha_fin'], 0, 10);
            if ($fin < $mesInicio || $ini > $mesFin) {
                continue;
            }
            $desde = max($ini, $mesInicio);
            $hasta = min($fin, $mesFin);
            $pid = (int) $a['policia_id'];
            $hastaDia = (int) substr($hasta, 8, 2);
            for ($day = (int) substr($desde, 8, 2); $day <= $hastaDia; $day++) {
                if ($a['tipo'] === 'vacaciones' || ! isset($out[$pid][$day])) {
                    $out[$pid][$day] = $a['tipo'];
                }
            }
        }

        return $out;
    }
}

<?php

namespace App\Support;

use DateTimeImmutable;
use DateTimeZone;

class Fechas
{
    private const DIAS = ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'];

    public static function tz(): DateTimeZone
    {
        return new DateTimeZone(config('cuadrante.timezone', 'Europe/Madrid'));
    }

    public static function hoy(): string
    {
        return (new DateTimeImmutable('now', self::tz()))->format('Y-m-d');
    }

    /** 04/03/2027 */
    public static function corta(?string $iso): string
    {
        if (! $iso) {
            return '';
        }
        $t = strtotime(substr($iso, 0, 10));

        return $t ? date('d/m/Y', $t) : (string) $iso;
    }

    /** jueves 04/03/2027 */
    public static function conDia(?string $iso): string
    {
        if (! $iso) {
            return '';
        }
        $t = strtotime(substr($iso, 0, 10));

        return $t ? self::DIAS[(int) date('w', $t)].' '.date('d/m/Y', $t) : (string) $iso;
    }

    /** 0 = domingo … 6 = sábado */
    public static function diaSemana(string $iso): int
    {
        return (int) date('w', strtotime(substr($iso, 0, 10)));
    }

    /** Inicio real del turno (día 06:00, noche 18:00, extra@HH:MM-HH:MM) en hora local. */
    public static function inicioTurno(string $fecha, ?string $turno): DateTimeImmutable
    {
        $n = CuadranteMensual::normalizar($turno);
        if ($n === 'extra') {
            if (! preg_match('/^extra@(\d{2}:\d{2})-/', (string) $turno, $m)) {
                throw new ErrorNegocio('Turno extra sin hora de inicio.');
            }
            $hora = $m[1];
        } else {
            $hora = $n === 'noche' ? '18:00' : '06:00';
        }

        return new DateTimeImmutable(substr($fecha, 0, 10).' '.$hora, self::tz());
    }

    public static function fechaHora(DateTimeImmutable $d): string
    {
        return $d->format('d/m/Y, H:i:s');
    }
}

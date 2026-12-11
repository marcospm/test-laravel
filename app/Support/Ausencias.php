<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Reglas comunes a AP, bajas, vacaciones y compensación
 * (conflictosService.js, coberturaService.js, jornadaService.js de la app original).
 */
class Ausencias
{
    public const ACTIVOS = ['pendiente_aprobacion', 'aprobada'];

    public const ESTADOS = [
        'pendiente_aprobacion' => ['Pendiente de aprobación', 'badge-warning'],
        'aprobada' => ['Aprobada', 'badge-success'],
        'rechazada' => ['Rechazada', 'badge-danger'],
        'cancelada' => ['Cancelada', 'badge-secondary'],
    ];

    public function __construct(private Reglas $reglas) {}

    /** Turnos de trabajo (dia/noche/extra@…) que tiene el agente ese día en el cuadrante. */
    public function turnosTrabajo(int $policiaId, string $fecha): array
    {
        return DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $policiaId)
            ->where('d.fecha', $fecha)
            ->where('d.tipo', 'trabajo')
            ->whereNotNull('d.turno')
            ->orderBy('d.id')
            ->pluck('d.turno')
            ->unique()
            ->values()
            ->all();
    }

    /** Turno del cuadrante que coincide con el pedido (normalizado), o null. */
    public function turnoTrabajo(int $policiaId, string $fecha, string $turno): ?string
    {
        $want = CuadranteMensual::normalizar($turno);
        foreach ($this->turnosTrabajo($policiaId, $fecha) as $t) {
            if (CuadranteMensual::normalizar($t) === $want) {
                return $t;
            }
        }

        return null;
    }

    /** Agentes activos con turno de trabajo efectivo en fecha + turno. */
    public function agentesEnTurno(string $fecha, string $turno, array $excluir = []): array
    {
        $want = CuadranteMensual::normalizar($turno);
        if (! $want || $want === 'libre') {
            return [];
        }
        $rows = DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.fecha', $fecha)
            ->where('d.tipo', 'trabajo')
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->where(fn ($q) => $q->whereNull('p.activo')->orWhere('p.activo', true))
            ->get(['c.policia_id', 'd.turno']);

        $ids = [];
        foreach ($rows as $r) {
            if (CuadranteMensual::normalizar($r->turno) === $want && ! in_array((int) $r->policia_id, $excluir, true)) {
                $ids[(int) $r->policia_id] = true;
            }
        }

        return array_keys($ids);
    }

    /**
     * Conflictos de planificación (getConflictosSolicitud).
     *
     * @param  'ap'|'compensacion'|'baja'|'vacaciones'  $tipo
     * @param  array{apId?:int, bajaId?:int, vacacionesId?:int, compensacionId?:int}  $excluir
     */
    public function conflictos(string $tipo, int $pid, string $inicio, ?string $fin = null, array $excluir = []): array
    {
        $fin ??= $inicio;
        $activas = fn (string $tabla, ?int $idExcluir) => DB::table($tabla)
            ->where('solicitante_id', $pid)
            ->whereIn('estado', self::ACTIVOS)
            ->when($idExcluir, fn ($q) => $q->where('id', '!=', $idExcluir));

        $ap = $activas('app_solicitudes_ap', $excluir['apId'] ?? null)->whereBetween('fecha', [$inicio, $fin])->exists();
        $comp = $activas('app_solicitudes_compensacion', $excluir['compensacionId'] ?? null)->whereBetween('fecha', [$inicio, $fin])->exists();
        $baja = $activas('app_solicitudes_baja', $excluir['bajaId'] ?? null)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio)->exists();
        $vac = $activas('app_solicitudes_vacaciones', $excluir['vacacionesId'] ?? null)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $inicio)->exists();

        $out = [];
        if (in_array($tipo, ['ap', 'compensacion'], true)) {
            $f = Fechas::corta($inicio);
            if ($ap) {
                $out[] = "Ya tienes un AP activo o pendiente el {$f}.";
            }
            if ($baja) {
                $out[] = "Ya tienes una baja activa/pediente el {$f}.";
            }
            if ($vac) {
                $out[] = "Ya tienes vacaciones activas/pendientes el {$f}.";
            }
            if ($comp) {
                $out[] = "Ya tienes un día de compensación activo o pendiente el {$f}.";
            }
        } else {
            if ($ap) {
                $out[] = 'Ya tienes AP activa/pendiente entre '.Fechas::corta($inicio).' y '.Fechas::corta($fin).'.';
            }
            if ($baja) {
                $out[] = 'Ya tienes baja activa/pendiente en esas fechas.';
            }
            if ($vac) {
                $out[] = 'Ya tienes vacaciones activas/pendientes en esas fechas.';
            }
            if ($comp) {
                $out[] = 'Ya tienes un día de compensación activo o pendiente en esas fechas.';
            }
        }

        return $out;
    }

    public function assertSinConflictos(string $tipo, int $pid, string $inicio, ?string $fin = null, array $excluir = []): void
    {
        $c = $this->conflictos($tipo, $pid, $inicio, $fin, $excluir);
        if ($c) {
            throw new ErrorNegocio('Conflicto de planificación: '.implode(' ', $c));
        }
    }

    public function assertFueraSantAntoni(string $inicio, ?string $fin, string $etiqueta): void
    {
        $sa = $this->reglas->santAntoni();
        $fin ??= $inicio;
        if ($sa['inicio'] && $sa['fin'] && $inicio <= $sa['fin'] && $fin >= $sa['inicio']) {
            throw new ErrorNegocio("No se pueden solicitar ni disfrutar {$etiqueta} durante Sant Antoni ({$sa['inicio']} – {$sa['fin']}).");
        }
    }

    /** Antelación mínima y máxima en horas respecto al inicio real del turno. */
    public function assertAntelacionVentana(string $fecha, string $turno, int $minHoras, ?int $maxHoras, string $etiqueta): void
    {
        $inicio = Fechas::inicioTurno($fecha, $turno);
        $ahora = new \DateTimeImmutable('now', Fechas::tz());
        if ($inicio < $ahora->modify("+{$minHoras} hours")) {
            throw new ErrorNegocio("El {$etiqueta} debe solicitarse con al menos {$minHoras} horas de antelación (inicio del turno: ".Fechas::fechaHora($inicio).').');
        }
        if ($maxHoras !== null && $inicio > $ahora->modify("+{$maxHoras} hours")) {
            throw new ErrorNegocio("El {$etiqueta} no puede solicitarse con más de ".round($maxHoras / 24)." días de antelación (máximo {$maxHoras} horas).");
        }
    }

    /** Siguiente id libre: como nextId() de la app original, sin chocar con filas ya creadas. */
    public function siguienteId(string $tabla, string $coleccion): int
    {
        $max = (int) DB::table($tabla)->max('id');

        return max($max + 1, $this->reglas->nextId($coleccion));
    }
}

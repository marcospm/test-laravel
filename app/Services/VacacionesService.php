<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Vacaciones. Mismas reglas que js/services/vacacionesService.js:
 * periodo dentro del año (máx. 62 días), cuenta servicios de trabajo, cupo anual de días,
 * máximo por grupo (Art. 16) y que el grupo no se quede sin nadie de servicio.
 * Mejora: al aprobar se respeta el máximo de la plantilla el mismo día (Art. 17).
 */
class VacacionesService extends AusenciaService
{
    protected function exigeAprobacionAjena(): bool
    {
        return true;
    }

    public const TABLA = 'app_solicitudes_vacaciones';

    public const KIND = 'vacaciones';

    public const COLECCION = 'solicitudesVacaciones';

    /** @return string[] fechas Y-m-d entre $ini y $fin, ambas incluidas */
    public static function dias(string $ini, string $fin): array
    {
        $out = [];
        foreach (new DatePeriod(new DateTimeImmutable($ini), new DateInterval('P1D'), (new DateTimeImmutable($fin))->modify('+1 day')) as $d) {
            $out[] = $d->format('Y-m-d');
        }

        return $out;
    }

    /** Valida el periodo: fechas, mismo año, máximo 62 días. */
    public function resolverPeriodo(string $ini, string $fin): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini)) {
            throw new ErrorNegocio('Indica el primer día de vacaciones.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            $fin = $ini;
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior al inicio.');
        }
        if (substr($ini, 0, 4) !== substr($fin, 0, 4)) {
            throw new ErrorNegocio('El periodo de vacaciones tiene que estar dentro del mismo año.');
        }
        if (count(self::dias($ini, $fin)) > 62) {
            throw new ErrorNegocio('El periodo no puede superar 62 días.');
        }

        return ['inicio' => $ini, 'fin' => $fin, 'anio' => (int) substr($ini, 0, 4), 'mes' => (int) substr($ini, 5, 2)];
    }

    /** Días del cuadrante del agente en el rango, agrupados por fecha. */
    private function diasCuadrante(int $pid, string $ini, string $fin): array
    {
        $out = [];
        $rows = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->whereBetween('d.fecha', [$ini, $fin])->orderBy('d.id')->get(['d.fecha', 'd.tipo', 'd.turno']);
        foreach ($rows as $r) {
            $out[substr($r->fecha, 0, 10)][] = $r;
        }

        return $out;
    }

    private static function turnosTrabajo(array $dias): array
    {
        return array_values(array_filter($dias, fn ($d) => $d->tipo === 'trabajo' && $d->turno && $d->turno !== 'libre'));
    }

    /** Servicios de trabajo del periodo. Los libres del ciclo no cuentan; un hueco sin cuadrante es error. */
    public function contarServicios(int $pid, string $ini, string $fin): int
    {
        $cuadrante = $this->diasCuadrante($pid, $ini, $fin);
        $servicios = 0;
        foreach (self::dias($ini, $fin) as $f) {
            $dias = $cuadrante[$f] ?? [];
            if ($t = self::turnosTrabajo($dias)) {
                $servicios += count($t);

                continue;
            }
            $libre = (bool) array_filter($dias, fn ($d) => $d->tipo === 'libre' || $d->turno === 'libre');
            if (! $libre) {
                throw new ErrorNegocio('No tienes cuadrante el '.Fechas::corta($f).'.');
            }
        }
        if (! $servicios) {
            throw new ErrorNegocio('El periodo no incluye ningún servicio de trabajo.');
        }

        return $servicios;
    }

    /** Resumen del periodo para el formulario (una línea por día). */
    public function describirPeriodo(int $pid, string $ini, string $fin): array
    {
        try {
            $p = $this->resolverPeriodo($ini, $fin);
        } catch (ErrorNegocio $e) {
            return ['ok' => false, 'lineas' => [], 'mensaje' => $e->getMessage(), 'servicios' => 0];
        }
        $cuadrante = $this->diasCuadrante($pid, $p['inicio'], $p['fin']);
        $lineas = [];
        $servicios = 0;
        $hueco = false;
        foreach (self::dias($p['inicio'], $p['fin']) as $f) {
            $dias = $cuadrante[$f] ?? [];
            if ($t = self::turnosTrabajo($dias)) {
                $servicios += count($t);
                $lineas[] = Fechas::conDia($f).': '.implode(', ', array_map(fn ($d) => CuadranteMensual::labelTurno($d->turno), $t));
            } elseif (array_filter($dias, fn ($d) => $d->tipo === 'libre' || $d->turno === 'libre')) {
                $lineas[] = Fechas::conDia($f).': libre del ciclo (no consume vacaciones)';
            } else {
                $hueco = true;
                $lineas[] = Fechas::conDia($f).': sin cuadrante';
            }
        }
        $ok = $servicios > 0 && ! $hueco;

        return [
            'ok' => $ok,
            'lineas' => $lineas,
            'servicios' => $servicios,
            'mensaje' => $ok
                ? "{$servicios} servicio".($servicios === 1 ? '' : 's').' de vacaciones en el periodo.'
                : ($servicios ? 'Hay días del periodo sin cuadrante.' : 'El periodo no incluye ningún servicio de trabajo.'),
        ];
    }

    /** Días de vacaciones del año: cuota propia > cuota anual (app_cuotas) > configuración. */
    public function maxDiasAnuales(Policia $p, int $anio): int
    {
        $r = $this->reglas->vacaciones($p);
        if ($r['cuotaPropia']) {
            return max(0, $r['diasVacacionesDefecto']);
        }
        $cuota = DB::table('app_cuotas')->where('policia_id', $p->id)->where('anio', $anio)->value('dias_vacaciones');

        return $cuota !== null ? max(0, (int) $cuota) : $r['diasVacacionesDefecto'];
    }

    public function diasUsados(int $pid, int $anio, ?int $excluirId = null): int
    {
        $rows = DB::table(self::TABLA)->where('solicitante_id', $pid)->where('anio', $anio)
            ->whereIn('estado', Ausencias::ACTIVOS)
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))
            ->get(['dias_bloque', 'fecha_inicio', 'fecha_fin']);

        return (int) $rows->sum(fn ($s) => (int) $s->dias_bloque ?: count(self::dias(substr($s->fecha_inicio, 0, 10), substr($s->fecha_fin, 0, 10))));
    }

    public function diasRestantes(Policia $p, int $anio): int
    {
        return max(0, $this->maxDiasAnuales($p, $anio) - $this->diasUsados((int) $p->id, $anio));
    }

    private function assertCuotaDias(Policia $p, int $anio, int $dias, ?int $excluirId = null): void
    {
        $max = $this->maxDiasAnuales($p, $anio);
        $usados = $this->diasUsados((int) $p->id, $anio, $excluirId);
        if ($usados + $dias > $max) {
            throw new ErrorNegocio("No te quedan días de vacaciones suficientes para {$anio} (quedan ".max(0, $max - $usados)." de {$max}; solicitas {$dias}).");
        }
    }

    /** Agentes con vacaciones activas (pendientes o aprobadas) que cubren la fecha. */
    private function ocupantes(string $fecha, ?int $excluirId = null, bool $soloAprobadas = false): array
    {
        return DB::table(self::TABLA)
            ->whereIn('estado', $soloAprobadas ? ['aprobada'] : Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))
            ->distinct()->pluck('solicitante_id')->map(fn ($v) => (int) $v)->all();
    }

    /** ¿Ese agente podría estar de servicio ese día? (tiene turno y ninguna ausencia que lo impida) */
    private function disponible(int $pid, string $f): bool
    {
        $dias = $this->diasCuadrante($pid, $f, $f)[$f] ?? [];
        if (! self::turnosTrabajo($dias)) {
            return false;
        }
        if (array_filter($dias, fn ($d) => in_array($d->tipo, ['ap', 'baja', 'compensacion'], true))) {
            return false;
        }
        $activa = fn (string $t) => DB::table($t)->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS);

        return ! ($activa('app_solicitudes_ap')->where('fecha', $f)->exists()
            || $activa('app_solicitudes_compensacion')->where('fecha', $f)->exists()
            || $activa('app_solicitudes_baja')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists());
    }

    /** Art. 16 (máximo por grupo) y que el grupo no se quede sin nadie de servicio. */
    private function assertCuposGrupo(Policia $sol, string $ini, string $fin, ?int $excluirId = null): void
    {
        if ($sol->grupo === null) {
            return;
        }
        $maxGrupo = $this->reglas->vacaciones()['maxPersonasPorGrupo'];
        $miembros = Policia::query()->where('grupo', $sol->grupo)
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
        $cuadrante = $this->diasCuadrante((int) $sol->id, $ini, $fin);

        foreach (self::dias($ini, $fin) as $f) {
            if (! self::turnosTrabajo($cuadrante[$f] ?? [])) {
                continue;
            }
            $ocupantes = array_unique([...$this->ocupantes($f, $excluirId), (int) $sol->id]);
            $delGrupo = count(array_intersect($ocupantes, $miembros));
            if ($delGrupo > $maxGrupo) {
                throw new ErrorNegocio("En el grupo {$sol->grupo} ya hay {$maxGrupo} agentes de vacaciones el ".Fechas::corta($f).'.');
            }
            $queda = false;
            foreach (array_diff($miembros, $ocupantes) as $m) {
                if ($this->disponible($m, $f)) {
                    $queda = true;
                    break;
                }
            }
            if (! $queda) {
                throw new ErrorNegocio("El ".Fechas::corta($f)." el grupo {$sol->grupo} se quedaría sin ningún miembro de servicio.");
            }
        }
    }

    /** Mejora: Art. 17, máximo de la plantilla de vacaciones el mismo día (cuenta las ya aprobadas). */
    private function assertMaxPlantilla(Policia $sol, string $ini, string $fin, ?int $excluirId): void
    {
        $max = $this->reglas->vacaciones()['maxPersonasPlantilla'];
        $cuadrante = $this->diasCuadrante((int) $sol->id, $ini, $fin);
        foreach (self::dias($ini, $fin) as $f) {
            if (! self::turnosTrabajo($cuadrante[$f] ?? [])) {
                continue;
            }
            $aprobados = array_diff($this->ocupantes($f, $excluirId, true), [(int) $sol->id]);
            if (count($aprobados) >= $max) {
                throw new ErrorNegocio("El ".Fechas::corta($f)." ya hay {$max} agentes de la plantilla con vacaciones aprobadas (Art. 17).");
            }
        }
    }

    private function assertSinSolapes(int $pid, string $ini, string $fin, ?int $excluirId = null): void
    {
        $solapa = DB::table(self::TABLA)->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))->exists();
        if ($solapa) {
            throw new ErrorNegocio('Ya tienes vacaciones que solapan con esas fechas.');
        }
    }

    /** Posición del agente por antigüedad entre quienes piden el mismo periodo exacto. */
    public function prioridad(object $s): ?array
    {
        $ids = DB::table(self::TABLA)->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', $s->fecha_inicio)->where('fecha_fin', $s->fecha_fin)->pluck('solicitante_id')->unique();
        $ranking = Policia::query()->whereIn('id', $ids)->get()->sort(function ($a, $b) {
            $rank = fn ($p) => preg_match('/^\d{4}-\d{2}-\d{2}/', (string) $p->fecha_antiguedad)
                ? substr($p->fecha_antiguedad, 0, 10)
                : '9999-12-31#'.str_pad((string) (is_numeric($p->numero_interno) ? (int) $p->numero_interno : PHP_INT_MAX), 20, '0', STR_PAD_LEFT);
            $num = fn ($p) => is_numeric($p->numero_interno) ? (int) $p->numero_interno : PHP_INT_MAX;

            return [$rank($a), $num($a)] <=> [$rank($b), $num($b)];
        })->values();
        $pos = $ranking->search(fn ($p) => (int) $p->id === (int) $s->solicitante_id);
        if ($pos === false) {
            return null;
        }
        $max = $this->reglas->vacaciones()['maxPersonasPlantilla'];

        return ['rank' => $pos + 1, 'total' => $ranking->count(), 'max' => $max, 'entra' => $pos < $max];
    }

    public function crear(Policia $user, string $ini, string $fin): object
    {
        $p = $this->resolverPeriodo($ini, $fin);
        $servicios = $this->contarServicios((int) $user->id, $p['inicio'], $p['fin']);
        if ($p['inicio'] < Fechas::hoy()) {
            throw new ErrorNegocio('No puedes solicitar vacaciones para fechas pasadas.');
        }
        $this->ausencias->assertFueraSantAntoni($p['inicio'], $p['fin'], 'vacaciones');
        $this->assertCuotaDias($user, $p['anio'], $servicios);
        $this->assertCuposGrupo($user, $p['inicio'], $p['fin']);
        $this->assertSinSolapes((int) $user->id, $p['inicio'], $p['fin']);
        $this->ausencias->assertSinConflictos('vacaciones', (int) $user->id, $p['inicio'], $p['fin']);

        $id = $this->insertar($user, [
            'anio' => $p['anio'], 'mes' => $p['mes'], 'decena' => null,
            'fecha_inicio' => $p['inicio'], 'fecha_fin' => $p['fin'], 'dias_bloque' => $servicios,
        ]);
        $s = $this->find($id);
        $num = $user->numero_interno ?: $user->username;
        $dias = "{$servicios} día".($servicios === 1 ? '' : 's');
        $this->avisarPendiente(
            $user,
            $id,
            "Nº {$num} solicita vacaciones ".$this->rango($s)." ({$dias}).",
            implode("\n", [
                '⏳ Nueva solicitud de vacaciones pendiente',
                "Agente: Nº {$num}",
                '📅 '.$this->rango($s)." ({$dias})",
                '➡️ Cuadrante → Solicitudes / Vacaciones',
            ]),
            'vacaciones',
        );

        return $s;
    }

    public function aprobar(Policia $user, int $id): object
    {
        $s = $this->cargarPendiente($id, $user, 'aprobar');
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha_inicio || ! $s->fecha_fin || ! $s->anio) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $ini = substr($s->fecha_inicio, 0, 10);
        $fin = substr($s->fecha_fin, 0, 10);
        $servicios = $this->contarServicios((int) $sol->id, $ini, $fin);
        $this->ausencias->assertFueraSantAntoni($ini, $fin, 'vacaciones');
        $this->assertCuotaDias($sol, (int) $s->anio, $servicios, $id);
        $this->assertCuposGrupo($sol, $ini, $fin, $id);
        $this->assertMaxPlantilla($sol, $ini, $fin, $id);

        // Días reales del periodo (por si el cuadrante cambió) y aprobación en la misma transacción.
        ComoUsuario::run($user, function () use ($id, $servicios) {
            DB::table(self::TABLA)->where('id', $id)->update(['dias_bloque' => $servicios]);
            DB::select('select public.app_resolver_ausencia(?, ?, ?, ?) as r', [self::KIND, $id, 'aprobar', null]);
        });

        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'success', 'Tus vacaciones '.$this->textoPeriodo($s).' han sido aprobadas.', "/vacaciones/{$id}", 'vacaciones');
        if ((int) $user->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram($sol, "✅ Tus vacaciones han sido aprobadas\n📅 ".$this->rango($s)."\n➡️ Cuadrante → Solicitudes / Vacaciones", 'vacaciones');
        }

        return $s;
    }

    public function rechazar(Policia $user, int $id, string $motivo): object
    {
        $this->cargarPendiente($id, $user, 'rechazar');
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $this->resolver($user, $id, 'rechazar', $motivo);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu solicitud de vacaciones '.$this->textoPeriodo($s).' ha sido rechazada. Motivo: '.trim((string) $s->motivo_rechazo), "/vacaciones/{$id}", 'vacaciones');
        $this->avisos->telegram(Policia::find($s->solicitante_id), "❌ Tu solicitud de vacaciones ha sido rechazada\n📅 ".$this->rango($s)
            ."\nMotivo rechazo: ".trim((string) $s->motivo_rechazo)."\n➡️ Cuadrante → Solicitudes / Vacaciones", 'vacaciones');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->cargarCancelable($id, $user, $motivo);
        $estabaAprobada = $s->estado === 'aprobada';
        $porSolicitante = (int) $s->solicitante_id === (int) $user->id;
        $this->resolver($user, $id, 'cancelar', $motivo);
        if ($estabaAprobada) {
            try {
                ComoUsuario::autorizado($user, function () use ($id) {
                    DB::table('app_vacantes')->where('solicitud_vacaciones_id', $id)->whereNull('policia_asignado_id')->delete();
                    DB::table('app_vacantes')->where('solicitud_vacaciones_id', $id)->update(['solicitud_vacaciones_id' => null]);
                });
            } catch (ErrorNegocio $e) {
                Log::warning('Vacaciones canceladas, pero no se pudieron quitar sus vacantes', ['vacaciones' => $id, 'error' => $e->getMessage()]);
            }
            // Las coberturas creadas desde «Ausencias por cubrir» no llevan solicitud_vacaciones_id: se buscan por agente.
            $dias = [];
            for ($f = substr($s->fecha_inicio, 0, 10); $f <= substr($s->fecha_fin, 0, 10); $f = date('Y-m-d', strtotime($f.' +1 day'))) {
                $dias[] = [$f, 'dia'];
                $dias[] = [$f, 'noche'];
            }
            app(TurnoExtraService::class)->retirarCoberturas($user, 'vacaciones', (int) $s->solicitante_id, $dias);
        }
        $s = $this->find($id);
        $sol = Policia::find($s->solicitante_id);
        $motivoTxt = 'Motivo cancelación: '.trim((string) $s->motivo_cancelacion);
        if ($porSolicitante) {
            $this->avisos->telegramVarios($this->avisos->aprobadores((int) $s->solicitante_id), implode("\n", [
                '🚫 Vacaciones canceladas por el agente', 'Agente: Nº '.($sol?->numero_interno ?: $sol?->username),
                '📅 '.$this->rango($s), $motivoTxt, '➡️ Cuadrante → Solicitudes / Vacaciones',
            ]), 'vacaciones');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu solicitud de vacaciones '.$this->textoPeriodo($s).' ha sido cancelada: '.$s->motivo_cancelacion, "/vacaciones/{$id}", 'vacaciones');
            $this->avisos->telegram($sol, "🚫 Tu solicitud de vacaciones ha sido cancelada\n📅 ".$this->rango($s)."\n{$motivoTxt}\n➡️ Cuadrante → Solicitudes / Vacaciones", 'vacaciones');
        }

        return $s;
    }

    /** Solo admin y solo solicitudes no aprobadas. */
    public function puedeEditar(object $s, Policia $user): bool
    {
        return $user->isAdmin() && $s->estado !== 'aprobada';
    }

    public function editar(Policia $user, int $id, string $ini, string $fin, string $motivo = ''): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $user)) {
            throw new ErrorNegocio('Solo se pueden editar solicitudes de vacaciones no aprobadas.');
        }
        $sol = Policia::find($s->solicitante_id) ?? throw new ErrorNegocio('Solicitante no encontrado.');
        $p = $this->resolverPeriodo($ini, $fin);
        $servicios = $this->contarServicios((int) $sol->id, $p['inicio'], $p['fin']);
        $this->ausencias->assertFueraSantAntoni($p['inicio'], $p['fin'], 'vacaciones');
        $this->assertCuposGrupo($sol, $p['inicio'], $p['fin'], $id);
        $this->assertSinSolapes((int) $sol->id, $p['inicio'], $p['fin'], $id);
        $this->assertCuotaDias($sol, $p['anio'], $servicios, $id);
        ComoUsuario::run($user, fn () => DB::table(self::TABLA)->where('id', $id)->update([
            'anio' => $p['anio'], 'mes' => $p['mes'], 'decena' => null,
            'fecha_inicio' => $p['inicio'], 'fecha_fin' => $p['fin'], 'dias_bloque' => $servicios,
        ]));

        return $this->find($id);
    }

    public function eliminar(Policia $user, int $id): void
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $user)) {
            throw new ErrorNegocio('Solo se pueden eliminar solicitudes de vacaciones no aprobadas.');
        }
        $borradas = ComoUsuario::run($user, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', '!=', 'aprobada')->delete());
        if (! $borradas) {
            throw new ErrorNegocio('No se ha podido eliminar la solicitud.');
        }
    }

    private function rango(object $s): string
    {
        $a = substr($s->fecha_inicio, 0, 10);
        $b = substr($s->fecha_fin, 0, 10);

        return $a === $b ? Fechas::corta($a) : Fechas::corta($a).' – '.Fechas::corta($b);
    }

    private function textoPeriodo(object $s): string
    {
        $a = substr($s->fecha_inicio, 0, 10);
        $b = substr($s->fecha_fin, 0, 10);

        return $a === $b ? 'del '.Fechas::corta($a) : 'del '.Fechas::corta($a).' al '.Fechas::corta($b);
    }
}

<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/** Días de compensación. Mismas reglas que js/services/compensacionService.js. */
class CompensacionService extends AusenciaService
{
    protected function exigeAprobacionAjena(): bool
    {
        return true;
    }

    public const TABLA = 'app_solicitudes_compensacion';

    public const KIND = 'compensacion';

    public const COLECCION = 'solicitudesCompensacion';

    /** Saldo anual que el administrador deja en la ficha. Pendientes y aprobadas consumen. */
    public function saldo(Policia $p, int $anio): array
    {
        $total = max(0, (int) $p->dias_compensacion);
        $usados = DB::table(self::TABLA)
            ->where('solicitante_id', $p->id)
            ->whereIn('estado', Ausencias::ACTIVOS)
            ->whereBetween('fecha', ["{$anio}-01-01", "{$anio}-12-31"])
            ->count();

        return ['total' => $total, 'usados' => $usados, 'restantes' => max(0, $total - $usados)];
    }

    private function assertSaldo(Policia $p, string $fecha, ?int $excluirId = null): void
    {
        $anio = (int) substr($fecha, 0, 4);
        $saldo = $this->saldo($p, $anio);
        $propia = $excluirId && DB::table(self::TABLA)->where('id', $excluirId)->where('solicitante_id', $p->id)
            ->whereIn('estado', Ausencias::ACTIVOS)->whereBetween('fecha', ["{$anio}-01-01", "{$anio}-12-31"])->exists() ? 1 : 0;
        if ($saldo['restantes'] + $propia < 1) {
            throw new ErrorNegocio("No te quedan días de compensación en {$anio} (saldo {$saldo['total']}).");
        }
    }

    private function assertNochePermitida(string $fecha, string $turno): void
    {
        if (CuadranteMensual::normalizar($turno) !== 'noche') {
            return;
        }
        if (in_array(Fechas::diaSemana($fecha), [5, 6], true) || $this->reglas->esDiaEspecial($fecha)) {
            throw new ErrorNegocio('El turno de noche (18:00–06:00) no se puede compensar en viernes, sábado, festivo o evento de alta asistencia.');
        }
    }

    /** ¿Tiene ese agente alguna ausencia pendiente ese día? */
    private function ausenciaPendiente(int $pid, string $f): bool
    {
        $pend = fn (string $t) => DB::table($t)->where('solicitante_id', $pid)->where('estado', 'pendiente_aprobacion');

        return $pend('app_solicitudes_ap')->where('fecha', $f)->exists()
            || $pend(self::TABLA)->where('fecha', $f)->exists()
            || $pend('app_solicitudes_baja')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists()
            || $pend('app_solicitudes_vacaciones')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists();
    }

    private function assertMinimoTrasConcesion(string $fecha, string $turno, int $pid): void
    {
        $min = $this->reglas->compensacion()['minAgentesEnTurno'];
        if ($min <= 0) {
            return;
        }
        $n = count(array_filter(
            $this->ausencias->agentesEnTurno($fecha, $turno, [$pid]),
            fn ($id) => ! $this->ausenciaPendiente($id, $fecha),
        ));
        if ($n < $min) {
            throw new ErrorNegocio("Tras conceder el día quedarían {$n} agentes en el turno. El mínimo es {$min}.");
        }
    }

    public function crear(Policia $user, string $fecha, string $turno, string $motivo): object
    {
        $turno = (string) CuadranteMensual::normalizar($turno);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! $turno || $turno === 'libre') {
            throw new ErrorNegocio('Indica un día y turno de trabajo válidos.');
        }
        if ($fecha < Fechas::hoy()) {
            throw new ErrorNegocio('No puedes pedir un día de compensación para una fecha pasada.');
        }
        if (! $this->ausencias->turnoTrabajo((int) $user->id, $fecha, $turno)) {
            throw new ErrorNegocio('No tienes turno de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'.');
        }
        $this->assertSaldo($user, $fecha);
        $this->assertNochePermitida($fecha, $turno);
        $this->assertMinimoTrasConcesion($fecha, $turno, (int) $user->id);
        $this->ausencias->assertSinConflictos('compensacion', (int) $user->id, $fecha);

        $id = $this->insertar($user, ['fecha' => $fecha, 'turno' => $turno, 'motivo' => trim($motivo)]);
        $s = $this->find($id);
        $num = $user->numero_interno ?: $user->username;
        $this->avisarPendiente(
            $user,
            $id,
            "Nº {$num} pide un día de compensación el ".Fechas::corta($s->fecha).' ('.CuadranteMensual::labelTurno($s->turno).').',
            implode("\n", array_filter([
                '⏳ Nuevo día de compensación pendiente',
                "Agente: Nº {$num}",
                '📅 '.Fechas::conDia($s->fecha),
                '🕒 '.CuadranteMensual::labelTurno($s->turno),
                $this->lineaMotivo($s),
                '➡️ Cuadrante → Solicitudes / Compensación',
            ])),
            'compensacion',
        );

        return $s;
    }

    public function aprobar(Policia $user, int $id): object
    {
        $s = $this->cargarPendiente($id, $user, 'aprobar');
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha || ! $s->turno) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $fecha = substr($s->fecha, 0, 10);
        $this->assertSaldo($sol, $fecha, $id);
        $this->assertNochePermitida($fecha, $s->turno);
        $this->assertMinimoTrasConcesion($fecha, $s->turno, (int) $sol->id);
        if (! $this->ausencias->turnoTrabajo((int) $sol->id, $fecha, $s->turno)) {
            throw new ErrorNegocio('El turno ya no está asignado en el cuadrante.');
        }

        $this->resolver($user, $id, 'aprobar');
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'success',
            'Tu día de compensación del '.Fechas::corta($fecha).' ('.CuadranteMensual::labelTurno($s->turno).') ha sido aprobado.', "/compensacion/{$id}", null);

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
        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu día de compensación del '.Fechas::corta($s->fecha).' ha sido rechazado. Motivo: '.trim($motivo), "/compensacion/{$id}", null);

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $antes = $this->cargarCancelable($id, $user, $motivo);
        $this->resolver($user, $id, 'cancelar', $motivo);
        $s = $this->find($id);
        if (($antes->estado ?? null) === 'aprobada') {
            app(TurnoExtraService::class)->retirarCoberturas($user, 'compensacion', (int) $s->solicitante_id, [[substr($s->fecha, 0, 10), (string) \App\Support\CuadranteMensual::normalizar($s->turno)]]);
        }
        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu día de compensación del '.Fechas::corta($s->fecha).' ha quedado cancelado.', "/compensacion/{$id}", null);

        return $s;
    }
}

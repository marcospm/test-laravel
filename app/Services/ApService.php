<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Asuntos personales (AP). Mismas reglas que js/services/apService.js.
 * Aprobar / rechazar / cancelar pasan por app_resolver_ausencia (SQL), como en la app original.
 */
class ApService
{
    public const TABLA = 'app_solicitudes_ap';

    public function __construct(
        private Reglas $reglas,
        private Ausencias $ausencias,
        private Avisos $avisos,
    ) {}

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    /** Días de AP del año: cuota propia del agente > cuota anual > valor por defecto. */
    public function totalDias(Policia $p, int $anio): int
    {
        if ($p->dias_ap_defecto !== null && $p->dias_ap_defecto !== '' && (int) $p->dias_ap_defecto >= 0) {
            return min(366, (int) $p->dias_ap_defecto);
        }
        $cuota = DB::table('app_cuotas')->where('policia_id', $p->id)->where('anio', $anio)->value('dias_ap');
        if ($cuota !== null) {
            return max(0, (int) $cuota);
        }

        return $this->reglas->ap()['diasApDefecto'];
    }

    public function diasRestantes(Policia $p, int $anio, ?int $excluirId = null): int
    {
        $usados = DB::table(self::TABLA)
            ->where('solicitante_id', $p->id)
            ->whereIn('estado', Ausencias::ACTIVOS)
            ->whereBetween('fecha', ["{$anio}-01-01", "{$anio}-12-31"])
            ->when($excluirId, fn ($q) => $q->where('id', '!=', $excluirId))
            ->count();

        return max(0, $this->totalDias($p, $anio) - $usados);
    }

    /** Art. 20–21: mínimo de agentes; viernes/sábado noche con justo el mínimo → no. */
    public function assertDotacion(string $fecha, string $turno): void
    {
        $min = $this->reglas->ap()['minAgentesEnTurno'];
        $n = count($this->ausencias->agentesEnTurno($fecha, $turno));
        if ($min > 0 && $n < $min) {
            throw new ErrorNegocio("Solo pueden solicitarse AP si hay al menos {$min} agentes en el turno (hay {$n}) (Art. 20).");
        }
        $dow = Fechas::diaSemana($fecha);
        if ($min > 0 && CuadranteMensual::normalizar($turno) === 'noche' && in_array($dow, [5, 6], true) && $n === $min) {
            throw new ErrorNegocio('No se conceden AP en noches de viernes o sábado cuando solo hay tres agentes (Art. 21).');
        }
    }

    private function assertCuota(Policia $p, string $fecha, ?int $excluirId = null): void
    {
        $anio = (int) substr($fecha, 0, 4);
        if ($this->diasRestantes($p, $anio, $excluirId) < 1) {
            throw new ErrorNegocio("No te quedan días de AP disponibles para {$anio}.");
        }
    }

    public function crear(Policia $user, string $fecha, string $turno, string $motivo): object
    {
        $motivo = trim($motivo);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! $turno || $turno === 'libre') {
            throw new ErrorNegocio('Indica un día y turno de trabajo válidos.');
        }
        if ($fecha < Fechas::hoy()) {
            throw new ErrorNegocio('No puedes solicitar AP para fechas pasadas.');
        }
        if (mb_strlen($motivo) < 5) {
            throw new ErrorNegocio('Debes indicar el motivo (mínimo 5 caracteres).');
        }

        $turnoCuadrante = $this->ausencias->turnoTrabajo((int) $user->id, $fecha, $turno);
        if (! $turnoCuadrante) {
            throw new ErrorNegocio('No tienes turno de '.CuadranteMensual::labelTurno($turno).' asignado el '.Fechas::corta($fecha).'.');
        }

        $r = $this->reglas->ap();
        $this->ausencias->assertFueraSantAntoni($fecha, $fecha, 'días de asuntos propios');
        $this->ausencias->assertAntelacionVentana($fecha, $turnoCuadrante, $r['minHorasAntelacion'], $r['maxHorasAntelacion'], 'AP');
        $this->assertDotacion($fecha, $turnoCuadrante);
        $this->ausencias->assertSinConflictos('ap', (int) $user->id, $fecha);
        $this->assertCuota($user, $fecha);

        $id = ComoUsuario::run($user, function () use ($user, $fecha, $turnoCuadrante, $motivo) {
            $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesAp');
            DB::table(self::TABLA)->insert([
                'id' => $id,
                'solicitante_id' => $user->id,
                'fecha' => $fecha,
                'turno' => $turnoCuadrante,
                'motivo' => $motivo,
                'estado' => 'pendiente_aprobacion',
                'creado_en' => now(),
            ]);

            return $id;
        });

        // Admin y supervisor: su propia AP queda aprobada al momento.
        if ($user->isAdmin() || $user->isSupervisor()) {
            try {
                return $this->aprobar($user, $id);
            } catch (ErrorNegocio $e) {
                $e->solicitudId = $id;
                throw $e;
            }
        }

        $s = $this->find($id);
        $sol = $user;
        $texto = implode("\n", array_filter([
            '⏳ Nueva solicitud de AP pendiente',
            'Agente: Nº '.($sol->numero_interno ?: $sol->username),
            '📅 '.Fechas::conDia($s->fecha),
            '🕒 '.CuadranteMensual::labelTurno($s->turno),
            $this->lineaMotivo($s),
            'Pulsa ✅ Aprobar o ❌ Rechazar.',
            'Si rechazas, el bot te pedirá escribir el motivo y confirmar.',
        ]));
        foreach ($this->avisos->aprobadores((int) $user->id) as $p) {
            // Mismos botones que la app original: los atiende su webhook de Telegram.
            $this->avisos->telegram($p, $texto, 'ap', ['inline_keyboard' => [[
                ['text' => '✅ Aprobar', 'callback_data' => "ay|{$id}|{$p->id}"],
                ['text' => '❌ Rechazar', 'callback_data' => "an|{$id}|{$p->id}"],
            ]]]);
        }

        return $s;
    }

    public function puedeVer(Policia $user, int $solicitanteId): bool
    {
        if ($user->isAdmin() || $user->isSupervisor() || (int) $user->id === $solicitanteId) {
            return true;
        }

        return (int) Policia::whereKey($solicitanteId)->value('depende_de_id') === (int) $user->id;
    }

    private function esResponsable(object $s, Policia $user): bool
    {
        if ($user->isAdmin() || $user->isSupervisor()) {
            return true;
        }
        $sol = Policia::find($s->solicitante_id);

        return $sol && ! $sol->isAdmin() && (int) $sol->depende_de_id === (int) $user->id;
    }

    public function puedeAprobar(object $s, Policia $user): bool
    {
        return $s->estado === 'pendiente_aprobacion' && $this->esResponsable($s, $user);
    }

    public function puedeCancelar(object $s, Policia $user): bool
    {
        if (! in_array($s->estado, Ausencias::ACTIVOS, true)) {
            return false;
        }

        return (int) $s->solicitante_id === (int) $user->id || $this->esResponsable($s, $user);
    }

    public function aprobar(Policia $user, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $user)) {
            throw new ErrorNegocio('No tienes permiso para aprobar esta solicitud.');
        }
        $sol = Policia::find($s->solicitante_id);
        if (! $sol || ! $s->fecha || ! $s->turno) {
            throw new ErrorNegocio('La solicitud no tiene datos completos.');
        }
        $fecha = substr($s->fecha, 0, 10);
        $this->ausencias->assertFueraSantAntoni($fecha, $fecha, 'días de asuntos propios');
        $this->assertDotacion($fecha, $s->turno);
        $this->assertCuota($sol, $fecha, $id);
        if (! $this->ausencias->turnoTrabajo((int) $sol->id, $fecha, $s->turno)) {
            throw new ErrorNegocio('El turno ya no está asignado en el cuadrante.');
        }

        $this->resolver($user, $id, 'aprobar');
        $s = $this->find($id);

        $this->avisos->campana((int) $s->solicitante_id, 'success',
            'Tu AP del '.Fechas::corta($fecha).' ('.CuadranteMensual::labelTurno($s->turno).') ha sido aprobada.', "/ap/{$id}", 'ap');
        if ((int) $user->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram($sol, implode("\n", array_filter([
                '✅ Tu AP ha sido aprobada',
                '📅 '.Fechas::conDia($fecha).' · '.CuadranteMensual::labelTurno($s->turno),
                $this->lineaMotivo($s),
                '➡️ Cuadrante → Solicitudes / AP',
            ])), 'ap');
        }

        return $s;
    }

    public function rechazar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $user)) {
            throw new ErrorNegocio('No tienes permiso para rechazar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }

        $this->resolver($user, $id, 'rechazar', $motivo);
        $s = $this->find($id);
        $fecha = substr($s->fecha, 0, 10);

        $this->avisos->campana((int) $s->solicitante_id, 'warning',
            'Tu solicitud de AP del '.Fechas::corta($fecha).' ha sido rechazada.', "/ap/{$id}", 'ap');
        $this->avisos->telegram(Policia::find($s->solicitante_id), implode("\n", array_filter([
            '❌ Tu solicitud de AP ha sido rechazada',
            '📅 '.Fechas::conDia($fecha).' · '.CuadranteMensual::labelTurno($s->turno),
            $this->lineaMotivo($s),
            $s->motivo_rechazo ? 'Motivo rechazo: '.trim($s->motivo_rechazo) : null,
            '➡️ Cuadrante → Solicitudes / AP',
        ])), 'ap');

        return $s;
    }

    public function cancelar(Policia $user, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeCancelar($s, $user)) {
            throw new ErrorNegocio('No tienes permiso para cancelar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo de la cancelación.');
        }
        $porSolicitante = (int) $s->solicitante_id === (int) $user->id;

        $this->resolver($user, $id, 'cancelar', $motivo);
        $s = $this->find($id);
        $fecha = substr($s->fecha, 0, 10);
        $sol = Policia::find($s->solicitante_id);
        $lineas = fn (string $titulo, bool $conAgente) => implode("\n", array_filter([
            $titulo,
            $conAgente ? 'Agente: Nº '.($sol?->numero_interno ?: $sol?->username) : null,
            '📅 '.Fechas::conDia($fecha).' · '.CuadranteMensual::labelTurno($s->turno),
            $this->lineaMotivo($s),
            $s->motivo_cancelacion ? 'Motivo cancelación: '.trim($s->motivo_cancelacion) : null,
            '➡️ Cuadrante → Solicitudes / AP',
        ]));

        if ($porSolicitante) {
            $this->avisos->telegramVarios($this->avisos->aprobadores((int) $s->solicitante_id), $lineas('🚫 AP cancelada por el agente', true), 'ap');
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning',
                'Tu AP del '.Fechas::corta($fecha).' ha sido cancelada: '.$s->motivo_cancelacion, "/ap/{$id}", 'ap');
            $this->avisos->telegram($sol, $lineas('🚫 Tu solicitud de AP ha sido cancelada', false), 'ap');
        }

        return $s;
    }

    /** Transacción SQL de la app original: cambia la solicitud y los días del cuadrante a la vez. */
    private function resolver(Policia $user, int $id, string $accion, ?string $motivo = null): void
    {
        ComoUsuario::run($user, fn () => DB::select(
            'select public.app_resolver_ausencia(?, ?, ?, ?) as r',
            ['ap', $id, $accion, $motivo !== null ? trim($motivo) : null],
        ));
    }

    private function lineaMotivo(object $s): ?string
    {
        $m = trim((string) $s->motivo);

        return $m !== '' ? "📝 Motivo: {$m}" : null;
    }
}

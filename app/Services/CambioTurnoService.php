<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Reglas;
use Illuminate\Support\Facades\DB;

/**
 * Cambios de turno (cambioTurnoService.js). Flujo: el agente propone un intercambio →
 * el compañero acepta → el responsable del solicitante (o admin/supervisor) aprueba y se aplica.
 * Mejora: la aplicación al cuadrante es una única transacción con la solicitud bloqueada.
 */
class CambioTurnoService
{
    public const TABLA = 'app_solicitudes_cambio';

    public const ESTADOS = [
        'pendiente_destinatario' => ['Pendiente del compañero', 'badge-warning'],
        'pendiente_aprobaciones' => ['Pendiente de aprobación', 'badge-info'],
        'aprobada' => ['Aprobado y aplicado', 'badge-success'],
        'rechazada' => ['Rechazado', 'badge-danger'],
        'cancelada' => ['Cancelado', 'badge-secondary'],
    ];

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos) {}

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    private static function num(?object $p): string
    {
        return (string) ($p?->numero_interno ?: $p?->username ?: $p?->id ?? '—');
    }

    /** AP, compensación o vacaciones (activas o ya en el cuadrante) impiden cambiar ese día. */
    public function bloqueo(int $pid, string $f): ?array
    {
        $tipos = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->pluck('d.tipo')->all();
        $activa = fn (string $t) => DB::table($t)->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS);
        $ap = $activa('app_solicitudes_ap')->where('fecha', $f)->first(['estado']);
        if ($ap || in_array('ap', $tipos, true)) {
            return ['tipo' => 'ap', 'label' => 'AP', 'pendiente' => $ap?->estado === 'pendiente_aprobacion'];
        }
        $comp = $activa('app_solicitudes_compensacion')->where('fecha', $f)->first(['estado']);
        if ($comp || in_array('compensacion', $tipos, true)) {
            return ['tipo' => 'compensacion', 'label' => 'compensación', 'pendiente' => $comp?->estado === 'pendiente_aprobacion'];
        }
        $vac = $activa('app_solicitudes_vacaciones')->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->first(['estado']);
        if ($vac || in_array('vacaciones', $tipos, true)) {
            return ['tipo' => 'vacaciones', 'label' => 'vacaciones', 'pendiente' => $vac?->estado === 'pendiente_aprobacion'];
        }

        return null;
    }

    /** Servicio extraordinario: turno extra@… o turno que el agente cubre por una vacante (Art. 13). */
    public function esExtra(int $pid, string $f, ?string $turno): bool
    {
        $n = CuadranteMensual::normalizar($turno);
        if (! $n || $n === 'libre') {
            return false;
        }
        if ($n === 'extra') {
            return true;
        }

        return DB::table('app_vacantes')->where('policia_asignado_id', $pid)->where('fecha', $f)->get(['turno'])
            ->contains(fn ($v) => CuadranteMensual::normalizar($v->turno) === $n);
    }

    /** Opciones de asignación del agente en una fecha (para el formulario). */
    public function asignaciones(int $pid, string $f): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            return ['opciones' => [], 'mensaje' => 'Fecha no válida.'];
        }
        if ($b = $this->bloqueo($pid, $f)) {
            $txt = Fechas::corta($f);

            return ['opciones' => [], 'bloqueado' => true, 'mensaje' => $b['pendiente']
                ? "Hay {$b['label']} pendiente de aprobación el {$txt}. No se puede intercambiar."
                : "Ese día es de {$b['label']} ({$txt}). No se puede intercambiar."];
        }
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->get(['d.tipo', 'd.turno']);
        $turnos = $dias->where('tipo', 'trabajo')->whereNotNull('turno')->pluck('turno')->all();
        usort($turnos, fn ($a, $b) => Fechas::inicioTurno($f, $a) <=> Fechas::inicioTurno($f, $b));
        $op = [];
        foreach ($turnos as $t) {
            $extra = $this->esExtra($pid, $f, $t);
            $op[] = ['value' => $t, 'label' => CuadranteMensual::labelTurno($t).($extra && CuadranteMensual::normalizar($t) !== 'extra' ? ' (extra)' : ''), 'esExtra' => $extra];
        }
        if ($dias->contains('tipo', 'libre')) {
            $op[] = ['value' => 'libre', 'label' => 'Día libre', 'esExtra' => false];
        }

        return $op ? ['opciones' => $op] : ['opciones' => [], 'mensaje' => 'No tiene asignación el '.Fechas::corta($f).'.'];
    }

    private function assertSinAusencias(object $sol, object $dest, string $fSol, string $fDest, bool $cobertura = false): void
    {
        $checks = $cobertura
            ? [[$sol, $fSol, 'solicitante', 'el día a cubrir'], [$dest, $fSol, 'destinatario', 'el día a cubrir']]
            : [[$sol, $fSol, 'solicitante', 'su día'], [$sol, $fDest, 'solicitante', 'el día del compañero'],
                [$dest, $fDest, 'destinatario', 'su día'], [$dest, $fSol, 'destinatario', 'el día del compañero']];
        foreach ($checks as [$p, $f, $papel, $cual]) {
            if ($b = $this->bloqueo((int) $p->id, $f)) {
                throw new ErrorNegocio(self::num($p)." ({$papel}) tiene {$b['label']} el ".Fechas::corta($f)." ({$cual}). No se puede realizar el cambio.");
            }
        }
    }

    /** Art. 9: no cabe otro cambio sobre un día que ya tiene un cambio autorizado. */
    private function assertFechaSinCambioPrevio(int $pid, string $f, ?int $excluir = null): void
    {
        $hay = DB::table(self::TABLA)->where('estado', 'aprobada')
            ->where(fn ($q) => $q->where('solicitante_id', $pid)->orWhere('destinatario_id', $pid))
            ->where(fn ($q) => $q->where('fecha_solicitante', $f)->orWhere('fecha_destinatario', $f))
            ->when($excluir, fn ($q) => $q->where('id', '!=', $excluir))->exists();
        if ($hay) {
            throw new ErrorNegocio('Ya existe un cambio autorizado que afecta al '.Fechas::corta($f).' para este agente (Art. 9).');
        }
    }

    /** Art. 13: un extraordinario solo se cambia por otro extraordinario. */
    private function assertExtrasEmparejados(object $sol, string $fSol, string $tSol, object $dest, string $fDest, string $tDest): void
    {
        $mio = $this->esExtra((int) $sol->id, $fSol, $tSol);
        $suyo = $this->esExtra((int) $dest->id, $fDest, $tDest);
        if ($mio === $suyo) {
            return;
        }
        throw new ErrorNegocio($mio
            ? 'El '.Fechas::corta($fSol).' es un servicio extraordinario. Solo puedes cambiarlo por otro turno que también sea extraordinario (Art. 13).'
            : 'El turno del compañero el '.Fechas::corta($fDest).' es un servicio extraordinario. Solo puede cambiarse por otro extraordinario (Art. 13).');
    }

    /**
     * Mejora de integridad: en un intercambio de fechas distintas, cada uno debe estar libre el día que recibe.
     * (La app original sobrescribía ese día y podía borrar un turno sin avisar.)
     */
    private function assertLibreDiaQueRecibe(object $sol, object $dest, string $fSol, string $fDest): void
    {
        if ($fSol === $fDest) {
            return;
        }
        foreach ([[$sol, $fDest], [$dest, $fSol]] as [$p, $f]) {
            if ($t = Jornada::turnosTrabajo((int) $p->id, $f)) {
                throw new ErrorNegocio('Nº '.self::num($p).' ya trabaja el '.Fechas::corta($f).' ('.CuadranteMensual::labelTurno($t[0]).'): no puede recibir otro turno ese día.');
            }
        }
    }

    public function horasAntelacion(): int
    {
        $ct = (array) (app(\App\Support\AppState::class)->rules()['cambiosTurno'] ?? []);
        if (is_numeric($ct['minHorasAntelacion'] ?? null) && $ct['minHorasAntelacion'] >= 0) {
            return (int) $ct['minHorasAntelacion'];
        }
        if (is_numeric($ct['minDiasAntelacion'] ?? null) && $ct['minDiasAntelacion'] >= 0) {
            return (int) $ct['minDiasAntelacion'] * 24;
        }

        return 72;
    }

    private function assertAntelacion(string $f, string $t, int $horas, string $etq): void
    {
        if ($t === 'libre') {
            $t = 'dia'; // un libre se mide desde el inicio del día de servicio
        }
        $inicio = Fechas::inicioTurno($f, $t);
        if ($inicio < (new \DateTimeImmutable('now', Fechas::tz()))->modify("+{$horas} hours")) {
            throw new ErrorNegocio("El {$etq} debe solicitarse con al menos {$horas} horas de antelación (inicio del turno: ".Fechas::fechaHora($inicio).').');
        }
    }

    public function crear(Policia $sol, int $destId, string $fSol, string $tSol, string $fDest, string $tDest, string $motivo): object
    {
        $dest = Policia::find($destId);
        if (! $dest || $dest->eliminado || $dest->activo === false || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fSol) || ! $tSol) {
            throw new ErrorNegocio('Completa todos los campos obligatorios.');
        }
        if ((int) $sol->id === (int) $dest->id) {
            throw new ErrorNegocio('No puedes solicitar un cambio contigo mismo.');
        }
        if ($tSol === 'libre') {
            throw new ErrorNegocio('No puedes ceder un día libre como asignación propia en el intercambio.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDest) || ! $tDest) {
            throw new ErrorNegocio('Indica el día y asignación de tu compañero.');
        }
        // Primero las ausencias: dan el mensaje más claro (AP, compensación o vacaciones).
        $this->assertSinAusencias($sol, $dest, $fSol, $fDest);
        // Lo propuesto tiene que coincidir con lo que hay en el cuadrante (mejora de integridad).
        if (! in_array($tSol, array_column($this->asignaciones((int) $sol->id, $fSol)['opciones'], 'value'), true)) {
            throw new ErrorNegocio('No tienes '.CuadranteMensual::labelTurno($tSol).' el '.Fechas::corta($fSol).' en el cuadrante.');
        }
        if (! in_array($tDest, array_column($this->asignaciones((int) $dest->id, $fDest)['opciones'], 'value'), true)) {
            throw new ErrorNegocio('Tu compañero no tiene '.CuadranteMensual::labelTurno($tDest).' el '.Fechas::corta($fDest).' en el cuadrante.');
        }
        if ($fSol === $fDest && $tSol === $tDest) {
            throw new ErrorNegocio('Los dos tenéis la misma asignación ese día: no hay nada que intercambiar.');
        }
        $this->assertSinAusencias($sol, $dest, $fSol, $fDest);
        $horas = $this->horasAntelacion();
        $this->assertAntelacion($fSol, $tSol, $horas, 'turno del solicitante');
        $this->assertAntelacion($fDest, $tDest, $horas, 'turno del destinatario');
        foreach ([$sol, $dest] as $p) {
            foreach ([$fSol, $fDest] as $f) {
                $this->assertFechaSinCambioPrevio((int) $p->id, $f);
            }
        }
        $this->assertExtrasEmparejados($sol, $fSol, $tSol, $dest, $fDest, $tDest);
        $this->assertLibreDiaQueRecibe($sol, $dest, $fSol, $fDest);
        if (substr($fSol, 0, 4) !== substr($fDest, 0, 4)) {
            throw new ErrorNegocio('El intercambio de un servicio por otro tiene que quedar dentro del mismo año natural.');
        }
        Jornada::assertTrasCambio($sol, $dest, $fSol, $tSol, $fDest, $tDest);
        // Mejora: no dejar dos propuestas abiertas sobre el mismo día y turno del solicitante.
        $abierta = DB::table(self::TABLA)->where('solicitante_id', $sol->id)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->where('fecha_solicitante', $fSol)->where('turno_solicitante', $tSol)->exists();
        if ($abierta) {
            throw new ErrorNegocio('Ya tienes una propuesta de cambio abierta para ese turno. Cancélala antes de pedir otra.');
        }

        $id = ComoUsuario::run($sol, function () use ($sol, $dest, $fSol, $tSol, $fDest, $tDest, $motivo) {
            $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesCambio');
            DB::table(self::TABLA)->insert([
                'id' => $id, 'solicitante_id' => $sol->id, 'destinatario_id' => $dest->id,
                'fecha_solicitante' => $fSol, 'turno_solicitante' => $tSol,
                'fecha_destinatario' => $fDest, 'turno_destinatario' => $tDest,
                'tipo' => 'intercambio', 'motivo' => trim($motivo) ?: null,
                'estado' => 'pendiente_destinatario', 'creado_en' => now(),
            ]);

            return $id;
        });
        $s = $this->find($id);

        $this->avisos->campana((int) $dest->id, 'info', 'Nº '.self::num($sol).' te solicita un cambio de turno ('.Fechas::corta($fSol).' ↔ '.Fechas::corta($fDest).').', "/cambios/{$id}", 'cambios');
        $this->avisos->telegram($sol, implode("\n", [
            '✅ Cambio de turno solicitado', 'Has pedido un intercambio a Nº '.self::num($dest).'.',
            ...$this->detalle($s, 'solicitante'), 'Estado: pendiente de que tu compañero acepte.', '➡️ Cuadrante → Solicitudes / Cambios',
        ]), 'cambios');
        $this->avisos->telegram($dest, implode("\n", [
            '📨 Te han solicitado un cambio de turno', 'Nº '.self::num($sol).' te propone intercambiar turnos.',
            ...$this->detalle($s, 'destinatario'), 'Pulsa un botón para aceptar o rechazar:',
            'Si rechazas, el bot te pedirá escribir el motivo y confirmar.',
        ]), 'cambios', ['inline_keyboard' => [[
            ['text' => '✅ Aceptar', 'callback_data' => "cy|D|{$id}|{$dest->id}"],
            ['text' => '❌ Rechazar', 'callback_data' => "cn|D|{$id}|{$dest->id}"],
        ]]]);

        return $s;
    }

    public function puedeVer(Policia $u, object $s): bool
    {
        if ($u->isAdmin() || $u->isSupervisor() || in_array((int) $u->id, [(int) $s->solicitante_id, (int) $s->destinatario_id], true)) {
            return true;
        }

        return (int) Policia::whereKey($s->solicitante_id)->value('depende_de_id') === (int) $u->id;
    }

    public function puedeAceptar(object $s, Policia $u): bool
    {
        return $s->estado === 'pendiente_destinatario' && (int) $s->destinatario_id === (int) $u->id;
    }

    private function esResponsable(object $s, Policia $u): bool
    {
        return (int) Policia::whereKey($s->solicitante_id)->value('depende_de_id') === (int) $u->id;
    }

    /** Responsable del solicitante, admin o supervisor; nunca el propio solicitante. */
    public function puedeAprobar(object $s, Policia $u): bool
    {
        if ($s->estado !== 'pendiente_aprobaciones' || ! $s->aceptada_destinatario_en || (int) $s->solicitante_id === (int) $u->id) {
            return false;
        }

        return $u->isAdmin() || $u->isSupervisor() || $this->esResponsable($s, $u);
    }

    public function puedeRechazar(object $s, Policia $u): bool
    {
        return $this->puedeAceptar($s, $u) || $this->puedeAprobar($s, $u);
    }

    public function puedeCancelar(object $s, Policia $u): bool
    {
        return (int) $s->solicitante_id === (int) $u->id && in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones', 'aprobada'], true);
    }

    public function aceptar(Policia $dest, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_destinatario') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if ((int) $s->destinatario_id !== (int) $dest->id) {
            throw new ErrorNegocio('Solo el policía destinatario puede aceptar esta solicitud.');
        }
        $sol = Policia::find($s->solicitante_id);
        $this->assertSinAusencias($sol, $dest, $s->fecha_solicitante, $s->fecha_destinatario);

        $n = ComoUsuario::run($dest, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', 'pendiente_destinatario')->update([
            'estado' => 'pendiente_aprobaciones', 'aceptada_destinatario_en' => now(),
            'aplicada_en' => null, 'aprobacion_supervisor_solicitante_en' => null, 'aprobacion_supervisor_solicitante_por_id' => null,
        ]));
        if (! $n) {
            throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        }
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'info', 'Nº '.self::num($dest).' ha aceptado tu cambio de turno. Pendiente de aprobación.', "/cambios/{$id}", 'cambios');
        $this->avisos->telegram($sol, implode("\n", [
            '👍 Tu compañero ha aceptado el cambio de turno', 'Nº '.self::num($dest).' ha aceptado tu solicitud.',
            ...$this->detalle($s, 'solicitante'), 'Estado: pendiente de que el responsable lo apruebe.', '➡️ Cuadrante → Solicitudes / Cambios',
        ]), 'cambios');
        $lineas = ['⏳ Cambio de turno pendiente de aprobación',
            'Nº '.self::num($sol).' cede: '.$this->diaLabel($s->fecha_solicitante, $s->turno_solicitante),
            'Nº '.self::num($dest).' cede: '.$this->diaLabel($s->fecha_destinatario, $s->turno_destinatario)];
        if (trim((string) $s->motivo) !== '') {
            $lineas[] = 'Motivo: '.trim($s->motivo);
        }
        array_push($lineas, 'El compañero ya ha aceptado.', 'Pulsa ✅ OK o ❌ Rechazar.', 'Si rechazas, el bot te pedirá escribir el motivo y confirmar.');
        foreach ($this->avisos->aprobadores((int) $s->solicitante_id) as $p) {
            $this->avisos->telegram($p, implode("\n", $lineas), 'cambios', ['inline_keyboard' => [[
                ['text' => '✅ OK', 'callback_data' => "cy|S|{$id}|{$p->id}"],
                ['text' => '❌ Rechazar', 'callback_data' => "cn|S|{$id}|{$p->id}"],
            ]]]);
        }

        return $s;
    }

    /** Aprobación del responsable / admin / supervisor: valida todo otra vez y aplica en el cuadrante. */
    public function aprobar(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobaciones') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $s->aceptada_destinatario_en) {
            throw new ErrorNegocio('El compañero debe aceptar el cambio antes de la aprobación del responsable.');
        }
        if ((int) $s->solicitante_id === (int) $u->id) {
            throw new ErrorNegocio('Quien pide el cambio no puede aprobarlo. Tiene que aprobarlo su superior.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('Solo el responsable del solicitante o un administrador o supervisor pueden aprobar esta solicitud.');
        }
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        if (! $sol || ! $dest) {
            throw new ErrorNegocio('La solicitud no tiene datos de turno completos.');
        }

        // Permiso ya comprobado arriba (responsable, admin o supervisor): se escribe con permisos de servidor.
        ComoUsuario::autorizado($u, function () use ($id, $u, $sol, $dest) {
            // Bloqueo de la fila: dos aprobaciones a la vez no pueden aplicar el cambio dos veces.
            $s = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            if (! $s || $s->estado !== 'pendiente_aprobaciones' || $s->aplicada_en) {
                throw new ErrorNegocio('La solicitud ya se ha resuelto. Recarga la página.');
            }
            $fSol = substr($s->fecha_solicitante, 0, 10);
            $fDest = substr($s->fecha_destinatario, 0, 10);
            $this->assertSinAusencias($sol, $dest, $fSol, $fDest);
            foreach ([$sol, $dest] as $p) {
                foreach ([$fSol, $fDest] as $f) {
                    $this->assertFechaSinCambioPrevio((int) $p->id, $f, $id);
                }
            }
            $this->assertExtrasEmparejados($sol, $fSol, $s->turno_solicitante, $dest, $fDest, $s->turno_destinatario);
            $this->assertLibreDiaQueRecibe($sol, $dest, $fSol, $fDest);
            // Lo que se cede tiene que seguir en el cuadrante (puede haber cambiado desde la solicitud).
            if (! in_array($s->turno_solicitante, Jornada::turnosTrabajo((int) $sol->id, $fSol), true)
                || ($s->turno_destinatario !== 'libre' && ! in_array($s->turno_destinatario, Jornada::turnosTrabajo((int) $dest->id, $fDest), true))) {
                throw new ErrorNegocio('El cuadrante ha cambiado desde que se pidió el cambio: los turnos ya no coinciden. Hay que pedirlo de nuevo.');
            }
            Jornada::assertTrasCambio($sol, $dest, $fSol, $s->turno_solicitante, $fDest, $s->turno_destinatario);
            $this->aplicar($s, $sol, $dest);
            DB::table(self::TABLA)->where('id', $id)->update([
                'estado' => 'aprobada', 'aplicada_en' => now(),
                'aprobacion_supervisor_solicitante_en' => now(), 'aprobacion_supervisor_solicitante_por_id' => $u->id,
            ]);
        });

        $s = $this->find($id);
        $this->avisos->campana((int) $sol->id, 'success', 'Tu cambio de turno con Nº '.self::num($dest).' ha sido aprobado y aplicado.', "/cambios/{$id}", 'cambios');
        $this->avisos->campana((int) $dest->id, 'success', 'El cambio de turno con Nº '.self::num($sol).' ha sido aprobado y aplicado.', "/cambios/{$id}", 'cambios');
        foreach ([[$sol, 'solicitante', $dest], [$dest, 'destinatario', $sol]] as [$p, $papel, $otro]) {
            $this->avisos->telegram($p, implode("\n", ['✅ Cambio de turno aprobado y aplicado',
                'Intercambio con Nº '.self::num($otro).' ya está en el cuadrante.', ...$this->detalle($s, $papel), '➡️ Cuadrante → Solicitudes / Cambios']), 'cambios');
        }

        return $s;
    }

    public function rechazar(Policia $u, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones'], true)) {
            throw new ErrorNegocio('Esta solicitud ya no puede rechazarse.');
        }
        if (! $this->puedeRechazar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para rechazar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $n = ComoUsuario::run($u, fn () => DB::table(self::TABLA)->where('id', $id)->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->update(['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $u->id, 'motivo_rechazo' => trim($motivo)]));
        if (! $n) {
            throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        }
        $s = $this->find($id);
        foreach (array_diff([(int) $s->solicitante_id, (int) $s->destinatario_id], [(int) $u->id]) as $tid) {
            $this->avisos->campana($tid, 'warning', "El cambio de turno #{$id} ha sido rechazado.", "/cambios/{$id}", 'cambios');
            $this->avisos->telegram(Policia::find($tid), implode("\n", ['❌ Cambio de turno rechazado', 'Quién rechaza: Nº '.self::num($u),
                ...$this->detalle($s), 'Motivo: '.trim($motivo), '➡️ Cuadrante → Solicitudes / Cambios']), 'cambios');
        }

        return $s;
    }

    /** Solo el solicitante. Si ya estaba aplicado, se deshace en el cuadrante en la misma transacción. */
    public function cancelar(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ((int) $s->solicitante_id !== (int) $u->id) {
            throw new ErrorNegocio('Solo el solicitante puede cancelar la solicitud.');
        }
        if ($s->estado === 'cancelada' || $s->estado === 'rechazada') {
            throw new ErrorNegocio($s->estado === 'cancelada' ? 'Esta solicitud ya está cancelada.' : 'Esta solicitud ya está rechazada; no hace falta cancelarla.');
        }
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        $aplicado = false;

        // Solo el solicitante llega aquí; deshacer en el cuadrante requiere permisos de servidor.
        ComoUsuario::autorizado($u, function () use ($id, $sol, $dest, &$aplicado) {
            $s = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first();
            if (! $s || in_array($s->estado, ['cancelada', 'rechazada'], true)) {
                throw new ErrorNegocio('La solicitud ya se ha resuelto. Recarga la página.');
            }
            $aplicado = $s->aplicada_en || $s->estado === 'aprobada';
            if ($aplicado) {
                $this->deshacer($s, $sol, $dest);
            }
            DB::table(self::TABLA)->where('id', $id)->update(['estado' => 'cancelada', 'aplicada_en' => null]);
        });

        $s = $this->find($id);
        $this->avisos->campana((int) $dest->id, 'info', $aplicado
            ? 'Nº '.self::num($sol).' ha cancelado el cambio de turno y se ha revertido en el cuadrante.'
            : 'Nº '.self::num($sol).' ha cancelado la solicitud de cambio de turno.', "/cambios/{$id}", 'cambios');
        $oficial = $s->aprobacion_supervisor_solicitante_por_id ? (int) $s->aprobacion_supervisor_solicitante_por_id : null;
        if ($oficial && ! in_array($oficial, [(int) $sol->id, (int) $dest->id], true)) {
            $this->avisos->campana($oficial, 'warning', 'Nº '.self::num($sol).' ha cancelado un cambio que habías aprobado.'.($aplicado ? ' Se ha revertido en el cuadrante.' : ''), "/cambios/{$id}", 'cambios');
        }
        $this->avisos->telegram($dest, implode("\n", ['🚫 Cambio de turno cancelado', 'Nº '.self::num($sol).' ha cancelado el intercambio.',
            ...$this->detalle($s, 'destinatario'), $aplicado ? 'El cambio ya estaba en el cuadrante y se ha revertido.' : 'Ya no hace falta que la aceptes ni la rechaces.',
            '➡️ Cuadrante → Solicitudes / Cambios']), 'cambios');

        return $s;
    }

    // ---- Escritura en el cuadrante (dentro de la transacción) ----

    private function cuadranteVigente(object $p, string $f): int
    {
        $id = DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
        if (! $id) {
            throw new ErrorNegocio('No hay cuadrante vigente para '.self::num($p).' el '.Fechas::corta($f).'.');
        }

        return (int) $id;
    }

    /** Deja al agente ese día solo con la asignación $recibe (libre o un turno). */
    private function ponerSolo(object $p, string $f, string $recibe): void
    {
        $cuad = $this->cuadranteVigente($p, $f);
        DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $p->id)->select('id'))
            ->where('fecha', $f)->delete();
        DB::table('app_cuadrante_dias')->insert([
            'id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'),
            'cuadrante_id' => $cuad, 'fecha' => $f,
            'tipo' => $recibe === 'libre' ? 'libre' : 'trabajo', 'turno' => $recibe === 'libre' ? null : $recibe,
            'actualizado_en' => now(),
        ]);
    }

    private function moverVacante(string $f, string $turno, int $desde, int $hacia): void
    {
        $n = CuadranteMensual::normalizar($turno);
        $ids = DB::table('app_vacantes')->where('policia_asignado_id', $desde)->where('fecha', $f)->get(['id', 'turno'])
            ->filter(fn ($v) => CuadranteMensual::normalizar($v->turno) === $n)->pluck('id');
        if ($ids->isNotEmpty()) {
            DB::table('app_vacantes')->whereIn('id', $ids)->update(['policia_asignado_id' => $hacia]);
        }
    }

    private function aplicar(object $s, object $sol, object $dest): void
    {
        $fSol = substr($s->fecha_solicitante, 0, 10);
        $fDest = substr($s->fecha_destinatario, 0, 10);
        $solExtra = $this->esExtra((int) $sol->id, $fSol, $s->turno_solicitante);
        $destExtra = $this->esExtra((int) $dest->id, $fDest, $s->turno_destinatario);
        if ($fSol === $fDest) {
            $this->ponerSolo($sol, $fSol, $s->turno_destinatario);
            $this->ponerSolo($dest, $fDest, $s->turno_solicitante);
        } else {
            // Cada uno deja su fecha (queda libre) y pasa a cubrir la del otro.
            $this->ponerSolo($sol, $fSol, 'libre');
            $this->ponerSolo($dest, $fDest, 'libre');
            $this->ponerSolo($sol, $fDest, $s->turno_destinatario);
            $this->ponerSolo($dest, $fSol, $s->turno_solicitante);
        }
        if ($solExtra) {
            $this->moverVacante($fSol, $s->turno_solicitante, (int) $sol->id, (int) $dest->id);
        }
        if ($destExtra) {
            $this->moverVacante($fDest, $s->turno_destinatario, (int) $dest->id, (int) $sol->id);
        }
    }

    private function deshacer(object $s, object $sol, object $dest): void
    {
        $fSol = substr($s->fecha_solicitante, 0, 10);
        $fDest = substr($s->fecha_destinatario, 0, 10);
        $extraSol = $this->esExtra((int) $dest->id, $fSol, $s->turno_solicitante);
        $extraDest = $this->esExtra((int) $sol->id, $fDest, $s->turno_destinatario);
        if ($fSol === $fDest) {
            $this->ponerSolo($sol, $fSol, $s->turno_solicitante);
            $this->ponerSolo($dest, $fDest, $s->turno_destinatario);
        } else {
            $this->ponerSolo($sol, $fDest, 'libre');
            $this->ponerSolo($dest, $fSol, 'libre');
            $this->ponerSolo($sol, $fSol, $s->turno_solicitante);
            $this->ponerSolo($dest, $fDest, $s->turno_destinatario);
        }
        if ($extraSol) {
            $this->moverVacante($fSol, $s->turno_solicitante, (int) $dest->id, (int) $sol->id);
        }
        if ($extraDest) {
            $this->moverVacante($fDest, $s->turno_destinatario, (int) $sol->id, (int) $dest->id);
        }
    }

    private function diaLabel(string $f, ?string $t): string
    {
        return Fechas::conDia($f).' · '.($t === 'libre' ? 'Libre' : CuadranteMensual::labelTurno($t));
    }

    /** Líneas de detalle para Telegram. */
    private function detalle(object $s, ?string $papel = null): array
    {
        $sol = $this->diaLabel($s->fecha_solicitante, $s->turno_solicitante);
        $dest = $this->diaLabel($s->fecha_destinatario, $s->turno_destinatario);

        return match ($papel) {
            'solicitante' => ["📤 Cedes: {$sol}", "📥 Recibes: {$dest}"],
            'destinatario' => ["📤 Cedes: {$dest}", "📥 Recibes: {$sol}"],
            default => ["🔁 {$sol} ↔ {$dest}"],
        };
    }
}

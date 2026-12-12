<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Turnos extra específicos (turnoEspecificoService.js): horas de una especialidad (VioGén, juicios…)
 * que reporta el agente (pendiente) o asigna el responsable (aprobada). Cuentan para la prioridad.
 */
class TurnoEspecificoService
{
    public const TABLA = 'app_solicitudes_turno_especifico';

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos, private EspecialidadService $esp) {}

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public function nombreEsp(int $id): string
    {
        $e = $this->esp->find($id);

        return $e ? ($e->nombre ?: $e->codigo) : '—';
    }

    /** Admin, supervisor o asignadores configurados: a cualquiera. */
    public function asignaACualquiera(Policia $u): bool
    {
        return ! $u->eliminado && ($u->isAdmin() || $u->isSupervisor() || in_array((int) $u->id, $this->reglas->turnoEspecifico()['asignadoresIds'], true));
    }

    /** … o un responsable a su equipo. */
    public function puedeAsignar(Policia $u): bool
    {
        return $this->asignaACualquiera($u)
            || Policia::query()->where('depende_de_id', $u->id)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->exists();
    }

    private function esResponsable(object $s, Policia $u): bool
    {
        if ($u->isAdmin() || $u->isSupervisor()) {
            return true;
        }
        $sol = Policia::find($s->solicitante_id);

        return $sol && ! $sol->isAdmin() && (int) $sol->depende_de_id === (int) $u->id;
    }

    public function puedeAprobar(object $s, Policia $u): bool
    {
        return $s->estado === 'pendiente_aprobacion'
            && (int) $s->solicitante_id !== (int) $u->id
            && $this->esResponsable($s, $u);
    }

    public function puedeCancelar(object $s, Policia $u): bool
    {
        if (! in_array($s->estado, Ausencias::ACTIVOS, true)) {
            return false;
        }
        if ($s->estado === 'aprobada') {
            return $u->isAdmin();
        }

        return (int) $s->solicitante_id === (int) $u->id
            || (int) $s->creado_por_id === (int) $u->id
            || $this->esResponsable($s, $u);
    }

    public function puedeEditar(object $s, Policia $u): bool
    {
        return $s->estado === 'aprobada' && $this->esResponsable($s, $u);
    }

    private function assertEsp(int $pid, int $espId, bool $propia): object
    {
        $e = $espId ? $this->esp->find($espId) : null;
        if (! $espId) {
            throw new ErrorNegocio('Selecciona la especialidad.');
        }
        if (! $e || ! $e->activo) {
            throw new ErrorNegocio('Especialidad no disponible.');
        }
        if (! $this->esp->tiene($pid, $espId)) {
            throw new ErrorNegocio($propia ? 'No tienes asignada esa especialidad.' : 'Ese agente no tiene asignada esa especialidad.');
        }

        return $e;
    }

    private static function fecha(string $f): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha.');
        }

        return $f;
    }

    private static function motivoNo(bool $cuenta, ?string $m): ?string
    {
        $m = trim((string) $m);
        if (! $cuenta && $m === '') {
            throw new ErrorNegocio('Debes indicar el motivo por el que no cuenta para horas extra.');
        }

        return $cuenta ? null : $m;
    }

    /** Plazo de reporte: N horas tras el final del último turno de ese día (+ lo reportado). */
    private function assertPlazo(int $pid, string $f, int $min): void
    {
        $turnos = Jornada::turnosTrabajo($pid, $f);
        if (! $turnos) {
            throw new ErrorNegocio('No tienes turno de trabajo el '.Fechas::corta($f).' para calcular el plazo de reporte.');
        }
        $fin = max(array_map(fn ($t) => Jornada::intervalo($f, $t)[1], $turnos));
        $h = $this->reglas->turnoEspecifico()['maxHorasPlazoSolicitud'];
        $limite = $fin->modify("+{$min} minutes")->modify("+{$h} hours");
        if (new DateTimeImmutable('now', Fechas::tz()) > $limite) {
            throw new ErrorNegocio("Fuera de plazo: solo puedes reportar turnos específicos en las {$h} horas posteriores a la finalización del turno (límite: ".$limite->format('d/m/Y, H:i').').');
        }
    }

    private function insertar(array $fila): int
    {
        $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesTurnoEspecifico');
        DB::table(self::TABLA)->insert(self::columnasExistentes($fila) + ['id' => $id, 'creado_en' => now(), 'actualizado_en' => now()]);

        return $id;
    }

    /**
     * motivo_no_prioridad llega con alter_turno_especifico_motivo_no_prioridad.sql del original.
     * Si la base aún no la tiene, se guarda sin ese dato en vez de fallar.
     */
    private static function columnasExistentes(array $fila): array
    {
        static $hay = null;
        if (array_key_exists('motivo_no_prioridad', $fila)) {
            $hay ??= rescue(fn () => \Illuminate\Support\Facades\Schema::hasColumn(self::TABLA, 'motivo_no_prioridad'), true, false);
            if (! $hay) {
                unset($fila['motivo_no_prioridad']);
            }
        }

        return $fila;
    }

    /** El agente reporta sus horas. Queda pendiente: ni un administrador se la aprueba a sí mismo. */
    public function crear(Policia $u, string $f, int $espId, mixed $horas, mixed $min, ?string $motivo): object
    {
        $f = self::fecha($f);
        if ($f > Fechas::hoy()) {
            throw new ErrorNegocio('No puedes reportar horas en fechas futuras.');
        }
        $e = $this->assertEsp((int) $u->id, $espId, true);
        $minutos = ProlongacionService::minutos($horas, $min);
        $this->assertPlazo((int) $u->id, $f, $minutos);
        $id = ComoUsuario::run($u, fn () => $this->insertar([
            'especialidad_id' => $espId, 'solicitante_id' => $u->id, 'creado_por_id' => $u->id, 'fecha' => $f, 'minutos' => $minutos,
            'motivo' => trim((string) $motivo), 'cuenta_para_prioridad' => true, 'origen' => 'solicitud', 'estado' => 'pendiente_aprobacion',
        ]));
        $num = $u->numero_interno ?: $u->id;
        $txt = "⏳ Nuevo turno extra específico pendiente\nAgente: Nº {$num}\n🏷️ Especialidad: {$e->nombre}\n📅 ".Fechas::conDia($f)."\n⏱️ ".ProlongacionService::duracion($minutos)
            .(trim((string) $motivo) !== '' ? "\n📝 Motivo: ".trim($motivo) : '')."\nPulsa ✅ OK o ❌ Rechazar.\nSi apruebas sin que cuenten las horas, el bot te pedirá el motivo.";
        foreach ($this->avisos->aprobadores((int) $u->id) as $p) {
            $this->avisos->campana((int) $p->id, 'info', "Nuevo turno específico ({$e->nombre}) de Nº {$num}: ".ProlongacionService::duracion($minutos).' el '.Fechas::corta($f).'.', "/turnos-especificos/{$id}", 'turnos-especificos');
            $this->avisos->telegram($p, $txt, 'turnos-especificos', ['inline_keyboard' => [
                [['text' => '✅ OK (no cuenta)', 'callback_data' => "ty|0|{$id}|{$p->id}"], ['text' => '✅ OK (cuenta)', 'callback_data' => "ty|1|{$id}|{$p->id}"]],
                [['text' => '❌ Rechazar', 'callback_data' => "tn|{$id}|{$p->id}"]],
            ]]);
        }

        return $this->find($id);
    }

    /** El responsable asigna horas directamente (aprobadas). */
    public function asignar(Policia $u, int $pid, string $f, int $espId, mixed $horas, mixed $min, ?string $motivo, bool $cuenta, ?string $motivoNo): object
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos específicos.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || $p->activo === false) {
            throw new ErrorNegocio('Agente no encontrado o inactivo.');
        }
        if (! $this->asignaACualquiera($u) && (int) $p->depende_de_id !== (int) $u->id) {
            throw new ErrorNegocio('Solo puedes asignar turnos específicos a tu equipo.');
        }
        $f = self::fecha($f);
        $e = $this->assertEsp($pid, $espId, false);
        $minutos = ProlongacionService::minutos($horas, $min);
        $motivoNo = self::motivoNo($cuenta, $motivoNo);
        $id = ComoUsuario::autorizado($u, fn () => $this->insertar([
            'especialidad_id' => $espId, 'solicitante_id' => $pid, 'creado_por_id' => $u->id, 'fecha' => $f, 'minutos' => $minutos,
            'motivo' => trim((string) $motivo), 'cuenta_para_prioridad' => $cuenta, 'motivo_no_prioridad' => $motivoNo, 'origen' => 'asignacion',
            'estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(),
        ]));
        $this->avisos->campana($pid, 'info', 'Se te han asignado '.ProlongacionService::duracion($minutos)." de {$e->nombre} el ".Fechas::corta($f).'.', "/turnos-especificos/{$id}", 'turnos-especificos');
        $this->avisos->telegram($p, "📌 Se te ha asignado un turno extra específico\n🏷️ {$e->nombre}\n📅 ".Fechas::conDia($f)."\n⏱️ ".ProlongacionService::duracion($minutos)
            ."\n⚖️ Cuenta para horas extra: ".($cuenta ? 'Sí' : 'No')."\n➡️ Cuadrante → Turnos específicos", 'turnos-especificos');

        return $this->find($id);
    }

    public function aprobar(Policia $u, int $id, bool $cuenta, ?string $motivoNo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para aprobar esta solicitud.');
        }
        $motivoNo = self::motivoNo($cuenta, $motivoNo);
        $this->actualizar($u, $id, 'pendiente_aprobacion', ['estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(),
            'cuenta_para_prioridad' => $cuenta, 'motivo_no_prioridad' => $motivoNo]);
        $s = $this->find($id);
        $esp = $this->nombreEsp((int) $s->especialidad_id);
        $this->avisos->campana((int) $s->solicitante_id, 'success', "Tu turno específico ({$esp}) del ".Fechas::corta($s->fecha).' ha sido aprobado.', "/turnos-especificos/{$id}", 'turnos-especificos');
        if ((int) $u->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram(Policia::find($s->solicitante_id), "✅ Tu turno extra específico ha sido aprobado\n🏷️ {$esp}\n📅 ".Fechas::conDia($s->fecha)."\n⏱️ ".ProlongacionService::duracion((int) $s->minutos)
                ."\n⚖️ Cuenta para horas extra: ".($cuenta ? 'Sí' : 'No')."\n➡️ Cuadrante → Turnos específicos", 'turnos-especificos');
        }

        return $s;
    }

    public function rechazar(Policia $u, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para rechazar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo del rechazo.');
        }
        $this->actualizar($u, $id, 'pendiente_aprobacion', ['estado' => 'rechazada', 'rechazada_en' => now(), 'rechazada_por_id' => $u->id, 'motivo_rechazo' => trim($motivo)]);
        $s = $this->find($id);
        $esp = $this->nombreEsp((int) $s->especialidad_id);
        $this->avisos->campana((int) $s->solicitante_id, 'warning', "Tu turno específico ({$esp}) del ".Fechas::corta($s->fecha).' ha sido rechazado. Motivo: '.trim($motivo), "/turnos-especificos/{$id}", 'turnos-especificos');
        $this->avisos->telegram(Policia::find($s->solicitante_id), "❌ Tu turno extra específico ha sido rechazado\n🏷️ {$esp}\n📅 ".Fechas::conDia($s->fecha)."\nMotivo rechazo: ".trim($motivo)."\n➡️ Cuadrante → Turnos específicos", 'turnos-especificos');

        return $s;
    }

    public function cancelar(Policia $u, int $id, string $motivo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeCancelar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para cancelar esta solicitud.');
        }
        if (trim($motivo) === '') {
            throw new ErrorNegocio('Indica el motivo de la cancelación.');
        }
        $this->actualizar($u, $id, $s->estado, ['estado' => 'cancelada', 'motivo_cancelacion' => trim($motivo), 'cancelada_en' => now()]);
        $s = $this->find($id);
        $esp = $this->nombreEsp((int) $s->especialidad_id);
        if ((int) $u->id === (int) $s->solicitante_id) {
            $num = $u->numero_interno ?: $u->id;
            foreach ($this->avisos->aprobadores((int) $u->id) as $p) {
                $this->avisos->campana((int) $p->id, 'warning', "Turno específico ({$esp}) cancelado por el agente Nº {$num} (".Fechas::corta($s->fecha).').', "/turnos-especificos/{$id}", 'turnos-especificos');
            }
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', "Tu turno específico ({$esp}) del ".Fechas::corta($s->fecha).' ha sido cancelado.', "/turnos-especificos/{$id}", 'turnos-especificos');
            $this->avisos->telegram(Policia::find($s->solicitante_id), "🚫 Tu turno extra específico ha sido cancelado\n🏷️ {$esp}\n📅 ".Fechas::conDia($s->fecha)."\nMotivo cancelación: ".trim($motivo)."\n➡️ Cuadrante → Turnos específicos", 'turnos-especificos');
        }

        return $s;
    }

    public function editar(Policia $u, int $id, string $f, int $espId, mixed $horas, mixed $min, ?string $motivo, bool $cuenta, ?string $motivoNo): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para editar este turno específico.');
        }
        $f = self::fecha($f);
        $this->assertEsp((int) $s->solicitante_id, $espId, false);
        $minutos = ProlongacionService::minutos($horas, $min);
        $motivoNo = self::motivoNo($cuenta, $motivoNo);
        $this->actualizar($u, $id, 'aprobada', ['fecha' => $f, 'especialidad_id' => $espId, 'minutos' => $minutos, 'motivo' => trim((string) $motivo),
            'cuenta_para_prioridad' => $cuenta, 'motivo_no_prioridad' => $motivoNo]);
        $this->avisos->campana((int) $s->solicitante_id, 'info', 'Han actualizado tu turno específico del '.Fechas::corta($f).' ('.ProlongacionService::duracion($minutos).').', "/turnos-especificos/{$id}", 'turnos-especificos');

        return $this->find($id);
    }

    private function actualizar(Policia $u, int $id, string $estado, array $cambios): void
    {
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', $estado)->update(self::columnasExistentes($cambios) + ['actualizado_en' => now()]))
            || throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
    }
}

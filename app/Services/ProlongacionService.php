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
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Prolongación de jornada. Quien la comunica la deja pendiente (también un administrador);
 * la aprueba la persona de la que depende. El mando o el responsable puede asignarla ya aprobada.
 * Cuenta para la prioridad de horas extra.
 */
class ProlongacionService
{
    public const TABLA = 'app_solicitudes_prolongacion';

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos) {}

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public static function duracion(int $min): string
    {
        $h = intdiv(max(0, $min), 60);
        $m = max(0, $min) % 60;

        return $h <= 0 ? "{$m} min" : ($m <= 0 ? "{$h} h" : "{$h} h {$m} min");
    }

    public static function minutos(mixed $horas, mixed $minutos): int
    {
        $h = trim(str_replace(',', '.', (string) $horas));
        $m = trim(str_replace(',', '.', (string) $minutos));
        $hN = $h === '' ? 0 : $h;
        $mN = $m === '' ? 0 : $m;
        if (! is_numeric($hN) || $hN < 0) {
            throw new ErrorNegocio('Las horas deben ser un número entre 0 y 16.');
        }
        if (! is_numeric($mN) || $mN < 0) {
            throw new ErrorNegocio('Los minutos deben ser un número entre 0 y 59.');
        }
        if (floor((float) $hN) != $hN) {
            throw new ErrorNegocio('Las horas deben ser un número entero (los minutos van en el otro campo).');
        }
        if (floor((float) $mN) != $mN || $mN >= 60) {
            throw new ErrorNegocio('Los minutos deben ser un número entero entre 0 y 59.');
        }
        if ($hN > 16) {
            throw new ErrorNegocio('Las horas no pueden superar 16. Usa horas + minutos (ej. 6 h y 20 min).');
        }
        $total = (int) $hN * 60 + (int) $mN;
        if ($total <= 0) {
            throw new ErrorNegocio('Indica una duración mayor que cero (puedes poner 0 horas y solo minutos).');
        }
        if ($total > 16 * 60) {
            throw new ErrorNegocio('La prolongación indicada no puede superar 16 horas.');
        }

        return $total;
    }

    private static function turno(?string $t): string
    {
        $n = CuadranteMensual::normalizar(trim((string) $t));
        if (! $n) {
            throw new ErrorNegocio('Debes indicar el turno que se prolonga (día o noche).');
        }
        if (! in_array($n, ['dia', 'noche', 'extra'], true)) {
            throw new ErrorNegocio('Indica un turno de trabajo válido (día o noche).');
        }

        return $n;
    }

    private static function motivo(?string $m): string
    {
        $m = trim((string) $m);
        if (mb_strlen($m) < 5) {
            throw new ErrorNegocio('Indica un motivo (mínimo 5 caracteres).');
        }

        return $m;
    }

    /** Turno del cuadrante que se prolonga (o null si no lo tiene). */
    private function turnoCuadrante(int $pid, string $f, string $turno): ?string
    {
        foreach (Jornada::turnosTrabajo($pid, $f) as $t) {
            if (CuadranteMensual::normalizar($t) === $turno) {
                return $t;
            }
        }

        return null;
    }

    /** El turno más la prolongación no pueden pasar de 16 h seguidas. */
    private function assertMax16(int $pid, string $f, string $turno, int $min): void
    {
        $t = $this->turnoCuadrante($pid, $f, $turno);
        $base = 12 * 60;
        if ($t) {
            [$ini, $fin] = Jornada::intervalo($f, $t);
            $base = intdiv($fin->getTimestamp() - $ini->getTimestamp(), 60);
        }
        if ($base + $min > 16 * 60) {
            $max = max(0, 16 * 60 - $base);
            throw new ErrorNegocio('El turno más la prolongación no pueden superar 16 horas seguidas (en este turno caben como máximo '.self::duracion($max).').');
        }
    }

    /** Plazo: hasta N horas después del final del turno prolongado. */
    private function assertPlazo(int $pid, string $f, string $turno, int $min): void
    {
        $t = $this->turnoCuadrante($pid, $f, $turno)
            ?? throw new ErrorNegocio('No tienes turno de '.CuadranteMensual::labelTurno($turno).' en el cuadrante el '.Fechas::corta($f).'.');
        [$ini, $fin] = Jornada::intervalo($f, $t);
        if (new DateTimeImmutable('now', Fechas::tz()) < $ini) {
            throw new ErrorNegocio('Ese turno todavía no ha empezado: la prolongación se comunica cuando se ha producido.');
        }
        $horas = $this->reglas->prolongacion()['maxHorasPlazoSolicitud'];
        $limite = $fin->modify("+{$min} minutes")->modify("+{$horas} hours");
        if (new DateTimeImmutable('now', Fechas::tz()) > $limite) {
            throw new ErrorNegocio("Fuera de plazo: solo puedes solicitar la prolongación en las {$horas} horas posteriores a la finalización del turno prolongado (límite: ".$limite->format('d/m/Y, H:i').').');
        }
    }

    private function assertSinDuplicado(int $pid, string $f, string $turno, ?int $excluir = null): void
    {
        $hay = DB::table(self::TABLA)->where('solicitante_id', $pid)->where('fecha', $f)->whereIn('estado', Ausencias::ACTIVOS)
            ->when($excluir, fn ($q) => $q->where('id', '!=', $excluir))->get(['turno'])
            ->contains(fn ($x) => CuadranteMensual::normalizar($x->turno) === $turno);
        if ($hay) {
            throw new ErrorNegocio('Duplicado no permitido: ya existe una prolongación activa o pendiente para ese agente en '.Fechas::corta($f).' ('.CuadranteMensual::labelTurno($turno).').');
        }
    }

    /** Admin, supervisor o responsable de algún agente. */
    public function puedeAsignar(Policia $u): bool
    {
        return $u->isAdmin() || $u->isSupervisor()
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

    public function puedeVer(Policia $u, object $s): bool
    {
        return true; // como en la app original: todo el plantel puede consultarlas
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

    public function crear(Policia $u, string $f, string $turno, mixed $horas, mixed $min, string $motivo): object
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha de la prolongación.');
        }
        $minutos = self::minutos($horas, $min);
        $turno = self::turno($turno);
        $motivo = self::motivo($motivo);
        $this->assertMax16((int) $u->id, $f, $turno, $minutos);
        $this->assertPlazo((int) $u->id, $f, $turno, $minutos);
        $this->assertSinDuplicado((int) $u->id, $f, $turno);

        $id = ComoUsuario::run($u, fn () => $this->insertar([
            'solicitante_id' => $u->id, 'creado_por_id' => $u->id, 'fecha' => $f, 'turno' => $turno, 'minutos' => $minutos,
            'motivo' => $motivo, 'cuenta_para_prioridad' => true, 'origen' => 'solicitud', 'estado' => 'pendiente_aprobacion',
        ]));

        $s = $this->find($id);
        $num = $u->numero_interno ?: $u->id;
        $aprobadores = $this->avisos->aprobadores((int) $u->id);
        $texto = "⏳ Nueva prolongación de jornada pendiente\nAgente: Nº {$num}\n📅 ".Fechas::conDia($f).' · '.CuadranteMensual::labelTurno($turno)
            ."\n⏱️ ".self::duracion($minutos)."\n📝 Motivo: {$motivo}\n➡️ Cuadrante → Prolongación de jornada";
        foreach ($aprobadores as $p) {
            $this->avisos->campana((int) $p->id, 'info', "Nueva prolongación de jornada de Nº {$num}: ".self::duracion($minutos).' el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
            $this->avisos->telegram($p, $texto, 'prolongacion', ['inline_keyboard' => [
                [['text' => '✅ OK (no cuenta)', 'callback_data' => "py|0|{$id}|{$p->id}"], ['text' => '✅ OK (cuenta)', 'callback_data' => "py|1|{$id}|{$p->id}"]],
                [['text' => '❌ Rechazar', 'callback_data' => "pn|{$id}|{$p->id}"]],
            ]]);
        }
        $ids = array_map(fn ($p) => (int) $p->id, $aprobadores);
        if ($u->grupo !== null) {
            $comp = Policia::query()->where('grupo', $u->grupo)->where('id', '!=', $u->id)
                ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
                ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))->get()
                ->reject(fn ($p) => in_array((int) $p->id, $ids, true) || strtolower((string) $p->username) === 'admin');
            foreach ($comp as $p) {
                $this->avisos->campana((int) $p->id, 'info', "Tu compañero de grupo Nº {$num} ha solicitado una prolongación de jornada (".self::duracion($minutos).') el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
                if ($this->reglas->telegram()['notifyGrupoProlongacion']) {
                    $this->avisos->telegram($p, "ℹ️ Prolongación de jornada en tu grupo\nNº {$num} · ".Fechas::conDia($f).' · '.self::duracion($minutos), 'prolongacion');
                }
            }
        }

        return $s;
    }

    /** Mando o responsable asigna directamente (queda aprobada). */
    public function asignar(Policia $u, int $pid, string $f, string $turno, mixed $horas, mixed $min, string $motivo, bool $cuenta = true): object
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar prolongaciones de jornada.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || $p->activo === false) {
            throw new ErrorNegocio('Agente no encontrado o inactivo.');
        }
        if (! $u->isAdmin() && ! $u->isSupervisor() && (int) $p->depende_de_id !== (int) $u->id) {
            throw new ErrorNegocio('Solo puedes asignar prolongaciones a tu equipo.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha de la prolongación.');
        }
        $minutos = self::minutos($horas, $min);
        $turno = self::turno($turno);
        $motivo = self::motivo($motivo);
        $this->assertMax16($pid, $f, $turno, $minutos);
        $this->assertSinDuplicado($pid, $f, $turno);

        // Permiso comprobado arriba (también el responsable de equipo, que RLS no contempla).
        $id = ComoUsuario::autorizado($u, fn () => $this->insertar([
            'solicitante_id' => $pid, 'creado_por_id' => $u->id, 'fecha' => $f, 'turno' => $turno, 'minutos' => $minutos,
            'motivo' => $motivo, 'cuenta_para_prioridad' => $cuenta, 'origen' => 'asignacion', 'estado' => 'aprobada',
            'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(),
        ]));
        $this->avisos->campana($pid, 'info', 'Se te ha asignado una prolongación de jornada de '.self::duracion($minutos).' el '.Fechas::corta($f).'.', "/prolongacion/{$id}", 'prolongacion');
        $this->avisos->telegram($p, "📌 Se te ha asignado una prolongación de jornada\n📅 ".Fechas::conDia($f).' · '.CuadranteMensual::labelTurno($turno)
            ."\n⏱️ ".self::duracion($minutos)."\n📝 Motivo: {$motivo}\n➡️ Cuadrante → Prolongación de jornada", 'prolongacion');

        return $this->find($id);
    }

    private function insertar(array $fila): int
    {
        $id = $this->ausencias->siguienteId(self::TABLA, 'solicitudesProlongacion');
        DB::table(self::TABLA)->insert($fila + ['id' => $id, 'creado_en' => now(), 'actualizado_en' => now()]);

        return $id;
    }

    public function aprobar(Policia $u, int $id, bool $cuenta = true): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if ($s->estado !== 'pendiente_aprobacion') {
            throw new ErrorNegocio('El estado de la solicitud no permite esta acción.');
        }
        if (! $this->puedeAprobar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para aprobar esta solicitud.');
        }
        $this->assertSinDuplicado((int) $s->solicitante_id, substr($s->fecha, 0, 10), CuadranteMensual::normalizar($s->turno), $id);
        $this->actualizar($u, $id, 'pendiente_aprobacion', [
            'estado' => 'aprobada', 'aprobada_en' => now(), 'aprobada_por_id' => $u->id, 'aplicada_en' => now(), 'cuenta_para_prioridad' => $cuenta,
        ]);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'success', 'Tu prolongación de jornada del '.Fechas::corta($s->fecha).' ('.self::duracion((int) $s->minutos).') ha sido aprobada.', "/prolongacion/{$id}", 'prolongacion');
        if ((int) $u->id !== (int) $s->solicitante_id) {
            $this->avisos->telegram(Policia::find($s->solicitante_id), "✅ Tu prolongación de jornada ha sido aprobada\n📅 ".Fechas::conDia($s->fecha).' · '.self::duracion((int) $s->minutos)."\n➡️ Cuadrante → Prolongación de jornada", 'prolongacion');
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
        $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu prolongación de jornada del '.Fechas::corta($s->fecha).' ha sido rechazada. Motivo: '.trim($motivo), "/prolongacion/{$id}", 'prolongacion');
        $this->avisos->telegram(Policia::find($s->solicitante_id), "❌ Tu prolongación de jornada ha sido rechazada\n📅 ".Fechas::conDia($s->fecha)."\nMotivo rechazo: ".trim($motivo)."\n➡️ Cuadrante → Prolongación de jornada", 'prolongacion');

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
        $num = Policia::whereKey($s->solicitante_id)->value('numero_interno') ?: $s->solicitante_id;
        if ((int) $u->id === (int) $s->solicitante_id) {
            foreach ($this->avisos->aprobadores((int) $s->solicitante_id) as $p) {
                $this->avisos->campana((int) $p->id, 'warning', "Prolongación cancelada por el agente Nº {$num} (".Fechas::corta($s->fecha).').', "/prolongacion/{$id}", 'prolongacion');
            }
        } else {
            $this->avisos->campana((int) $s->solicitante_id, 'warning', 'Tu prolongación de jornada del '.Fechas::corta($s->fecha).' ha sido cancelada.', "/prolongacion/{$id}", 'prolongacion');
            $this->avisos->telegram(Policia::find($s->solicitante_id), "🚫 Tu prolongación de jornada ha sido cancelada\n📅 ".Fechas::conDia($s->fecha)."\nMotivo: ".trim($motivo), 'prolongacion');
        }

        return $s;
    }

    public function editar(Policia $u, int $id, string $f, string $turno, mixed $horas, mixed $min, string $motivo, bool $cuenta): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeEditar($s, $u)) {
            throw new ErrorNegocio('No tienes permiso para editar esta prolongación.');
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio('Indica la fecha de la prolongación.');
        }
        $minutos = self::minutos($horas, $min);
        $turno = self::turno($turno);
        $motivo = self::motivo($motivo);
        $this->assertMax16((int) $s->solicitante_id, $f, $turno, $minutos);
        $this->assertSinDuplicado((int) $s->solicitante_id, $f, $turno, $id);
        $this->actualizar($u, $id, 'aprobada', ['fecha' => $f, 'turno' => $turno, 'minutos' => $minutos, 'motivo' => $motivo, 'cuenta_para_prioridad' => $cuenta]);
        $s = $this->find($id);
        $this->avisos->campana((int) $s->solicitante_id, 'info', 'Han actualizado tu prolongación del '.Fechas::corta($f).' ('.self::duracion($minutos).').', "/prolongacion/{$id}", 'prolongacion');

        return $s;
    }

    /** Actualiza solo si sigue en el estado esperado (evita pisar un cambio simultáneo). */
    private function actualizar(Policia $u, int $id, string $estadoEsperado, array $cambios): void
    {
        $n = ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', $estadoEsperado)
            ->update($cambios + ['actualizado_en' => now()]));
        if (! $n) {
            throw new ErrorNegocio('La solicitud ha cambiado mientras tanto. Recarga la página.');
        }
    }
}

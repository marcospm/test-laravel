<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Avisos;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use App\Support\Jornada;
use App\Support\Prioridad;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turnos extra en otros municipios (turnoMunicipalService.js): no entran en el cuadrante, pero cuentan
 * horas para la prioridad y se valida la jornada (Art. 1-2) contra el cuadrante local.
 */
class TurnoMunicipalService
{
    public const T = 'turnos_municipales';

    public const I = 'turnos_municipales_inscripciones';

    public function __construct(private TurnoExtraService $local, private Avisos $avisos) {}

    public function puedeCrear(?Policia $u): bool
    {
        return $u && ($u->isAdmin() || $u->isSupervisor());
    }

    public function puedeAsignar(?Policia $u): bool
    {
        return $this->local->puedeAsignar($u);
    }

    public function find(int $id, bool $bloquear = false): ?object
    {
        // Bloqueo consultivo: un agente no puede hacer SELECT … FOR UPDATE (RLS reserva UPDATE a los mandos).
        if ($bloquear) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["turno_municipal|{$id}"]);
        }

        return DB::table(self::T)->where('id', $id)->first();
    }

    public function inscripciones(int $turnoId): Collection
    {
        return DB::table(self::I)->where('turno_municipal_id', $turnoId)->orderBy('inscrito_en')->orderBy('id')->get();
    }

    public static function estado(object $t, Collection $insc): string
    {
        if (! $t->activo) {
            return 'cerrado';
        }
        if ($t->cubierto_en || ($t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas)) {
            return 'cubierto';
        }

        return 'abierto';
    }

    /** Bloque horario con el que se valida la jornada. */
    private static function bloque(object $t): ?string
    {
        return preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_inicio) && preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_fin) ? "extra@{$t->hora_inicio}-{$t->hora_fin}" : null;
    }

    private function assertJornada(object $t, Policia $p): void
    {
        $b = self::bloque($t);
        if (! $b) {
            return;
        }
        $f = substr($t->fecha_inicio, 0, 10);
        $fin = substr($t->fecha_fin, 0, 10);
        for ($i = 0; $f <= $fin && $i < 31; $i++) {
            Jornada::assertAlAnadir($p, $f, $b, 'el turno extra de otro municipio');
            $f = (new DateTimeImmutable($f))->modify('+1 day')->format('Y-m-d');
        }
    }

    private static function validarDatos(array $d): array
    {
        $municipio = trim((string) ($d['municipio'] ?? ''));
        if ($municipio === '') {
            throw new ErrorNegocio('Indica el municipio.');
        }
        $ini = (string) ($d['fecha_inicio'] ?? '');
        $fin = (string) ($d['fecha_fin'] ?? '') ?: $ini;
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica fecha de inicio y fin.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha de fin no puede ser anterior a la de inicio.');
        }
        if ((new DateTimeImmutable($fin))->diff(new DateTimeImmutable($ini))->days > 30) {
            throw new ErrorNegocio('Un turno en otro municipio no puede abarcar más de 31 días.');
        }
        $hi = trim((string) ($d['hora_inicio'] ?? ''));
        $hf = trim((string) ($d['hora_fin'] ?? ''));
        if (! preg_match('/^\d{2}:\d{2}$/', $hi) || ! preg_match('/^\d{2}:\d{2}$/', $hf)) {
            throw new ErrorNegocio('Indica hora de inicio y fin (HH:MM).');
        }
        $detalle = trim((string) ($d['detalle'] ?? ''));
        if ($detalle === '') {
            throw new ErrorNegocio('Indica el motivo o detalle del turno extra.');
        }

        return [$municipio, TurnoExtraService::plazas($d['plazas'] ?? null), $ini, $fin, $hi, $hf, $detalle];
    }

    public function crear(Policia $u, array $d): int
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o el supervisor pueden crear turnos extra en otro municipio.');
        }
        [$municipio, $plazas, $ini, $fin, $hi, $hf, $detalle] = self::validarDatos($d);
        $inicio = new DateTimeImmutable("{$ini} {$hi}", Fechas::tz());
        if ($inicio <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('No se puede convocar un turno extra que ya ha empezado.');
        }
        $limite = TurnoExtraService::limite($d['inscripcion_hasta'] ?? null, $inicio);
        $urgente = (bool) ($d['urgente'] ?? false);
        $id = ComoUsuario::run($u, fn () => DB::table(self::T)->insertGetId([
            'municipio' => $municipio, 'plazas' => $plazas, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf,
            'detalle' => $detalle, 'activo' => true, 'inscripcion_hasta' => $limite, 'urgente' => $urgente, 'creado_por_id' => $u->id, 'creado_en' => now(),
        ]));
        $this->anunciar($this->find($id), $plazas, (int) $u->id);

        return $id;
    }

    private function fechas(object $t): string
    {
        $i = substr($t->fecha_inicio, 0, 10);
        $f = substr($t->fecha_fin, 0, 10);

        return $i === $f ? Fechas::conDia($i) : Fechas::conDia($i).' – '.Fechas::corta($f);
    }

    private function anunciar(object $t, ?int $plazasLibres, ?int $excluir, bool $reabierto = false): void
    {
        $urg = (bool) $t->urgente;
        $plz = $plazasLibres === null ? 'sin límite de plazas' : "{$plazasLibres} plaza".($plazasLibres > 1 ? 's' : '');
        $f = substr($t->fecha_inicio, 0, 10);
        $base = ($urg ? '🚨 URGENTE · ' : '').($reabierto ? 'Plaza libre de nuevo en turno extra en otro municipio' : 'Nuevo turno extra en otro municipio')
            ." ({$t->municipio}): ".Fechas::corta($f).($t->fecha_fin !== $t->fecha_inicio ? '–'.Fechas::corta($t->fecha_fin) : '')." ({$plz}).";
        $plantel = Policia::query()->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()->reject(fn ($p) => (int) $p->id === $excluir);
        foreach ($plantel as $p) {
            $this->avisos->campana((int) $p->id, $urg ? 'warning' : 'info', "{$base} Tu turno ese día: ".TurnoExtraService::resumenDia((int) $p->id, $f).'. '.($urg ? 'Se necesita cobertura lo antes posible. Apúntate si puedes.' : 'Apúntate si puedes cubrirlo.'), "/turnos-extra/mun-{$t->id}", 'turnos-extra');
        }
        $lineas = [($urg ? '🚨 URGENTE · ' : '📢 ').($reabierto ? 'Plaza libre · ' : 'Nuevo turno extra · ').$t->municipio];
        if ($urg) {
            $lineas[] = '⚠️ Cobertura urgente: se necesita respuesta lo antes posible.';
        }
        array_push($lineas, '📅 '.$this->fechas($t), "🕒 {$t->hora_inicio} – {$t->hora_fin}", '👥 '.ucfirst($plz));
        if ($t->detalle) {
            $lineas[] = "📝 {$t->detalle}";
        }
        if ($t->inscripcion_hasta) {
            $lineas[] = '⏳ Apúntate hasta: '.(new DateTimeImmutable($t->inscripcion_hasta))->setTimezone(Fechas::tz())->format('d/m/Y H:i');
        }
        $this->avisos->grupo(implode("\n", [...$lineas, '➡️ Entra en Cuadrante → Turnos extra para apuntarte.']));
        $this->avisos->telegramMasivo($plantel->map(fn ($p) => [$p, implode("\n", [...$lineas, '📋 Tu turno ese día: '.TurnoExtraService::resumenDia((int) $p->id, $f), 'Pulsa un botón para apuntarte o declinar:']),
            ['inline_keyboard' => [[['text' => '✅ Apuntarse', 'callback_data' => "y|M|{$t->id}|{$p->id}"], ['text' => '❌ No apuntarse', 'callback_data' => "n|M|{$t->id}|{$p->id}"]]]]])->all(), 'turnos-extra', true);
    }

    public function actualizar(Policia $u, int $id, array $d): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o el supervisor pueden editar este turno extra.');
        }
        [$municipio, $plazas, $ini, $fin, $hi, $hf, $detalle] = self::validarDatos($d);
        $limite = TurnoExtraService::limite($d['inscripcion_hasta'] ?? null, new DateTimeImmutable("{$ini} {$hi}", Fechas::tz()), false);
        [$antes, $asignados] = ComoUsuario::run($u, function () use ($id, $municipio, $plazas, $ini, $fin, $hi, $hf, $detalle, $limite, $d) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno extra en otro municipio no encontrado.');
            $asig = $this->inscripciones($id)->where('estado', 'asignado');
            if ($plazas !== null && $plazas < $asig->count()) {
                throw new ErrorNegocio("Hay {$asig->count()} policía(s) asignado(s). Las plazas no pueden ser menos.");
            }
            $nuevo = (object) ['fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf];
            $cambio = $ini !== substr($t->fecha_inicio, 0, 10) || $fin !== substr($t->fecha_fin, 0, 10) || $hi !== $t->hora_inicio || $hf !== $t->hora_fin;
            if ($cambio) {
                $conf = [];
                foreach ($asig as $i) {
                    try {
                        $this->assertJornada($nuevo, Policia::find($i->policia_id));
                    } catch (ErrorNegocio $e) {
                        $conf[] = '· '.$e->getMessage();
                    }
                }
                if ($conf) {
                    throw new ErrorNegocio("No se puede cambiar fecha/horario: hay agentes asignados con conflicto. Desasígnalos primero.\n".implode("\n", $conf));
                }
            }
            DB::table(self::T)->where('id', $id)->update([
                'municipio' => $municipio, 'plazas' => $plazas, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'hora_inicio' => $hi, 'hora_fin' => $hf,
                'detalle' => $detalle, 'inscripcion_hasta' => $limite, 'urgente' => (bool) ($d['urgente'] ?? false),
            ] + ($plazas !== null ? ['cubierto_en' => null] : []));

            return [$cambio ? $t : null, $asig];
        });
        $t = $this->find($id);
        $this->avisos->campanaPlantel('info', "Turno extra actualizado ({$municipio}): ".Fechas::corta($ini).($fin !== $ini ? '–'.Fechas::corta($fin) : '')." · {$hi}–{$hf}.", "/turnos-extra/mun-{$id}", 'turnos-extra', (int) $u->id);
        $this->avisos->grupo("✏️ Turno extra actualizado · {$municipio}\n📅 ".$this->fechas($t)."\n🕒 {$hi} – {$hf}\n👥 ".($plazas === null ? 'Sin límite de plazas' : "{$plazas} plaza".($plazas > 1 ? 's' : ''))."\n📝 {$detalle}\n➡️ Revisa Cuadrante → Turnos extra.");
        if ($antes) {
            foreach ($asignados as $i) {
                $this->avisos->campana((int) $i->policia_id, 'info', "Han actualizado tu turno extra asignado en {$municipio}: ".Fechas::corta($ini)." {$hi}–{$hf}.", "/turnos-extra/mun-{$id}", 'turnos-extra');
                $this->avisos->telegram(Policia::find($i->policia_id), "✏️ Han modificado tu turno extra asignado\n📍 {$municipio}\n📅 ".Fechas::conDia($ini)."\n🕒 {$hi} – {$hf}\nRevisa el nuevo horario en la app.\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
            }
        }
    }

    /** Cerrar la convocatoria (no admite más inscripciones). */
    public function cerrar(Policia $u, int $id): void
    {
        if (! $this->puedeCrear($u)) {
            throw new ErrorNegocio('Solo el administrador o el supervisor pueden cerrar este turno extra.');
        }
        $t = ComoUsuario::run($u, function () use ($id) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria ya está cerrada.');
            }
            $patch = ['activo' => false];
            if (! $t->prioridad_snapshot) {
                $patch['prioridad_snapshot'] = json_encode($this->snapshot($t));
            }
            DB::table(self::T)->where('id', $id)->update($patch);

            return $t;
        });
        $this->avisos->grupo("🔒 Convocatoria cerrada · {$t->municipio}\n📅 ".$this->fechas($t)."\n🕒 {$t->hora_inicio} – {$t->hora_fin}".($t->detalle ? "\n📝 {$t->detalle}" : '')."\nYa no se admiten más inscripciones.");
    }

    private function snapshot(object $t, ?array $stats = null): array
    {
        $anio = (int) substr($t->fecha_inicio, 0, 4);
        $stats ??= Prioridad::stats($anio);
        $part = [];
        foreach ($this->inscripciones((int) $t->id)->whereIn('estado', ['inscrito', 'asignado', 'rechazado']) as $i) {
            if ($p = Policia::find($i->policia_id)) {
                $part[] = ['policia' => $p, 'ok' => $i->estado !== 'rechazado', 'motivo' => $i->estado === 'rechazado' ? 'Rechazado' : null, 'estado' => $i->estado === 'asignado' ? 'asignado' : 'inscrito'];
            }
        }

        return Prioridad::snapshot($anio, $stats, $part);
    }

    public function inscribirse(Policia $u, int $id): void
    {
        ComoUsuario::run($u, function () use ($u, $id) {
            $t = $this->find($id, true);
            if (! $t || ! $t->activo) {
                throw new ErrorNegocio('Este turno extra en otro municipio no está disponible.');
            }
            $insc = $this->inscripciones($id);
            if (self::estado($t, $insc) === 'cubierto') {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            if (! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                throw new ErrorNegocio('El plazo para apuntarse a este turno extra ha terminado.');
            }
            if (new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) <= new DateTimeImmutable('now', Fechas::tz())) {
                throw new ErrorNegocio('Este turno extra ya ha empezado.');
            }
            $ya = $insc->firstWhere('policia_id', $u->id);
            if ($ya && in_array($ya->estado, ['inscrito', 'asignado'], true)) {
                throw new ErrorNegocio('Ya estás apuntado en este turno.');
            }
            if ($ya && $ya->estado === 'rechazado') {
                throw new ErrorNegocio('Tu inscripción a este turno ya fue rechazada.');
            }
            try {
                $this->assertJornada($t, $u);
            } catch (ErrorNegocio $e) {
                throw new ErrorNegocio('No puedes apuntarte a este turno extra: '.rtrim(preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.').'.');
            }
            // La tabla tiene UNIQUE(turno, policía): si se había borrado, se reactiva la fila.
            if ($ya) {
                DB::table(self::I)->where('id', $ya->id)->update(['estado' => 'inscrito', 'inscrito_en' => now(), 'asignado_por_id' => null, 'asignado_en' => null]);
            } else {
                DB::table(self::I)->insert(['turno_municipal_id' => $id, 'policia_id' => $u->id, 'estado' => 'inscrito', 'inscrito_en' => now()]);
            }
        });
    }

    public function cancelarInscripcion(Policia $u, int $id): void
    {
        $ins = DB::table(self::I)->where('turno_municipal_id', $id)->where('policia_id', $u->id)->first();
        if (! $ins || ! in_array($ins->estado, ['inscrito', 'asignado'], true)) {
            throw new ErrorNegocio('No estás apuntado a este turno.');
        }
        if ($ins->estado === 'asignado') {
            $this->desasignar($u, (int) $ins->id);

            return;
        }
        ComoUsuario::run($u, fn () => DB::table(self::I)->where('id', $ins->id)->where('estado', 'inscrito')->update(['estado' => 'cancelado']));
    }

    /** Asignación normal: solo inscritos y por orden de prioridad. */
    public function asignar(Policia $u, int $inscripcionId): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        [$t, $p, $cubierto, $insc] = ComoUsuario::autorizado($u, function () use ($u, $inscripcionId) {
            $ins = DB::table(self::I)->where('id', $inscripcionId)->first() ?? throw new ErrorNegocio('Inscripción no encontrada.');
            $t = $this->find((int) $ins->turno_municipal_id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if ($ins->estado !== 'inscrito') {
                throw new ErrorNegocio('Solo se pueden asignar inscripciones pendientes.');
            }
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria está cerrada.');
            }
            $insc = $this->inscripciones((int) $t->id);
            if (self::estado($t, $insc) === 'cubierto') {
                throw new ErrorNegocio($t->plazas !== null ? "Ya hay {$t->plazas} policía(s) asignado(s) para este turno." : 'Este turno extra ya está cubierto.');
            }
            $p = Policia::find($ins->policia_id);
            if (! $p || $p->eliminado || $p->activo === false) {
                throw new ErrorNegocio('El policía no está activo.');
            }
            $this->assertJornada($t, $p);
            $stats = Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
            $mejor = $this->candidatos($t, $insc, $stats)->first(fn ($c) => $c->ok);
            if ($mejor && (int) $mejor->policia->id !== (int) $p->id) {
                throw new ErrorNegocio('Por prioridad debe asignarse primero a Nº '.($mejor->policia->numero_interno ?: $mejor->policia->id).' (menos horas; si empatan, más antigüedad; si siguen empatados, quien no está en prácticas).');
            }
            DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'inscrito')->update(['estado' => 'asignado', 'asignado_por_id' => $u->id, 'asignado_en' => now()])
                || throw new ErrorNegocio('La inscripción ha cambiado mientras tanto. Recarga la página.');
            $insc = $this->inscripciones((int) $t->id);
            $cubierto = $t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas;
            if ($cubierto) {
                DB::table(self::T)->where('id', $t->id)->update(['prioridad_snapshot' => json_encode($this->snapshot($t, $stats))]);
            }

            return [$t, $p, $cubierto, $insc];
        });
        $this->avisarAsignado($t, $p, false);
        if ($cubierto) {
            $this->avisarCubierto($t, $insc);
        }
    }

    /** Candidatos (inscritos) con elegibilidad y orden de prioridad. */
    public function candidatos(object $t, Collection $insc, ?array $stats = null): Collection
    {
        $stats ??= Prioridad::stats((int) substr($t->fecha_inicio, 0, 4));
        $lista = $insc->where('estado', 'inscrito')->map(function ($i) use ($t, $stats) {
            $p = Policia::find($i->policia_id);
            if (! $p || $p->eliminado || $p->activo === false) {
                return null;
            }
            try {
                $this->assertJornada($t, $p);
                $ok = true;
                $motivo = null;
            } catch (ErrorNegocio $e) {
                $ok = false;
                $motivo = preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage());
            }

            return (object) ['inscripcion' => $i, 'policia' => $p, 'ok' => $ok, 'motivo' => $motivo, 'stats' => $stats[(int) $p->id] ?? Prioridad::vacio()];
        })->filter();
        $eleg = $lista->filter(fn ($c) => $c->ok)->sort(fn ($a, $b) => Prioridad::comparar($a->policia, $b->policia, $stats))->values();

        return $eleg->concat($lista->reject(fn ($c) => $c->ok)->values());
    }

    /** Urgencia: cualquier agente, sin orden de prioridad; con $forzar, aunque choque con la jornada o no queden plazas. */
    public function asignarManual(Policia $u, int $id, int $pid, bool $forzar = false): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        [$t, $p] = ComoUsuario::autorizado($u, function () use ($u, $id, $pid, $forzar) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria está cerrada.');
            }
            $p = Policia::find($pid);
            if (! $p || $p->eliminado || $p->activo === false) {
                throw new ErrorNegocio('El policía no está activo.');
            }
            $insc = $this->inscripciones($id);
            $ya = $insc->firstWhere('policia_id', $pid);
            if ($ya && $ya->estado === 'asignado') {
                throw new ErrorNegocio('Ese agente ya está asignado a este turno.');
            }
            if (! $forzar && $t->cubierto_en) {
                throw new ErrorNegocio('Este turno extra ya está cubierto. Marca «Asignar igualmente» para añadirlo por urgencia.');
            }
            if (! $forzar && $t->plazas !== null && $insc->where('estado', 'asignado')->count() >= (int) $t->plazas) {
                throw new ErrorNegocio("Ya hay {$t->plazas} policía(s) asignado(s). Marca «Asignar igualmente» para añadir una plaza más por urgencia.");
            }
            try {
                $this->assertJornada($t, $p);
            } catch (ErrorNegocio $e) {
                if (! $forzar) {
                    throw new ErrorNegocio($e->getMessage().' Marca «Asignar igualmente» para hacerlo por urgencia.');
                }
                Log::notice('Turno municipal asignado por urgencia saltando la jornada', ['turno' => $id, 'agente' => $pid, 'por' => $u->id]);
            }
            $datos = ['estado' => 'asignado', 'asignado_por_id' => $u->id, 'asignado_en' => now()];
            $ya ? DB::table(self::I)->where('id', $ya->id)->update($datos)
                : DB::table(self::I)->insert($datos + ['turno_municipal_id' => $id, 'policia_id' => $pid, 'inscrito_en' => now()]);

            return [$t, $p];
        });
        $this->avisarAsignado($t, $p, true);
    }

    private function avisarAsignado(object $t, Policia $p, bool $urgencia): void
    {
        $this->avisos->campana((int) $p->id, 'success', ($urgencia ? 'Te han asignado por urgencia el turno extra en ' : 'Te han asignado el turno extra en otro municipio de ')."{$t->municipio} (".Fechas::corta($t->fecha_inicio).').', "/turnos-extra/mun-{$t->id}", 'turnos-extra');
        $this->avisos->telegram($p, "✅ Te han asignado un turno extra\n📍 {$t->municipio}\n📅 ".Fechas::conDia($t->fecha_inicio)."\n🕒 {$t->hora_inicio} – {$t->hora_fin}\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
    }

    private function avisarCubierto(object $t, Collection $insc): void
    {
        $nums = $insc->where('estado', 'asignado')->map(fn ($i) => Policia::whereKey($i->policia_id)->value('numero_interno') ?: "#{$i->policia_id}")->implode(', ');
        $this->avisos->grupo("✅ Turno extra cubierto · {$t->municipio}\n📅 ".$this->fechas($t)."\n🕒 {$t->hora_inicio} – {$t->hora_fin}\n👮 Asignados: {$nums}");
    }

    /** Convocatoria sin número de plazas: se da por cubierta a mano. */
    public function cubrir(Policia $u, int $id): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para cubrir turnos extra.');
        }
        [$t, $insc] = ComoUsuario::autorizado($u, function () use ($id) {
            $t = $this->find($id, true) ?? throw new ErrorNegocio('Turno no encontrado.');
            if (! $t->activo) {
                throw new ErrorNegocio('Esta convocatoria está cerrada.');
            }
            if ($t->plazas !== null) {
                throw new ErrorNegocio('Este turno tiene plazas fijas: se cubre al asignar todas las plazas.');
            }
            if ($t->cubierto_en) {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            DB::table(self::T)->where('id', $id)->update(['cubierto_en' => now(), 'prioridad_snapshot' => json_encode($this->snapshot($t))]);

            return [$t, $this->inscripciones($id)];
        });
        $this->avisarCubierto($t, $insc);
    }

    /** Quita una asignación (mando, o el propio agente antes de empezar). */
    public function desasignar(Policia $u, int $inscripcionId): void
    {
        $ins = DB::table(self::I)->where('id', $inscripcionId)->first() ?? throw new ErrorNegocio('Inscripción no encontrada.');
        if ($ins->estado !== 'asignado') {
            throw new ErrorNegocio('Esta plaza no tiene agente asignado.');
        }
        $propio = (int) $u->id === (int) $ins->policia_id;
        if (! $propio && ! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para desasignar turnos extra.');
        }
        $t = $this->find((int) $ins->turno_municipal_id) ?? throw new ErrorNegocio('Turno no encontrado.');
        if ($propio && ! $this->puedeAsignar($u) && new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('El turno ya ha empezado: pide a un responsable que te desasigne.');
        }
        $t = ComoUsuario::autorizado($u, function () use ($inscripcionId, $propio, $t) {
            $t = $this->find((int) $t->id, true);
            DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'asignado')->update(['estado' => $propio ? 'cancelado' : 'inscrito', 'asignado_por_id' => null, 'asignado_en' => null])
                || throw new ErrorNegocio('La inscripción ha cambiado mientras tanto. Recarga la página.');
            $patch = ['prioridad_snapshot' => null, 'cubierto_en' => null];
            if ($propio && ! TurnoExtraService::plazoAbierto($t->inscripcion_hasta)) {
                $patch['inscripcion_hasta'] = null;
            }
            DB::table(self::T)->where('id', $t->id)->update($patch);

            return $this->find((int) $t->id);
        });
        if (! $propio && ($p = Policia::find($ins->policia_id))) {
            $this->avisos->campana((int) $p->id, 'warning', "Te han desasignado del turno extra en otro municipio de {$t->municipio} (".Fechas::corta($t->fecha_inicio).').', "/turnos-extra/mun-{$t->id}", 'turnos-extra');
            $this->avisos->telegram($p, "↩️ Te han desasignado de un turno extra\n📍 {$t->municipio}\n📅 ".Fechas::conDia($t->fecha_inicio)."\n🕒 {$t->hora_inicio} – {$t->hora_fin}\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
        }
        $insc = $this->inscripciones((int) $t->id);
        $libres = $t->plazas === null ? null : max(0, (int) $t->plazas - $insc->where('estado', 'asignado')->count());
        if ($t->activo && ($libres === null || $libres > 0) && new DateTimeImmutable(substr($t->fecha_inicio, 0, 10)." {$t->hora_inicio}", Fechas::tz()) > new DateTimeImmutable('now', Fechas::tz())) {
            $this->anunciar($t, $libres, (int) $u->id, true);
        }
    }

    public function rechazar(Policia $u, int $inscripcionId): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para rechazar inscripciones.');
        }
        $ins = DB::table(self::I)->where('id', $inscripcionId)->first() ?? throw new ErrorNegocio('Inscripción no encontrada.');
        if ($ins->estado !== 'inscrito') {
            throw new ErrorNegocio('Solo se pueden rechazar inscripciones pendientes.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::I)->where('id', $inscripcionId)->where('estado', 'inscrito')->update(['estado' => 'rechazado']));
        $t = $this->find((int) $ins->turno_municipal_id);
        $this->avisos->campana((int) $ins->policia_id, 'warning', "Tu inscripción al turno extra en otro municipio de {$t->municipio} ha sido rechazada.", "/turnos-extra/mun-{$t->id}", 'turnos-extra');
        $this->avisos->telegram(Policia::find($ins->policia_id), "❌ Inscripción a turno extra rechazada\n📍 {$t->municipio}\n📅 ".$this->fechas($t)."\n🕒 {$t->hora_inicio} – {$t->hora_fin}\nTu inscripción no ha sido seleccionada.\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
    }
}

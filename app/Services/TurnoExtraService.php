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
use App\Support\Prioridad;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Turnos extra de Sa Pobla (turnoExtraService.js). Cada plaza es una fila de app_vacantes; las plazas
 * del mismo día y turno forman una convocatoria («grupo»). Los agentes se apuntan (inscripciones JSON,
 * compatible con el bot de Telegram) y se asigna por prioridad entre los apuntados.
 */
class TurnoExtraService
{
    public const TABLA = 'app_vacantes';

    public function __construct(private Reglas $reglas, private Ausencias $ausencias, private Avisos $avisos) {}

    // ---------------------------------------------------------------- permisos

    /**
     * El aviso del plantel enlaza a crear el turno solo para el admin
     * o quien esté autorizado en Configuraciones. El supervisor lo ve, sin enlace.
     */
    public function puedeEnlaceDotacion(?Policia $u): bool
    {
        if (! $u || $u->eliminado) {
            return false;
        }

        return $u->isAdmin() || in_array((int) $u->id, $this->reglas->turnosExtra()['creadoresIds'], true);
    }

    /** Crear convocatorias: admin, supervisor, autorizados en configuración o quien tenga equipo. */
    public function puedeGestionar(?Policia $u): bool
    {
        if (! $u || $u->eliminado) {
            return false;
        }
        if ($u->isAdmin() || $u->isSupervisor() || in_array((int) $u->id, $this->reglas->turnosExtra()['creadoresIds'], true)) {
            return true;
        }

        return Policia::query()->where('depende_de_id', $u->id)->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->exists();
    }

    /** Asignar / desasignar a terceros: admin, supervisor o autorizados en configuración. */
    public function puedeAsignar(?Policia $u): bool
    {
        return $u && ! $u->eliminado && ($u->isAdmin() || $u->isSupervisor() || in_array((int) $u->id, $this->reglas->turnosExtra()['asignadoresIds'], true));
    }

    /** Editar y eliminar convocatorias: admin o supervisor. */
    public function puedeEliminar(?Policia $u): bool
    {
        return $u && ! $u->eliminado && ($u->isAdmin() || $u->isSupervisor());
    }

    // ---------------------------------------------------------------- lectura

    public static function inscripciones(object $v): array
    {
        $l = is_string($v->inscripciones ?? null) ? json_decode($v->inscripciones, true) : ($v->inscripciones ?? []);

        return is_array($l) ? array_values(array_filter($l, 'is_array')) : [];
    }

    private static function bool(mixed $v): bool
    {
        return $v === true || $v === 't' || $v === 1 || $v === '1';
    }

    /** Convocatoria completa a partir de cualquiera de sus plazas. */
    public function grupo(int $vacanteId, bool $bloquear = false): ?array
    {
        $v = DB::table(self::TABLA)->where('id', $vacanteId)->first();
        if (! $v) {
            return null;
        }

        return $this->grupoDe(substr($v->fecha, 0, 10), (string) $v->turno, $bloquear);
    }

    public function grupoDe(string $fecha, string $turno, bool $bloquear = false): ?array
    {
        $todas = DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->orderBy('id')
            ->when($bloquear, fn ($q) => $q->lockForUpdate())->get();

        return $todas->isEmpty() ? null : $this->armar($todas);
    }

    private function armar(Collection $todas): array
    {
        $pend = $todas->filter(fn ($v) => $v->policia_asignado_id === null && ! self::bool($v->cubierto_manual))->values();
        $asig = $todas->filter(fn ($v) => $v->policia_asignado_id !== null)->values();
        $sinLimite = $todas->contains(fn ($v) => self::bool($v->sin_limite_plazas));
        $manual = $todas->contains(fn ($v) => self::bool($v->cubierto_manual));
        $base = $todas->first();
        $origen = $base->motivo ?: ($base->solicitud_ap_id ? 'AP' : ($base->solicitud_baja_id ? 'Baja' : ($base->solicitud_vacaciones_id ? 'Vacaciones' : 'Necesidad especial')));
        $limite = $todas->first(fn ($v) => $v->inscripcion_hasta)?->inscripcion_hasta;
        $snap = $todas->first(fn ($v) => $v->prioridad_snapshot)?->prioridad_snapshot;

        return [
            'fecha' => substr($base->fecha, 0, 10), 'turno' => (string) $base->turno,
            'vacantes' => $todas, 'pendientes' => $pend, 'asignadas' => $asig,
            'sinLimite' => $sinLimite, 'cubiertoManual' => $manual,
            'urgente' => $todas->contains(fn ($v) => self::bool($v->urgente ?? false)),
            'motivo' => $origen, 'limite' => $limite,
            'plazasTotales' => $sinLimite ? null : $todas->count(),
            'estado' => ($manual || $pend->isEmpty()) ? 'cubierto' : 'abierto',
            'rep' => (int) ($pend->first()->id ?? $asig->first()->id ?? $base->id),
            'creadoPorId' => $base->creado_por_id ? (int) $base->creado_por_id : null,
            'snapshot' => is_string($snap) ? json_decode($snap, true) : $snap,
        ];
    }

    /** Inscritos activos (únicos) de la convocatoria, con su fecha de inscripción. */
    public function inscritos(array $g): Collection
    {
        $vistos = [];
        foreach ($g['pendientes'] as $v) {
            foreach (self::inscripciones($v) as $i) {
                $pid = (int) ($i['policiaId'] ?? 0);
                if ($pid && ($i['estado'] ?? 'inscrito') === 'inscrito' && ! isset($vistos[$pid])) {
                    $vistos[$pid] = $i['inscritoEn'] ?? null;
                }
            }
        }
        if (! $vistos) {
            return collect();
        }
        $ps = Policia::query()->whereIn('id', array_keys($vistos))->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->get()->keyBy('id');

        return collect($vistos)->filter(fn ($_, $pid) => $ps->has($pid))
            ->map(fn ($en, $pid) => (object) ['policia' => $ps[$pid], 'inscritoEn' => $en])->values();
    }

    public function estaInscrito(array $g, int $pid): bool
    {
        return $this->inscritos($g)->contains(fn ($i) => (int) $i->policia->id === $pid);
    }

    public static function plazoAbierto(?string $limite): bool
    {
        if (! $limite) {
            return true;
        }
        $t = strtotime($limite);

        return ! $t || time() <= $t;
    }

    /** «Tu turno ese día» para avisos y selectores. */
    public static function resumenDia(int $pid, string $f): string
    {
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->orderBy('d.id')->get(['d.tipo', 'd.turno']);
        if ($dias->isEmpty()) {
            return 'Sin asignación';
        }
        $txt = ['libre' => 'Libre', 'ap' => 'AP', 'baja' => 'Baja', 'vacaciones' => 'Vacaciones', 'compensacion' => 'Compensación'];

        return $dias->map(fn ($d) => $d->tipo === 'trabajo' ? CuadranteMensual::labelTurno($d->turno) : ($txt[$d->tipo] ?? ucfirst((string) $d->tipo)))->unique()->implode(' · ');
    }

    // ---------------------------------------------------------------- validación

    private static function num(object $p): string
    {
        return (string) ($p->numero_interno ?: ($p->username ?: '#'.$p->id));
    }

    /** Ausencia (aprobada o pendiente) que impide trabajar ese día. */
    private function ausenciaEseDia(int $pid, string $f): ?string
    {
        $tipos = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->where('c.policia_id', $pid)->where('d.fecha', $f)->whereIn('d.tipo', ['ap', 'baja', 'vacaciones', 'compensacion'])->pluck('d.tipo');
        $txt = ['ap' => 'AP', 'baja' => 'baja', 'vacaciones' => 'vacaciones', 'compensacion' => 'compensación'];
        if ($tipos->isNotEmpty()) {
            return $txt[$tipos->first()];
        }
        foreach (['app_solicitudes_baja' => 'baja', 'app_solicitudes_vacaciones' => 'vacaciones'] as $tabla => $label) {
            if (DB::table($tabla)->where('solicitante_id', $pid)->whereIn('estado', Ausencias::ACTIVOS)
                ->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->exists()) {
                return $label;
            }
        }

        return null;
    }

    /**
     * ¿Puede el agente cubrir este turno? ['ok', 'error' (3.ª persona), 'self' (2.ª persona), 'motivo', 'cuadrante'].
     */
    public function validar(string $fecha, string $turno, ?Policia $p): array
    {
        $no = fn (string $motivo, string $self) => ['ok' => false, 'motivo' => $motivo, 'error' => ($p ? 'Nº '.self::num($p).' no puede cubrir este turno extra: ' : '').$motivo.'.', 'self' => $self];
        if (! $p || $p->eliminado || $p->activo === false) {
            return $no('Agente no disponible', 'No puedes apuntarte: tu usuario no está disponible.');
        }
        $n = CuadranteMensual::normalizar($turno);
        if (! in_array($n, ['dia', 'noche', 'extra'], true) || ($n === 'extra' && ! preg_match('/^extra@\d{2}:\d{2}-\d{2}:\d{2}$/', $turno))) {
            return $no('Turno no válido', 'No puedes apuntarte: el turno extra no es válido.');
        }
        $tiene = collect(Jornada::turnosTrabajo((int) $p->id, $fecha))->contains(fn ($t) => $n === 'extra' ? $t === $turno : CuadranteMensual::normalizar($t) === $n);
        if ($tiene) {
            return $no('El '.Fechas::corta($fecha).' ya tiene '.CuadranteMensual::labelTurno($turno).' en el cuadrante',
                'No puedes apuntarte a este turno extra: el '.Fechas::corta($fecha).' ya tienes '.CuadranteMensual::labelTurno($turno).' en el cuadrante.');
        }
        if ($aus = $this->ausenciaEseDia((int) $p->id, $fecha)) {
            return $no("El ".Fechas::corta($fecha)." está de {$aus}", "No puedes apuntarte a este turno extra: el ".Fechas::corta($fecha)." estás de {$aus}.");
        }
        try {
            Jornada::assertAlAnadir($p, $fecha, $turno, 'el turno extra');
        } catch (ErrorNegocio $e) {
            $m = rtrim(preg_replace('/^Nº [^:]+:\s*/u', '', $e->getMessage()), '.');

            return $no($m, "No puedes apuntarte a este turno extra: {$m}.");
        }
        $cuad = DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->orderBy('id')->value('id');
        if (! $cuad) {
            return $no('Sin cuadrante vigente el '.Fechas::corta($fecha), 'No puedes apuntarte: no tienes cuadrante vigente el '.Fechas::corta($fecha).'.');
        }

        return ['ok' => true, 'cuadrante' => (int) $cuad];
    }

    /** Inscritos ordenados: elegibles por prioridad y después los no elegibles. */
    public function candidatos(array $g, ?array $stats = null): Collection
    {
        $stats ??= Prioridad::stats((int) substr($g['fecha'], 0, 4));
        $lista = $this->inscritos($g)->filter(fn ($i) => $i->policia->activo !== false && strtolower((string) $i->policia->username) !== 'admin')
            ->map(function ($i) use ($g, $stats) {
                $val = $this->validar($g['fecha'], $g['turno'], $i->policia);

                return (object) ['policia' => $i->policia, 'inscritoEn' => $i->inscritoEn, 'ok' => $val['ok'], 'motivo' => $val['ok'] ? null : $val['motivo'],
                    'stats' => $stats[(int) $i->policia->id] ?? Prioridad::vacio()];
            });
        $eleg = $lista->filter(fn ($c) => $c->ok)->sort(fn ($a, $b) => Prioridad::comparar($a->policia, $b->policia, $stats))->values();
        $no = $lista->reject(fn ($c) => $c->ok)->sortBy(fn ($c) => str_pad((string) $c->policia->numero_interno, 10, '0', STR_PAD_LEFT))->values();

        return $eleg->concat($no);
    }

    // ---------------------------------------------------------------- inscripción

    public function inscribirse(Policia $u, int $vacanteId): void
    {
        if ($u->eliminado || $u->activo === false) {
            throw new ErrorNegocio('Usuario no válido.');
        }
        ComoUsuario::run($u, function () use ($u, $vacanteId) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if ($g['estado'] === 'cubierto') {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            if ($g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $u->id)) {
                throw new ErrorNegocio('Ya estás asignado a este turno extra.');
            }
            if ($this->estaInscrito($g, (int) $u->id)) {
                throw new ErrorNegocio('Ya estás apuntado a este turno extra.');
            }
            if (! self::plazoAbierto($g['limite'])) {
                throw new ErrorNegocio('El plazo para apuntarse a este turno extra ha terminado.');
            }
            if (Fechas::inicioTurno($g['fecha'], $g['turno']) <= new DateTimeImmutable('now', Fechas::tz())) {
                throw new ErrorNegocio('Este turno extra ya ha empezado.');
            }
            $val = $this->validar($g['fecha'], $g['turno'], $u);
            if (! $val['ok']) {
                throw new ErrorNegocio($val['self']);
            }
            $ahora = date(DATE_ATOM);
            foreach ($g['pendientes'] as $v) {
                $l = array_values(array_filter(self::inscripciones($v), fn ($i) => (int) ($i['policiaId'] ?? 0) !== (int) $u->id || ($i['estado'] ?? '') === 'asignado'));
                $l[] = ['policiaId' => (int) $u->id, 'estado' => 'inscrito', 'inscritoEn' => $ahora];
                DB::table(self::TABLA)->where('id', $v->id)->update(['inscripciones' => json_encode($l), 'actualizado_en' => now()]);
            }
        });
    }

    public function cancelarInscripcion(Policia $u, int $vacanteId): void
    {
        ComoUsuario::run($u, function () use ($u, $vacanteId) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if (! $this->estaInscrito($g, (int) $u->id)) {
                throw new ErrorNegocio('No estás apuntado a este turno.');
            }
            $this->marcarCancelado($g['pendientes'], (int) $u->id);
        });
    }

    private function marcarCancelado(iterable $vacantes, int $pid, bool $tambienAsignado = false): void
    {
        foreach ($vacantes as $v) {
            $cambio = false;
            $l = array_map(function ($i) use ($pid, $tambienAsignado, &$cambio) {
                $e = $i['estado'] ?? 'inscrito';
                if ((int) ($i['policiaId'] ?? 0) === $pid && ($e === 'inscrito' || ($tambienAsignado && $e !== 'cancelado'))) {
                    $i['estado'] = 'cancelado';
                    $cambio = true;
                }

                return $i;
            }, self::inscripciones($v));
            if ($cambio) {
                DB::table(self::TABLA)->where('id', $v->id)->update(['inscripciones' => json_encode($l), 'actualizado_en' => now()]);
            }
        }
    }

    // ---------------------------------------------------------------- creación

    /** Normaliza el turno pedido: 'dia' | 'noche' (turno12) o 'extra@HH:MM-HH:MM' (rango). */
    public static function turnoDe(string $modalidad, ?string $turno, ?string $hIni, ?string $hFin): string
    {
        if ($modalidad === 'rango') {
            if (! preg_match('/^\d{2}:\d{2}$/', (string) $hIni) || ! preg_match('/^\d{2}:\d{2}$/', (string) $hFin)) {
                throw new ErrorNegocio('Indica hora de inicio y fin (HH:MM).');
            }
            $h = Prioridad::horasEntre($hIni, $hFin);
            if ($h > 16) {
                throw new ErrorNegocio('Un turno extra no puede superar 16 horas (Art. 1).');
            }
            if ($h < 0.5) {
                throw new ErrorNegocio('El rango debe ser de al menos 30 minutos.');
            }

            return "extra@{$hIni}-{$hFin}";
        }
        if ($modalidad !== 'turno12') {
            throw new ErrorNegocio('Elige turno de 12 h o un rango de horas.');
        }
        $t = CuadranteMensual::normalizar((string) $turno);
        if ($t !== 'dia' && $t !== 'noche') {
            throw new ErrorNegocio('El turno debe ser día (06-18) o noche (18-06).');
        }

        return $t;
    }

    /** Plazas: vacío = sin límite; si no, 1..50. */
    public static function plazas(mixed $v): ?int
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        if (! ctype_digit(trim((string) $v)) || (int) $v < 1 || (int) $v > 50) {
            throw new ErrorNegocio('Las plazas deben estar entre 1 y 50, o dejarse vacías (sin límite).');
        }

        return (int) $v;
    }

    /** Plazo de inscripción (datetime-local en hora de Madrid) → ISO, validado contra el inicio del turno. */
    public static function limite(?string $v, DateTimeImmutable $inicio, bool $nuevo = true): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        try {
            $d = new DateTimeImmutable($v, Fechas::tz());
        } catch (\Exception) {
            throw new ErrorNegocio('El plazo para apuntarse no es una fecha válida.');
        }
        if ($d > $inicio) {
            throw new ErrorNegocio('El plazo para apuntarse no puede terminar después de que empiece el turno.');
        }
        if ($nuevo && $d <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('El plazo para apuntarse ya habría terminado.');
        }

        return $d->format(DATE_ATOM);
    }

    /** @return int id de la plaza representativa */
    public function crear(Policia $u, array $d): int
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }
        $fecha = (string) ($d['fecha'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new ErrorNegocio('Indica una fecha válida.');
        }
        $turno = self::turnoDe((string) ($d['modalidad'] ?? ''), $d['turno'] ?? null, $d['hora_inicio'] ?? null, $d['hora_fin'] ?? null);
        $inicio = Fechas::inicioTurno($fecha, $turno);
        if ($inicio <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('No se puede convocar un turno extra que ya ha empezado.');
        }
        $plazas = self::plazas($d['plazas'] ?? null);
        $motivo = trim((string) ($d['motivo'] ?? ''));
        if ($motivo === '') {
            throw new ErrorNegocio('Indica el motivo o detalle del turno extra.');
        }
        $limite = self::limite($d['inscripcion_hasta'] ?? null, $inicio);
        $urgente = (bool) ($d['urgente'] ?? false);

        $ids = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $plazas, $motivo, $limite, $urgente) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["vacantes|{$fecha}|{$turno}"]);
            if (DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->exists()) {
                throw new ErrorNegocio('Ya existe una convocatoria de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'. Edítala para cambiar las plazas.');
            }
            $ids = [];
            for ($i = 0; $i < ($plazas ?? 1); $i++) {
                $ids[] = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $limite, $plazas === null, $urgente);
            }

            return $ids;
        });

        $this->anunciar($fecha, $turno, $plazas, $motivo, $limite, $urgente, $ids[0], (int) $u->id);

        return $ids[0];
    }

    private function insertarPlaza(string $fecha, string $turno, ?string $motivo, ?int $creador, ?string $limite, bool $sinLimite, bool $urgente, array $inscripciones = []): int
    {
        $id = $this->ausencias->siguienteId(self::TABLA, 'vacantes');
        DB::table(self::TABLA)->insert([
            'id' => $id, 'fecha' => $fecha, 'turno' => $turno, 'motivo' => $motivo, 'creado_por_id' => $creador,
            'inscripcion_hasta' => $limite, 'sin_limite_plazas' => $sinLimite, 'cubierto_manual' => false, 'urgente' => $urgente,
            'inscripciones' => json_encode(array_values($inscripciones)), 'creado_en' => now(), 'actualizado_en' => now(),
        ]);

        return $id;
    }

    /** Campana a toda la plantilla + Telegram al grupo y personal con botones «Apuntarse». */
    private function anunciar(string $fecha, string $turno, ?int $plazas, ?string $motivo, ?string $limite, bool $urgente, int $vacanteId, ?int $excluir, bool $reabierto = false): void
    {
        $label = CuadranteMensual::labelTurno($turno);
        $pref = $urgente ? '🚨 URGENTE · ' : '';
        $mot = $motivo ? " · {$motivo}" : '';
        $base = $plazas === null ? "{$pref}Nuevo turno extra (sin límite de plazas): {$label} el ".Fechas::corta($fecha)."{$mot}."
            : ($plazas === 1 ? "{$pref}Nuevo turno extra: {$label} el ".Fechas::corta($fecha)."{$mot}." : "{$pref}{$plazas} turnos extra: {$label} el ".Fechas::corta($fecha)."{$mot}.");
        if ($reabierto) {
            $base = "{$pref}Plaza libre de nuevo en turno extra: {$label} el ".Fechas::corta($fecha)."{$mot}.";
        }
        $suf = $urgente ? 'Se necesita cobertura lo antes posible. Apúntate si puedes.' : 'Apúntate si puedes cubrirlo.';
        $plantel = Policia::query()->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get()
            ->reject(fn ($p) => (int) $p->id === $excluir);
        foreach ($plantel as $p) {
            $this->avisos->campana((int) $p->id, $urgente ? 'warning' : 'info', "{$base} Tu turno ese día: ".self::resumenDia((int) $p->id, $fecha).". {$suf}", "/turnos-extra/local-{$vacanteId}", 'turnos-extra');
        }

        $plz = $plazas === null ? 'Sin límite de plazas' : ($plazas === 1 ? '1 plaza' : "{$plazas} plazas");
        $lineas = [$urgente ? '🚨 URGENTE · Nuevo turno extra · Sa Pobla' : ($reabierto ? '📢 Plaza libre · Turno extra · Sa Pobla' : '📢 Nuevo turno extra · Sa Pobla')];
        if ($urgente) {
            $lineas[] = '⚠️ Cobertura urgente: se necesita respuesta lo antes posible.';
        }
        array_push($lineas, '📅 '.Fechas::conDia($fecha), "🕒 {$label}", "👥 {$plz}");
        if ($motivo) {
            $lineas[] = "📝 {$motivo}";
        }
        if ($limite) {
            $lineas[] = '⏳ Apúntate hasta: '.(new DateTimeImmutable($limite))->setTimezone(Fechas::tz())->format('d/m/Y H:i');
        }
        $this->avisos->grupo(implode("\n", [...$lineas, '➡️ Entra en Cuadrante → Turnos extra para apuntarte.']));
        $lista = $plantel->map(fn ($p) => [$p, implode("\n", [...$lineas, '📋 Tu turno ese día: '.self::resumenDia((int) $p->id, $fecha),
            $urgente ? 'Pulsa un botón para apuntarte o declinar (URGENTE):' : 'Pulsa un botón para apuntarte o declinar:']),
            ['inline_keyboard' => [[['text' => '✅ Apuntarse', 'callback_data' => "y|L|{$vacanteId}|{$p->id}"], ['text' => '❌ No apuntarse', 'callback_data' => "n|L|{$vacanteId}|{$p->id}"]]]]])->all();
        $this->avisos->telegramMasivo($lista, 'turnos-extra', true);
    }

    // ---------------------------------------------------------------- asignación

    /**
     * Asigna una plaza. Normal: solo a apuntados y respetando la prioridad. Manual (urgencia): a cualquier
     * agente; si no cumple la jornada hay que confirmar con $forzar. Si no quedan plazas libres, abre una.
     */
    public function asignar(Policia $u, int $vacanteId, int $pid, bool $manual = false, bool $forzar = false): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para asignar turnos extra.');
        }
        $p = Policia::find($pid);
        if (! $p || $p->eliminado || $p->activo === false) {
            throw new ErrorNegocio('El policía indicado no existe o no está activo.');
        }
        $res = ComoUsuario::autorizado($u, function () use ($u, $vacanteId, $p, $manual, $forzar) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if ($g['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $p->id)) {
                throw new ErrorNegocio('Nº '.self::num($p).' ya está asignado a este turno extra.');
            }
            $stats = Prioridad::stats((int) substr($g['fecha'], 0, 4));
            $candidatos = collect();
            if (! $manual) {
                if ($g['estado'] === 'cubierto') {
                    throw new ErrorNegocio('Este turno extra ya está cubierto.');
                }
                if (! $this->estaInscrito($g, (int) $p->id)) {
                    throw new ErrorNegocio('Solo se puede asignar a alguien que se haya apuntado. Para otro agente usa «Asignar por urgencia».');
                }
                $candidatos = $this->candidatos($g, $stats);
                $primero = $candidatos->first(fn ($c) => $c->ok) ?? throw new ErrorNegocio('No hay inscritos elegibles para este turno.');
                if ((int) $primero->policia->id !== (int) $p->id) {
                    throw new ErrorNegocio('Por prioridad debe asignarse primero a Nº '.self::num($primero->policia).' (menos horas; si empatan, más antigüedad; si siguen empatados, quien no está en prácticas).');
                }
                $val = $this->validar($g['fecha'], $g['turno'], $p);
                if (! $val['ok']) {
                    throw new ErrorNegocio($val['error']);
                }
                $cuad = $val['cuadrante'];
                $plaza = $g['pendientes']->first();
            } else {
                $val = $this->validar($g['fecha'], $g['turno'], $p);
                if (! $val['ok'] && ! $forzar) {
                    throw new ErrorNegocio($val['error'].' Marca «Asignar igualmente» para hacerlo por urgencia.');
                }
                $cuad = $val['cuadrante'] ?? DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $g['fecha'])->where('fecha_fin', '>=', $g['fecha'])->orderBy('id')->value('id');
                if (! $cuad) {
                    throw new ErrorNegocio('Nº '.self::num($p).' no tiene cuadrante vigente el '.Fechas::corta($g['fecha']).'.');
                }
                if (collect(Jornada::turnosTrabajo((int) $p->id, $g['fecha']))->contains($g['turno'])) {
                    throw new ErrorNegocio('Nº '.self::num($p).' ya tiene '.CuadranteMensual::labelTurno($g['turno']).' el '.Fechas::corta($g['fecha']).'.');
                }
                if (! $val['ok']) {
                    Log::notice('Turno extra asignado por urgencia saltando validación', ['vacante' => $vacanteId, 'agente' => $p->id, 'por' => $u->id, 'motivo' => $val['motivo']]);
                }
                $plaza = $g['pendientes']->first();
                if (! $plaza) { // Plaza de urgencia aunque el turno esté cubierto.
                    $base = $g['vacantes']->first();
                    $nid = $this->insertarPlaza($g['fecha'], $g['turno'], $base->motivo, (int) $u->id, $base->inscripcion_hasta, $g['sinLimite'], false);
                    if ($g['cubiertoManual']) { // sigue cubierto: la plaza de urgencia no reabre la convocatoria
                        DB::table(self::TABLA)->where('id', $nid)->update(['cubierto_manual' => true]);
                    }
                    $plaza = DB::table(self::TABLA)->where('id', $nid)->first();
                }
            }

            $this->ponerEnCuadrante((int) $cuad, (int) $p->id, $g['fecha'], $g['turno']);
            $l = self::inscripciones($plaza);
            $hay = false;
            foreach ($l as &$i) {
                if ((int) ($i['policiaId'] ?? 0) === (int) $p->id) {
                    $i['estado'] = 'asignado';
                    $hay = true;
                    if ($manual) {
                        $i['via'] ??= 'urgencia';
                    }
                }
            }
            unset($i);
            if (! $hay) {
                $l[] = ['policiaId' => (int) $p->id, 'estado' => 'asignado', 'inscritoEn' => date(DATE_ATOM)] + ($manual ? ['via' => 'urgencia'] : []);
            }
            DB::table(self::TABLA)->where('id', $plaza->id)->whereNull('policia_asignado_id')->update([
                'policia_asignado_id' => $p->id, 'asignado_por_id' => $u->id, 'asignado_en' => now(), 'inscripciones' => json_encode($l), 'actualizado_en' => now(),
            ]) || throw new ErrorNegocio('La plaza ha cambiado mientras tanto. Recarga la página.');
            // Ya no puede repetir en las demás plazas del mismo turno.
            $this->marcarCancelado($g['pendientes']->reject(fn ($v) => $v->id === $plaza->id), (int) $p->id);

            $g = $this->grupoDe($g['fecha'], $g['turno']);
            if ($g['sinLimite'] && ! $g['cubiertoManual'] && $g['pendientes']->isEmpty()) {
                $act = $this->inscritosActivosDe($g['vacantes']);
                $this->insertarPlaza($g['fecha'], $g['turno'], $g['vacantes']->first()->motivo, $g['creadoPorId'], $g['limite'], true, $g['urgente'], $act);
            }
            $cubierto = ! $g['sinLimite'] && $g['pendientes']->isEmpty();
            if ($cubierto) {
                $this->guardarSnapshot($g, $stats, $candidatos);
            }

            return ['g' => $g, 'cubierto' => $cubierto];
        });

        $g = $res['g'];
        $label = CuadranteMensual::labelTurno($g['turno']);
        $this->avisos->campana($pid, 'success', ($manual ? 'Te han asignado por urgencia un turno extra: ' : 'Te han asignado un turno extra: ')."{$label} el ".Fechas::corta($g['fecha']).'.', "/turnos-extra/local-{$vacanteId}", 'turnos-extra');
        $this->avisos->telegram($p, "✅ Te han asignado un turno extra\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
        if ($res['cubierto']) {
            $nums = $g['asignadas']->map(fn ($v) => self::num(Policia::find($v->policia_asignado_id) ?? (object) ['numero_interno' => null, 'username' => null, 'id' => $v->policia_asignado_id]))->implode(', ');
            $this->avisos->grupo("✅ Turno extra cubierto · Sa Pobla\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}\n👮 Asignados: {$nums}");
        }
    }

    private function inscritosActivosDe(Collection $vacantes): array
    {
        $out = [];
        foreach ($vacantes as $v) {
            foreach (self::inscripciones($v) as $i) {
                $pid = (int) ($i['policiaId'] ?? 0);
                if ($pid && ($i['estado'] ?? 'inscrito') === 'inscrito' && ! isset($out[$pid])) {
                    $out[$pid] = ['policiaId' => $pid, 'estado' => 'inscrito', 'inscritoEn' => $i['inscritoEn'] ?? date(DATE_ATOM)];
                }
            }
        }

        return array_values($out);
    }

    private function guardarSnapshot(array $g, array $stats, ?Collection $candidatos = null): void
    {
        $part = [];
        foreach ($candidatos ?? $this->candidatos($g, $stats) as $c) {
            $part[(int) $c->policia->id] = ['policia' => $c->policia, 'ok' => $c->ok, 'motivo' => $c->motivo, 'estado' => 'inscrito'];
        }
        foreach ($g['asignadas'] as $v) {
            if ($p = Policia::find($v->policia_asignado_id)) {
                $part[(int) $p->id] = ['policia' => $p, 'ok' => true, 'motivo' => null, 'estado' => 'asignado'];
            }
        }
        $snap = Prioridad::snapshot((int) substr($g['fecha'], 0, 4), $stats, array_values($part));
        DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['prioridad_snapshot' => json_encode($snap), 'actualizado_en' => now()]);
    }

    /** Añade el día de trabajo extra (sustituye un «libre» de ese día). */
    private function ponerEnCuadrante(int $cuad, int $pid, string $f, string $turno): void
    {
        DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id'))
            ->where('fecha', $f)->where('tipo', 'libre')->delete();
        DB::table('app_cuadrante_dias')->insert([
            'id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'),
            'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => 'trabajo', 'turno' => $turno, 'actualizado_en' => now(),
        ]);
    }

    /** Quita el día extra; si el agente se queda sin nada ese día, vuelve a «libre». */
    private function quitarDeCuadrante(int $pid, string $f, string $turno): void
    {
        $cuads = DB::table('app_cuadrantes')->where('policia_id', $pid)->select('id');
        $id = DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $f)->where('tipo', 'trabajo')->where('turno', $turno)->orderByDesc('id')->value('id');
        if ($id) {
            DB::table('app_cuadrante_dias')->where('id', $id)->delete();
        }
        if (! DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->where('fecha', $f)->exists()) {
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
            if ($cuad) {
                DB::table('app_cuadrante_dias')->insert(['id' => $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias'), 'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => 'libre', 'turno' => null, 'actualizado_en' => now()]);
            }
        }
    }

    /** Convocatoria sin número de plazas: se da por cubierta a mano. */
    public function cubrir(Policia $u, int $vacanteId): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para cubrir turnos extra.');
        }
        $g = ComoUsuario::autorizado($u, function () use ($vacanteId) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            if (! $g['sinLimite']) {
                throw new ErrorNegocio('Este turno tiene plazas fijas: se cubre al asignar todas las plazas.');
            }
            if ($g['estado'] === 'cubierto') {
                throw new ErrorNegocio('Este turno extra ya está cubierto.');
            }
            $borrar = $g['asignadas']->isNotEmpty() ? $g['pendientes'] : $g['pendientes']->slice(1);
            DB::table(self::TABLA)->whereIn('id', $borrar->pluck('id'))->delete();
            $g = $this->grupoDe($g['fecha'], $g['turno']);
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['cubierto_manual' => true, 'sin_limite_plazas' => true, 'actualizado_en' => now()]);
            $g = $this->grupoDe($g['fecha'], $g['turno']);
            $this->guardarSnapshot($g, Prioridad::stats((int) substr($g['fecha'], 0, 4)));

            return $g;
        });
        $nums = $g['asignadas']->map(fn ($v) => self::num(Policia::find($v->policia_asignado_id)))->implode(', ');
        if ($nums !== '') {
            $this->avisos->grupo("✅ Turno extra cubierto · Sa Pobla\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 ".CuadranteMensual::labelTurno($g['turno'])."\n👮 Asignados: {$nums}");
        }
    }

    /** Quita al agente de la plaza (mando, o el propio agente antes de que empiece el turno). */
    public function desasignar(Policia $u, int $vacanteId): void
    {
        $v = DB::table(self::TABLA)->where('id', $vacanteId)->first() ?? throw new ErrorNegocio('Turno extra no encontrado.');
        if ($v->policia_asignado_id === null) {
            throw new ErrorNegocio('Esta plaza no tiene agente asignado.');
        }
        $pid = (int) $v->policia_asignado_id;
        $propio = (int) $u->id === $pid;
        if (! $propio && ! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para desasignar turnos extra.');
        }
        if ($propio && ! $this->puedeAsignar($u) && Fechas::inicioTurno(substr($v->fecha, 0, 10), $v->turno) <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('El turno ya ha empezado: pide a un responsable que te desasigne.');
        }
        $g = ComoUsuario::autorizado($u, function () use ($vacanteId, $pid, $propio) {
            $g = $this->grupo($vacanteId, true);
            $v = $g['vacantes']->firstWhere('id', $vacanteId);
            if ((int) $v->policia_asignado_id !== $pid) {
                throw new ErrorNegocio('La plaza ha cambiado mientras tanto. Recarga la página.');
            }
            $this->quitarDeCuadrante($pid, $g['fecha'], $g['turno']);
            $l = array_map(function ($i) use ($pid, $propio) {
                if ((int) ($i['policiaId'] ?? 0) === $pid && ($i['estado'] ?? '') === 'asignado') {
                    $i['estado'] = $propio ? 'cancelado' : 'inscrito';
                }

                return $i;
            }, self::inscripciones($v));
            if ($g['sinLimite'] && $g['pendientes']->isNotEmpty()) {
                DB::table(self::TABLA)->where('id', $vacanteId)->delete(); // ya hay una plaza abierta
            } else {
                DB::table(self::TABLA)->where('id', $vacanteId)->update([
                    'policia_asignado_id' => null, 'asignado_por_id' => null, 'asignado_en' => null, 'inscripciones' => json_encode($l), 'actualizado_en' => now(),
                ]);
            }
            $g = $this->grupoDe($g['fecha'], $g['turno']);
            if ($propio) {
                $this->marcarCancelado($g['vacantes'], $pid);
                if (! self::plazoAbierto($g['limite'])) {
                    DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['inscripcion_hasta' => null]);
                }
            }
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['prioridad_snapshot' => null, 'cubierto_manual' => false, 'actualizado_en' => now()]);

            return $this->grupoDe($g['fecha'], $g['turno']);
        });

        $label = CuadranteMensual::labelTurno($g['turno']);
        if (! $propio && ($p = Policia::find($pid))) {
            $this->avisos->campana($pid, 'warning', "Te han desasignado del turno extra {$label} del ".Fechas::corta($g['fecha']).'.', '/turnos-extra', 'turnos-extra');
            $this->avisos->telegram($p, "↩️ Te han desasignado de un turno extra\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}\nEse servicio ya no figura en tu cuadrante.\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
        }
        if ($g['pendientes']->isNotEmpty() && Fechas::inicioTurno($g['fecha'], $g['turno']) > new DateTimeImmutable('now', Fechas::tz())) {
            $this->anunciar($g['fecha'], $g['turno'], $g['sinLimite'] ? null : $g['pendientes']->count(), $g['motivo'], $g['limite'], $g['urgente'], (int) $g['pendientes']->first()->id, (int) $u->id, true);
        }
    }

    /** Elimina toda la convocatoria (desasigna y quita los días del cuadrante). */
    public function eliminar(Policia $u, int $vacanteId): array
    {
        if (! $this->puedeEliminar($u)) {
            throw new ErrorNegocio('Solo el administrador o el supervisor pueden eliminar turnos extra.');
        }
        $g = ComoUsuario::autorizado($u, function () use ($vacanteId) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            foreach ($g['asignadas'] as $v) {
                $this->quitarDeCuadrante((int) $v->policia_asignado_id, $g['fecha'], $g['turno']);
            }
            DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->delete();

            return $g;
        });
        $label = CuadranteMensual::labelTurno($g['turno']);
        foreach ($g['asignadas'] as $v) {
            $this->avisos->campana((int) $v->policia_asignado_id, 'warning', "Se ha eliminado el turno extra {$label} del ".Fechas::corta($g['fecha']).' (estabas asignado).', '/turnos-extra', 'turnos-extra');
            $this->avisos->telegram(Policia::find($v->policia_asignado_id), "↩️ Te han desasignado de un turno extra\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}\nEse servicio ya no figura en tu cuadrante.\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
        }
        $this->avisos->campanaPlantel('warning', "Se ha eliminado el turno extra {$label} del ".Fechas::corta($g['fecha']).'.'.($g['asignadas']->count() ? " ({$g['asignadas']->count()} asignación(es) anulada(s))." : ''), '/turnos-extra', 'turnos-extra', (int) $u->id);
        $this->avisos->grupo("🚫 Turno extra cancelado · Sa Pobla\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}".($g['motivo'] ? "\n📝 {$g['motivo']}" : '')."\nLa convocatoria ha quedado anulada.");

        return ['eliminadas' => $g['vacantes']->count(), 'desasignados' => $g['asignadas']->count()];
    }

    /** Editar fecha, horario, plazas, motivo y plazo (admin / supervisor). */
    public function actualizar(Policia $u, int $vacanteId, array $d): int
    {
        if (! $this->puedeEliminar($u)) {
            throw new ErrorNegocio('Solo el administrador o el supervisor pueden editar turnos extra.');
        }
        $fecha = (string) ($d['fecha'] ?? '');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha)) {
            throw new ErrorNegocio('Indica una fecha válida.');
        }
        $turno = self::turnoDe((string) ($d['modalidad'] ?? ''), $d['turno'] ?? null, $d['hora_inicio'] ?? null, $d['hora_fin'] ?? null);
        $plazas = self::plazas($d['plazas'] ?? null);
        $motivo = trim((string) ($d['motivo'] ?? ''));
        if ($motivo === '') {
            throw new ErrorNegocio('Indica el motivo o detalle del turno extra.');
        }
        $limite = self::limite($d['inscripcion_hasta'] ?? null, Fechas::inicioTurno($fecha, $turno), false);
        $urgente = (bool) ($d['urgente'] ?? false);

        [$g, $rep, $cambioHorario] = ComoUsuario::autorizado($u, function () use ($u, $vacanteId, $fecha, $turno, $plazas, $motivo, $limite, $urgente) {
            $g = $this->grupo($vacanteId, true) ?? throw new ErrorNegocio('Turno extra no encontrado.');
            $cambio = $fecha !== $g['fecha'] || $turno !== $g['turno'];
            if ($cambio && DB::table(self::TABLA)->where('fecha', $fecha)->where('turno', $turno)->exists()) {
                throw new ErrorNegocio('Ya existe otra convocatoria de '.CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'.');
            }
            $nAsig = $g['asignadas']->count();
            if ($plazas !== null && $plazas < $nAsig) {
                throw new ErrorNegocio("Hay {$nAsig} plaza(s) ya asignada(s). No puedes bajar de ese número.");
            }
            if ($cambio && $nAsig) {
                $conflictos = [];
                foreach ($g['asignadas'] as $v) {
                    $p = Policia::find($v->policia_asignado_id);
                    try {
                        $this->assertSustitucion($p, $g['fecha'], $g['turno'], $fecha, $turno);
                    } catch (ErrorNegocio $e) {
                        $conflictos[] = '· '.$e->getMessage();
                    }
                }
                if ($conflictos) {
                    throw new ErrorNegocio("No se puede cambiar fecha/horario: hay agentes asignados con conflicto. Desasígnalos primero y vuelve a editar.\n".implode("\n", $conflictos));
                }
            }
            $ids = $g['vacantes']->pluck('id');
            DB::table(self::TABLA)->whereIn('id', $ids)->update([
                'fecha' => $fecha, 'turno' => $turno, 'motivo' => $motivo, 'inscripcion_hasta' => $limite,
                'sin_limite_plazas' => $plazas === null, 'urgente' => $urgente, 'actualizado_en' => now(),
            ] + ($plazas !== null ? ['cubierto_manual' => false] : []));
            if ($cambio) {
                foreach ($g['asignadas'] as $v) {
                    $pid = (int) $v->policia_asignado_id;
                    $this->quitarDeCuadrante($pid, $g['fecha'], $g['turno']);
                    $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $fecha)->where('fecha_fin', '>=', $fecha)->orderBy('id')->value('id');
                    $this->ponerEnCuadrante((int) $cuad, $pid, $fecha, $turno);
                }
            }
            $g2 = $this->grupoDe($fecha, $turno);
            $objetivo = $plazas === null ? ($g2['cubiertoManual'] ? 0 : 1) : $plazas - $nAsig;
            $pend = $g2['vacantes']->filter(fn ($v) => $v->policia_asignado_id === null)->values();
            if ($pend->count() > $objetivo) {
                DB::table(self::TABLA)->whereIn('id', $pend->slice($objetivo)->pluck('id'))->delete();
            }
            $act = $this->inscritosActivosDe($g2['vacantes']);
            for ($i = $pend->count(); $i < $objetivo; $i++) {
                $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $limite, $plazas === null, $urgente, $act);
            }
            $g2 = $this->grupoDe($fecha, $turno);

            return [$g2, $g2['rep'], $cambio];
        });

        $label = CuadranteMensual::labelTurno($g['turno']);
        $plz = $g['sinLimite'] ? 'sin límite de plazas' : $g['plazasTotales'].' plaza'.($g['plazasTotales'] > 1 ? 's' : '');
        $this->avisos->campanaPlantel('info', "Turno extra actualizado: {$label} el ".Fechas::corta($g['fecha'])." ({$plz}).", "/turnos-extra/local-{$rep}", 'turnos-extra', (int) $u->id);
        $this->avisos->grupo("✏️ Turno extra actualizado · Sa Pobla\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}\n👥 ".ucfirst($plz)."\n📝 {$g['motivo']}\n➡️ Revisa Cuadrante → Turnos extra.");
        if ($cambioHorario) {
            foreach ($g['asignadas'] as $v) {
                $this->avisos->campana((int) $v->policia_asignado_id, 'info', 'Han actualizado tu turno extra asignado al '.Fechas::corta($g['fecha'])." ({$label}).", '/turnos-extra', 'turnos-extra');
                $this->avisos->telegram(Policia::find($v->policia_asignado_id), "✏️ Han modificado tu turno extra asignado\n📅 ".Fechas::conDia($g['fecha'])."\n🕒 {$label}\nRevisa el nuevo horario en la app.\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
            }
        }

        return $rep;
    }

    /** Jornada del agente si su bloque ($f1,$t1) pasa a ser ($f2,$t2). */
    private function assertSustitucion(?Policia $p, string $f1, string $t1, string $f2, string $t2): void
    {
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Agente (asignación inválida: desasígnalo antes)');
        }
        if (! DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $f2)->where('fecha_fin', '>=', $f2)->exists()) {
            throw new ErrorNegocio('Nº '.self::num($p).': sin cuadrante vigente el '.Fechas::corta($f2));
        }
        $pid = (int) $p->id;
        $fechas = [];
        foreach ([$f1, $f2] as $f) {
            for ($i = -2; $i <= 2; $i++) {
                $fechas[] = (new DateTimeImmutable($f))->modify("{$i} day")->format('Y-m-d');
            }
        }
        $fechas = array_values(array_unique($fechas));
        sort($fechas);
        Jornada::assertAgenda(self::num($p), $fechas, function ($f) use ($pid, $f1, $t1, $f2, $t2) {
            $t = Jornada::turnosTrabajo($pid, $f);
            if ($f === $f1 && ($k = array_search($t1, $t, true)) !== false) {
                unset($t[$k]);
            }
            if ($f === $f2) {
                $t[] = $t2;
            }

            return array_values($t);
        });
    }

    /** Art. 13: intercambio entre dos extras ya asignados a agentes distintos. */
    public function intercambiar(Policia $u, int $idA, int $idB): void
    {
        if (! $this->puedeAsignar($u)) {
            throw new ErrorNegocio('No tienes permiso para intercambiar turnos extra.');
        }
        if ($idA === $idB) {
            throw new ErrorNegocio('Selecciona dos turnos extra distintos.');
        }
        [$a, $b] = ComoUsuario::autorizado($u, function () use ($u, $idA, $idB) {
            $rows = DB::table(self::TABLA)->whereIn('id', [$idA, $idB])->lockForUpdate()->get()->keyBy('id');
            $a = $rows[$idA] ?? null;
            $b = $rows[$idB] ?? null;
            if (! $a || ! $b) {
                throw new ErrorNegocio('Turno extra no encontrado.');
            }
            if ($a->policia_asignado_id === null || $b->policia_asignado_id === null) {
                throw new ErrorNegocio('Ambos servicios extraordinarios deben estar asignados.');
            }
            $pa = Policia::find($a->policia_asignado_id);
            $pb = Policia::find($b->policia_asignado_id);
            if ((int) $pa->id === (int) $pb->id) {
                throw new ErrorNegocio('Los dos extras son del mismo agente.');
            }
            $fa = substr($a->fecha, 0, 10);
            $fb = substr($b->fecha, 0, 10);
            foreach ([[$pb, $fa, $a->turno], [$pa, $fb, $b->turno]] as [$p, $f, $t]) {
                $grupo = $this->grupoDe($f, $t);
                if ($grupo['asignadas']->contains(fn ($v) => (int) $v->policia_asignado_id === (int) $p->id)) {
                    throw new ErrorNegocio('Nº '.self::num($p).' ya está asignado a ese turno extra.');
                }
            }
            $this->assertSustitucion($pa, $fa, $a->turno, $fb, $b->turno);
            $this->assertSustitucion($pb, $fb, $b->turno, $fa, $a->turno);
            if ($aus = $this->ausenciaEseDia((int) $pa->id, $fb)) {
                throw new ErrorNegocio('Nº '.self::num($pa)." está de {$aus} el ".Fechas::corta($fb).'.');
            }
            if ($aus = $this->ausenciaEseDia((int) $pb->id, $fa)) {
                throw new ErrorNegocio('Nº '.self::num($pb)." está de {$aus} el ".Fechas::corta($fa).'.');
            }
            $this->quitarDeCuadrante((int) $pa->id, $fa, $a->turno);
            $this->quitarDeCuadrante((int) $pb->id, $fb, $b->turno);
            foreach ([[$pa, $fb, $b->turno], [$pb, $fa, $a->turno]] as [$p, $f, $t]) {
                $cuad = DB::table('app_cuadrantes')->where('policia_id', $p->id)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
                $this->ponerEnCuadrante((int) $cuad, (int) $p->id, $f, $t);
            }
            DB::table(self::TABLA)->where('id', $idA)->update(['policia_asignado_id' => $pb->id, 'asignado_por_id' => $u->id, 'asignado_en' => now(), 'actualizado_en' => now()]);
            DB::table(self::TABLA)->where('id', $idB)->update(['policia_asignado_id' => $pa->id, 'asignado_por_id' => $u->id, 'asignado_en' => now(), 'actualizado_en' => now()]);

            return [[$pa, $fa, $a->turno], [$pb, $fb, $b->turno]];
        });
        foreach ([[$a, $b], [$b, $a]] as [[$p, $fAntes, $tAntes], [, $fDesp, $tDesp]]) {
            $antes = Fechas::conDia($fAntes).' · '.CuadranteMensual::labelTurno($tAntes);
            $desp = Fechas::conDia($fDesp).' · '.CuadranteMensual::labelTurno($tDesp);
            $this->avisos->campana((int) $p->id, 'info', 'Se ha intercambiado tu turno extra del '.Fechas::corta($fAntes).' por el del '.Fechas::corta($fDesp).' (Art. 13).', '/turnos-extra', 'turnos-extra');
            $this->avisos->telegram($p, "🔄 Intercambio de turno extra (Art. 13)\nSe ha intercambiado tu servicio extraordinario.\n• Antes: {$antes}\n• Ahora: {$desp}\n➡️ Cuadrante → Turnos extra", 'turnos-extra');
        }
    }

    // ---------------------------------------------------------------- cobertura de vacaciones

    /**
     * El motivo de una cobertura lleva « · id N» (vacacionesService.js) para saber a quién cubre.
     * En pantalla sobra: se quita al mostrarlo, pero se guarda tal cual.
     */
    public static function motivoVisible(?string $motivo): string
    {
        return trim((string) preg_replace('/\s*·\s*id\s+\d+(?=\s*(?:·|,|$))/iu', '', (string) $motivo));
    }

    private static function cubreA(object $v, object $agente): bool
    {
        $partes = array_map(fn ($x) => trim($x), preg_split('/[,·]/u', (string) $v->motivo));
        if (in_array('id '.$agente->id, array_map('mb_strtolower', $partes), true)) {
            return true;
        }
        if (preg_match('/(?:^|[·,])\s*id\s+\d+/iu', (string) $v->motivo)) {
            return false;
        }
        foreach ($partes as $p) {
            if (trim(preg_replace(['/cobertura por vacaciones/iu', '/^nº\s*/iu'], '', trim($p))) === (string) $agente->numero) {
                return true;
            }
        }

        return false;
    }

    private static function esCoberturaVacaciones(object $v): bool
    {
        return self::esCoberturaDe($v, 'vacaciones');
    }

    /** Plaza publicada para cubrir una ausencia concreta (no un turno extra genérico ni uno cerrado a mano). */
    private static function esCoberturaDe(object $v, string $tipo): bool
    {
        if (self::bool($v->cubierto_manual) && $v->policia_asignado_id === null) {
            return false;
        }
        $motivo = (string) $v->motivo;

        return match ($tipo) {
            'vacaciones' => $v->solicitud_vacaciones_id !== null || str_starts_with($motivo, 'Cobertura por vacaciones'),
            'ap' => $v->solicitud_ap_id !== null || str_starts_with($motivo, 'Cobertura por AP'),
            'compensacion' => str_starts_with($motivo, 'Cobertura por compensación') || str_starts_with($motivo, 'Cobertura por compensacion'),
            default => false,
        };
    }

    /**
     * Vacaciones, AP y compensación ya aplicadas en el cuadrante, de hoy en adelante.
     * Cubierto: ya hay un turno extra publicado para ese agente, día y turno.
     *
     * @return list<array{tipo:string,etiqueta:string,fecha:string,turno:string,agente:object,cubierto:bool,pasado:bool}>
     */
    public function ausenciasPorCubrir(): array
    {
        $hoy = Fechas::hoy();
        $ahora = new DateTimeImmutable('now', Fechas::tz());
        $tipos = ['vacaciones' => 'Vacaciones', 'ap' => 'AP', 'compensacion' => 'Compensación'];
        $dias = DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereIn('d.tipo', array_keys($tipos))
            ->where('d.fecha', '>=', $hoy)
            ->whereIn('d.turno', ['dia', 'noche'])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->get(['d.fecha', 'd.turno', 'd.tipo', 'p.id', 'p.numero_interno', 'p.nombre']);
        $vac = DB::table(self::TABLA)->where('fecha', '>=', $hoy)->get()
            ->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno));
        $out = [];
        $vistos = [];
        foreach ($dias as $d) {
            $fecha = substr($d->fecha, 0, 10);
            $turno = (string) CuadranteMensual::normalizar($d->turno);
            $tipo = (string) $d->tipo;
            if (! isset($tipos[$tipo]) || ! in_array($turno, ['dia', 'noche'], true)) {
                continue;
            }
            $clave = "{$tipo}|{$fecha}|{$turno}|{$d->id}";
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $agente = (object) [
                'id' => (int) $d->id,
                'numero' => (string) ($d->numero_interno ?: $d->id),
                'nombre' => (string) ($d->nombre ?? ''),
            ];
            $cubierto = collect($vac[$fecha.'|'.$turno] ?? [])->contains(
                fn ($v) => self::esCoberturaDe($v, $tipo) && self::cubreA($v, $agente)
            );
            $out[] = [
                'tipo' => $tipo,
                'etiqueta' => $tipos[$tipo],
                'fecha' => $fecha,
                'turno' => $turno,
                'agente' => $agente,
                'cubierto' => $cubierto,
                'pasado' => Fechas::inicioTurno($fecha, $turno) <= $ahora,
            ];
        }
        usort($out, fn ($a, $b) => [$a['fecha'], $a['turno'], str_pad($a['agente']->numero, 10, '0', STR_PAD_LEFT)]
            <=> [$b['fecha'], $b['turno'], str_pad($b['agente']->numero, 10, '0', STR_PAD_LEFT)]);

        return $out;
    }

    /**
     * Se ha deshecho una ausencia aprobada: su cobertura ya no hace falta. Las plazas de ese agente
     * sin nadie asignado se quitan; si alguna ya estaba asignada, se deja y se avisa a quien aprueba
     * al agente para que decida.
     *
     * @param  list<array{0:string,1:string}>  $dias  [fecha, turno]
     */
    public function retirarCoberturas(Policia $u, string $tipo, int $pid, array $dias): void
    {
        $p = Policia::find($pid);
        $agente = (object) ['id' => $pid, 'numero' => (string) ($p?->numero_interno ?: $pid)];
        $etiqueta = ['vacaciones' => 'las vacaciones', 'ap' => 'el AP', 'compensacion' => 'la compensación'][$tipo] ?? 'la ausencia';
        if (! $dias) {
            return;
        }
        // Una sola consulta para saber qué días tienen plazas; solo esos se revisan uno a uno.
        $fechas = array_column($dias, 0);
        $hay = DB::table(self::TABLA)->whereBetween('fecha', [min($fechas), max($fechas)])->get(['fecha', 'turno'])
            ->map(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno))->flip();
        $dias = array_values(array_filter($dias, fn ($d) => isset($hay[$d[0].'|'.$d[1]])));
        foreach ($dias as [$fecha, $turno]) {
            try {
                [$quitadas, $asignadas, $inscritos] = ComoUsuario::autorizado($u, function () use ($fecha, $turno, $tipo, $agente) {
                    DB::select('select pg_advisory_xact_lock(hashtext(?))', ["vacantes|{$fecha}|{$turno}"]);
                    $g = $this->grupoDe($fecha, $turno, true);
                    $mias = $g ? $g['vacantes']->filter(fn ($v) => self::esCoberturaDe($v, $tipo) && self::cubreA($v, $agente)) : collect();
                    $libres = $mias->whereNull('policia_asignado_id');
                    $quedan = $g ? $g['vacantes']->count() - $libres->count() : 0;
                    // Si no queda ninguna plaza en ese día y turno, los apuntados se quedan sin convocatoria: se les avisa.
                    $inscritos = $quedan === 0 ? array_column($this->inscritosActivosDe($libres), 'policiaId') : [];
                    if ($libres->isNotEmpty()) {
                        DB::table(self::TABLA)->whereIn('id', $libres->pluck('id'))->delete();
                    }

                    return [$libres->count(), $mias->whereNotNull('policia_asignado_id')->values(), $inscritos];
                });
            } catch (\Throwable $e) {
                // La ausencia ya está deshecha: un fallo aquí no debe deshacer eso.
                Log::warning('Ausencia deshecha, pero no se pudo quitar su cobertura', ['tipo' => $tipo, 'agente' => $pid, 'fecha' => $fecha, 'error' => $e->getMessage()]);

                continue;
            }
            $label = CuadranteMensual::labelTurno($turno);
            foreach ($inscritos as $i) {
                $this->avisos->campana((int) $i, 'info', "Ya no hace falta cubrir el turno extra {$label} del ".Fechas::corta($fecha).': se ha retirado la convocatoria.', '/turnos-extra', 'turnos-extra');
            }
            foreach ($asignadas as $v) {
                $quien = Policia::find($v->policia_asignado_id);
                $texto = "Se ha deshecho {$etiqueta} del Nº {$agente->numero} del ".Fechas::corta($fecha)." ({$label}), pero su turno extra de cobertura ya está asignado a Nº ".($quien?->numero_interno ?: $v->policia_asignado_id).'. Revisa si sigue haciendo falta.';
                foreach ($this->avisos->aprobadores($pid) as $a) {
                    $this->avisos->campana((int) $a->id, 'warning', $texto, '/turnos-extra/local-'.$v->id, 'turnos-extra');
                }
            }
            if ($quitadas) {
                Log::info('Cobertura retirada al deshacer una ausencia', ['tipo' => $tipo, 'agente' => $pid, 'fecha' => $fecha, 'turno' => $turno, 'plazas' => $quitadas]);
            }
        }
    }

    /** Publica la plaza que cubre una vacación, un AP o un día de compensación ya aprobado. */
    public function publicarCobertura(Policia $u, string $tipo, string $fecha, string $turno, int $pid): int
    {
        if (! $this->puedeEnlaceDotacion($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }

        return $this->crearCobertura($u, $tipo, $fecha, $turno, $pid);
    }

    /** Un turno sugerido por cada servicio de vacaciones aprobado en el periodo (no crea nada). */
    public function sugerenciasVacaciones(string $ini, string $fin): array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ini) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fin)) {
            throw new ErrorNegocio('Indica la fecha de inicio y la de fin.');
        }
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior al inicio.');
        }
        if ((new DateTimeImmutable($fin))->diff(new DateTimeImmutable($ini))->days > 365) {
            throw new ErrorNegocio('El periodo no puede superar 366 días. Hazlo por tramos.');
        }
        $dias = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.tipo', 'vacaciones')->whereBetween('d.fecha', [$ini, $fin])->whereIn('d.turno', ['dia', 'noche'])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->get(['d.fecha', 'd.turno', 'p.id', 'p.numero_interno']);
        $vac = DB::table(self::TABLA)->whereBetween('fecha', [$ini, $fin])->get()->filter(fn ($v) => self::esCoberturaVacaciones($v))
            ->groupBy(fn ($v) => substr($v->fecha, 0, 10).'|'.CuadranteMensual::normalizar($v->turno));
        $out = [];
        $sinId = 0;
        foreach ($dias->groupBy(fn ($d) => substr($d->fecha, 0, 10).'|'.$d->turno)->sortKeys() as $k => $filas) {
            [$f, $t] = explode('|', $k);
            $agentes = $filas->unique('id')->map(fn ($d) => (object) ['id' => (int) $d->id, 'numero' => (string) ($d->numero_interno ?: $d->id)])
                ->sortBy(fn ($a) => str_pad($a->numero, 10, '0', STR_PAD_LEFT))->values();
            $usadas = [];
            foreach ($vac[$k] ?? [] as $v) {
                $a = $agentes->first(fn ($a) => self::cubreA($v, $a));
                $a ? $usadas[$a->id] = true : $sinId++;
            }
            foreach ($agentes as $a) {
                $out[] = ['fecha' => $f, 'turno' => $t, 'agente' => $a, 'publicado' => isset($usadas[$a->id])];
            }
        }

        return ['sugerencias' => $out, 'sinIdentificar' => $sinId];
    }

    /** Publica una plaza para cubrir a un agente de vacaciones (se suma a la convocatoria de ese día y turno si ya existe). */
    public function publicarVacacion(Policia $u, string $fecha, string $turno, int $pid): int
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('No tienes permiso para crear turnos extra.');
        }

        return $this->crearCobertura($u, 'vacaciones', $fecha, $turno, $pid);
    }

    /** Crea la plaza de cobertura y avisa a la plantilla. */
    private function crearCobertura(Policia $u, string $tipo, string $fecha, string $turno, int $pid): int
    {
        $tipos = [
            'vacaciones' => ['dia' => 'vacaciones', 'falta' => 'vacaciones aprobadas', 'motivo' => 'Cobertura por vacaciones'],
            'ap' => ['dia' => 'ap', 'falta' => 'un AP aprobado', 'motivo' => 'Cobertura por AP'],
            'compensacion' => ['dia' => 'compensacion', 'falta' => 'compensación aprobada', 'motivo' => 'Cobertura por compensación'],
        ];
        $cfg = $tipos[$tipo] ?? throw new ErrorNegocio('El turno sugerido no es válido.');
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || ! in_array($turno, ['dia', 'noche'], true)) {
            throw new ErrorNegocio('El turno sugerido no es válido.');
        }
        if (Fechas::inicioTurno($fecha, $turno) <= new DateTimeImmutable('now', Fechas::tz())) {
            throw new ErrorNegocio('Ese turno ya ha empezado.');
        }
        $p = Policia::find($pid);
        $agente = (object) ['id' => $pid, 'numero' => (string) ($p?->numero_interno ?: $pid)];
        [$id, $plazas, $motivo] = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $agente, $tipo, $cfg) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["vacantes|{$fecha}|{$turno}"]);
            $tiene = DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
                ->where('c.policia_id', $agente->id)->where('d.fecha', $fecha)->where('d.tipo', $cfg['dia'])->where('d.turno', $turno)->exists();
            if (! $tiene) {
                throw new ErrorNegocio("El Nº {$agente->numero} no tiene {$cfg['falta']} de ".CuadranteMensual::labelTurno($turno).' el '.Fechas::corta($fecha).'.');
            }
            $g = $this->grupoDe($fecha, $turno, true);
            if ($g && $g['vacantes']->contains(fn ($v) => self::esCoberturaDe($v, $tipo) && self::cubreA($v, $agente))) {
                throw new ErrorNegocio("El turno extra del Nº {$agente->numero} el ".Fechas::corta($fecha).' ya está publicado.');
            }
            $motivo = "{$cfg['motivo']} · Nº {$agente->numero} · id {$agente->id}";
            if (mb_strlen($motivo) > 180) {
                $motivo = "{$cfg['motivo']} · id {$agente->id}";
            }
            $id = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g['limite'] ?? null, false, false, $g ? $this->inscritosActivosDe($g['vacantes']) : []);
            if ($g) {
                DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['sin_limite_plazas' => false, 'cubierto_manual' => false, 'prioridad_snapshot' => null]);
            }

            return [$id, $g ? $g['vacantes']->count() + 1 : 1, $motivo];
        });
        $this->anunciar($fecha, $turno, $plazas, $motivo, null, false, $id, (int) $u->id);

        return $id;
    }

    /** Plaza para cubrir los turnos que tapa un periodo de policía tutor (marca [[PT:id]] para no duplicar). */
    public function publicarCoberturaTutor(Policia $u, Policia $agente, string $fecha, string $turno): ?int
    {
        if (Fechas::inicioTurno($fecha, $turno) <= new DateTimeImmutable('now', Fechas::tz())) {
            return null;
        }
        $marca = "[[PT:{$agente->id}]]";
        $num = $agente->numero_interno ?: $agente->id;
        $r = ComoUsuario::autorizado($u, function () use ($u, $fecha, $turno, $marca, $num) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["vacantes|{$fecha}|{$turno}"]);
            $g = $this->grupoDe($fecha, $turno, true);
            if ($g && $g['vacantes']->contains(fn ($v) => str_contains((string) $v->motivo, $marca))) {
                return null;
            }
            $motivo = "Cobertura por policía tutor · Nº {$num} {$marca}";
            $id = $this->insertarPlaza($fecha, $turno, $motivo, (int) $u->id, $g['limite'] ?? null, false, false, $g ? $this->inscritosActivosDe($g['vacantes']) : []);
            if ($g) {
                DB::table(self::TABLA)->whereIn('id', $g['vacantes']->pluck('id'))->update(['sin_limite_plazas' => false, 'cubierto_manual' => false, 'prioridad_snapshot' => null]);
            }

            return [$id, $g ? $g['vacantes']->count() + 1 : 1, $motivo];
        });
        if (! $r) {
            return null;
        }
        $this->anunciar($fecha, $turno, $r[1], $r[2], null, false, $r[0], (int) $u->id);

        return $r[0];
    }
}

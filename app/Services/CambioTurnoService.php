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
        if ($op) {
            return ['opciones' => $op];
        }
        if ($dias->contains('tipo', 'libre')) {
            return ['opciones' => [], 'mensaje' => 'Ese día es libre ('.Fechas::corta($f).'). El cambio es turno por turno: no se puede ceder ni recibir un día libre.'];
        }

        return ['opciones' => [], 'mensaje' => 'No tiene un turno de trabajo el '.Fechas::corta($f).'.'];
    }

    /**
     * Intercambios que pasarían las mismas reglas que crear() (cambioTurnoSugerencias.js):
     * mismo año, antelación, sin AP/vacaciones/compensación, sin cambio ya autorizado,
     * extra solo contra extra, día libre para recibir el turno y jornada/descanso válidos.
     *
     * @return array{ok: bool, motivo?: string, anio?: int, fecha?: string, turno?: string, turnoLabel?: string, fechaLabel?: string, esExtra?: bool, total?: int, items?: list<array{destinatarioId: int, fecha: string, turno: string, persona: string, fechaLabel: string, turnoLabel: string}>}
     */
    public function sugerir(Policia $sol, string $fecha, string $turno): array
    {
        $fecha = substr($fecha, 0, 10);
        $turno = trim($turno);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) || $turno === '') {
            return ['ok' => false, 'motivo' => 'Elige primero la fecha y el turno que quieres cambiar.'];
        }
        if ($turno === 'libre') {
            return ['ok' => false, 'motivo' => 'No puedes ceder un día libre. Elige un turno de trabajo.'];
        }

        $info = $this->asignaciones((int) $sol->id, $fecha);
        if (! in_array($turno, array_column($info['opciones'], 'value'), true)) {
            return ['ok' => false, 'motivo' => $info['mensaje'] ?? 'Ese día no tienes esa asignación.'];
        }

        $anio = (int) substr($fecha, 0, 4);
        $horas = $this->horasAntelacion();
        try {
            $this->assertAntelacion($fecha, $turno, $horas, 'turno que quieres cambiar');
        } catch (ErrorNegocio $e) {
            return ['ok' => false, 'motivo' => $e->getMessage()];
        }

        $abierta = DB::table(self::TABLA)->where('solicitante_id', $sol->id)
            ->whereIn('estado', ['pendiente_destinatario', 'pendiente_aprobaciones'])
            ->where('fecha_solicitante', $fecha)->where('turno_solicitante', $turno)->exists();
        if ($abierta) {
            return ['ok' => false, 'motivo' => 'Ya tienes una propuesta de cambio abierta para ese turno. Cancélala antes de pedir otra.'];
        }

        $idx = $this->indiceParaSugerencias($anio);
        $solId = (int) $sol->id;
        $claveSol = "{$solId}|{$fecha}";
        if (isset($idx['previo'][$claveSol])) {
            return ['ok' => false, 'motivo' => 'Ya existe un cambio autorizado que afecta al '.Fechas::corta($fecha).' para este agente (Art. 9).'];
        }

        $solExtra = $this->marcadoExtra($idx['extras'], $solId, $fecha, $turno);
        $limite = (new \DateTimeImmutable('now', Fechas::tz()))->modify("+{$horas} hours");
        $items = [];

        $colegas = Policia::query()->where('id', '!=', $solId)
            ->where(fn ($w) => $w->whereNull('eliminado')->orWhere('eliminado', false))
            ->where(fn ($w) => $w->whereNull('activo')->orWhere('activo', true))
            ->whereRaw("lower(coalesce(username,'')) <> 'admin'")
            ->get(['id', 'numero_interno', 'username', 'grupo']);

        foreach ($colegas as $colega) {
            $destId = (int) $colega->id;
            if (isset($idx['bloqueado']["{$destId}|{$fecha}"]) || isset($idx['previo']["{$destId}|{$fecha}"])) {
                continue;
            }
            foreach ($idx['dias'][$destId] ?? [] as $dia) {
                if (isset($idx['bloqueado']["{$solId}|{$dia['fecha']}"]) || isset($idx['previo']["{$solId}|{$dia['fecha']}"])) {
                    continue;
                }
                if ($fecha !== $dia['fecha'] && (! empty($idx['trabajo']["{$solId}|{$dia['fecha']}"]) || ! empty($idx['trabajo']["{$destId}|{$fecha}"]))) {
                    continue;
                }
                foreach ($dia['opciones'] as $turnoDest) {
                    if ($turnoDest === 'libre' || ($dia['fecha'] === $fecha && $turnoDest === $turno)) {
                        continue;
                    }
                    if ($solExtra !== $this->marcadoExtra($idx['extras'], $destId, $dia['fecha'], $turnoDest)) {
                        continue;
                    }
                    if (! $this->cumpleAntelacion($dia['fecha'], $turnoDest, $limite)) {
                        continue;
                    }
                    if (! $this->jornadaTrasIntercambio($solId, $destId, $fecha, $turno, $dia['fecha'], $turnoDest, $idx['trabajo'], self::num($sol), self::num($colega))) {
                        continue;
                    }
                    $num = (string) ($colega->numero_interno ?: $colega->username ?: $colega->id);
                    $items[] = [
                        'destinatarioId' => $destId,
                        'fecha' => $dia['fecha'],
                        'turno' => $turnoDest,
                        'persona' => 'Nº '.$num.($colega->grupo !== null ? ' · Grupo '.$colega->grupo : ''),
                        'fechaLabel' => Fechas::conDia($dia['fecha']),
                        'turnoLabel' => CuadranteMensual::labelTurno($turnoDest),
                        'orden' => $this->ordenTurno($turnoDest),
                        'numero' => $num,
                    ];
                }
            }
        }

        usort($items, fn ($a, $b) => [$a['fecha'], $a['orden'], $a['numero']] <=> [$b['fecha'], $b['orden'], $b['numero']]);
        foreach ($items as &$item) {
            unset($item['orden'], $item['numero']);
        }
        unset($item);

        return [
            'ok' => true,
            'anio' => $anio,
            'fecha' => $fecha,
            'turno' => $turno,
            'turnoLabel' => CuadranteMensual::labelTurno($turno),
            'fechaLabel' => Fechas::conDia($fecha),
            'esExtra' => $solExtra,
            'total' => count($items),
            'items' => $items,
        ];
    }

    /** Agenda del año (y el día anterior/posterior) para calcular sugerencias sin una consulta por candidato. */
    private function indiceParaSugerencias(int $anio): array
    {
        $desde = sprintf('%04d-12-31', $anio - 1);
        $hasta = sprintf('%04d-01-01', $anio + 1);
        $anioIni = sprintf('%04d-01-01', $anio);
        $anioFin = sprintf('%04d-12-31', $anio);
        $bloqueado = [];
        $previo = [];
        $extras = [];
        $trabajo = [];
        $crudas = [];

        $marcar = function (array &$set, $pid, $fecha) {
            $id = (int) $pid;
            $f = substr((string) $fecha, 0, 10);
            if ($id && preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
                $set["{$id}|{$f}"] = true;
            }
        };
        $marcarRango = function (array &$set, $pid, $ini, $fin) use ($marcar) {
            $d = substr((string) $ini, 0, 10);
            $end = substr((string) $fin, 0, 10);
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $end) || $d > $end) {
                return;
            }
            for ($guard = 0; $d <= $end && $guard < 400; $guard++) {
                $marcar($set, $pid, $d);
                $d = (new \DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d');
            }
        };

        foreach (['app_solicitudes_ap', 'app_solicitudes_compensacion'] as $tabla) {
            foreach (DB::table($tabla)->whereIn('estado', Ausencias::ACTIVOS)->whereBetween('fecha', [$desde, $hasta])->get(['solicitante_id', 'fecha']) as $s) {
                $marcar($bloqueado, $s->solicitante_id, $s->fecha);
            }
        }
        foreach (DB::table('app_solicitudes_vacaciones')->whereIn('estado', Ausencias::ACTIVOS)
            ->where('fecha_inicio', '<=', $hasta)->where('fecha_fin', '>=', $desde)->get(['solicitante_id', 'fecha_inicio', 'fecha_fin']) as $s) {
            $marcarRango($bloqueado, $s->solicitante_id, $s->fecha_inicio, $s->fecha_fin);
        }
        foreach (DB::table(self::TABLA)->where('estado', 'aprobada')
            ->where(fn ($q) => $q->whereBetween('fecha_solicitante', [$anioIni, $anioFin])->orWhereBetween('fecha_destinatario', [$anioIni, $anioFin]))
            ->get(['solicitante_id', 'destinatario_id', 'fecha_solicitante', 'fecha_destinatario']) as $s) {
            foreach ([$s->solicitante_id, $s->destinatario_id] as $pid) {
                $marcar($previo, $pid, $s->fecha_solicitante);
                $marcar($previo, $pid, $s->fecha_destinatario);
            }
        }
        foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$anioIni, $anioFin])->get(['policia_asignado_id', 'fecha', 'turno']) as $v) {
            $n = CuadranteMensual::normalizar($v->turno);
            $f = substr((string) $v->fecha, 0, 10);
            if ($n && $n !== 'libre') {
                $extras[(int) $v->policia_asignado_id."|{$f}|{$n}"] = true;
            }
        }

        foreach (DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->whereBetween('d.fecha', [$desde, $hasta])->get(['c.policia_id', 'd.fecha', 'd.tipo', 'd.turno']) as $d) {
            $pid = (int) $d->policia_id;
            $f = substr((string) $d->fecha, 0, 10);
            $key = "{$pid}|{$f}";
            if (in_array($d->tipo, ['ap', 'vacaciones', 'compensacion'], true)) {
                $bloqueado[$key] = true;
            }
            if ($d->tipo === 'libre') {
                $crudas[$key]['libre'] = true;
                $crudas[$key]['turnos'] ??= [];
            }
            if ($d->tipo === 'trabajo' && $d->turno && $d->turno !== 'libre') {
                $crudas[$key]['turnos'][] = (string) $d->turno;
                $crudas[$key]['libre'] ??= false;
                $trabajo[$key][] = (string) $d->turno;
                $n = CuadranteMensual::normalizar($d->turno);
                if ($n === 'extra') {
                    $extras["{$pid}|{$f}|{$n}"] = true;
                }
            }
        }

        $dias = [];
        foreach ($crudas as $key => $slot) {
            if (! str_starts_with(substr($key, strpos($key, '|') + 1), (string) $anio)) {
                continue;
            }
            if (isset($bloqueado[$key]) || isset($previo[$key])) {
                continue;
            }
            $opciones = [];
            $vistos = [];
            foreach ($slot['turnos'] ?? [] as $t) {
                if (isset($vistos[$t])) {
                    continue;
                }
                $vistos[$t] = true;
                $opciones[] = $t;
            }
            usort($opciones, fn ($a, $b) => $this->ordenTurno($a) <=> $this->ordenTurno($b));
            if (! $opciones) {
                continue;
            }
            $sep = strpos($key, '|');
            $dias[(int) substr($key, 0, $sep)][] = ['fecha' => substr($key, $sep + 1), 'opciones' => $opciones];
        }

        return compact('bloqueado', 'previo', 'extras', 'trabajo', 'dias');
    }

    private function marcadoExtra(array $extras, int $pid, string $fecha, string $turno): bool
    {
        $n = CuadranteMensual::normalizar($turno);
        if (! $n || $n === 'libre') {
            return false;
        }

        return $n === 'extra' || isset($extras["{$pid}|{$fecha}|{$n}"]);
    }

    private function cumpleAntelacion(string $fecha, string $turno, \DateTimeImmutable $limite): bool
    {
        try {
            return Fechas::inicioTurno($fecha, $turno === 'libre' ? 'dia' : $turno) >= $limite;
        } catch (ErrorNegocio) {
            return false;
        }
    }

    private function jornadaTrasIntercambio(int $solId, int $destId, string $fSol, string $tSol, string $fDest, string $tDest, array $trabajo, string $numSol, string $numDest): bool
    {
        $overlay = [];
        $poner = function (int $pid, string $f, array $turnos) use (&$overlay) {
            $overlay["{$pid}|{$f}"] = array_values(array_filter($turnos, fn ($t) => $t && $t !== 'libre'));
        };
        $poner($solId, $fSol, []);
        $poner($solId, $fDest, [$tDest]);
        $poner($destId, $fDest, []);
        $poner($destId, $fSol, [$tSol]);
        $sumar = fn (string $f, int $n) => (new \DateTimeImmutable($f))->modify(($n >= 0 ? '+' : '')."{$n} day")->format('Y-m-d');

        try {
            foreach ([[$solId, $numSol], [$destId, $numDest]] as [$pid, $num]) {
                $fechas = [$sumar($fSol, -1), $fSol, $sumar($fSol, 1), $sumar($fDest, -1), $fDest, $sumar($fDest, 1)];
                Jornada::assertAgenda($num, array_values(array_unique($fechas)),
                    fn ($f) => $overlay["{$pid}|{$f}"] ?? ($trabajo["{$pid}|{$f}"] ?? []));
            }

            return true;
        } catch (ErrorNegocio) {
            return false;
        }
    }

    private function ordenTurno(string $turno): int
    {
        return match (CuadranteMensual::normalizar($turno)) {
            'dia' => 6 * 60,
            'noche' => 18 * 60,
            'extra' => preg_match('/^extra@(\d{2}):(\d{2})-/', $turno, $m) ? ((int) $m[1] * 60 + (int) $m[2]) : 19 * 60,
            'libre' => -1,
            default => 99 * 60,
        };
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

    /** Los dos lados son un turno de trabajo. Un día libre no se cede ni se recibe. */
    private function assertTurnoPorTurno(string $tSol, string $tDest): void
    {
        if ($tSol === 'libre' || $tDest === 'libre' || $tSol === '' || $tDest === '') {
            throw new ErrorNegocio('El cambio es turno por turno. Un día libre no se intercambia: tu compañero no puede cederte su día libre ni tú puedes ceder el tuyo.');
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
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $fDest) || ! $tDest) {
            throw new ErrorNegocio('Indica el día y el turno de tu compañero.');
        }
        $this->assertTurnoPorTurno($tSol, $tDest);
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
        if (! in_array($s->estado, ['pendiente_destinatario', 'pendiente_aprobaciones', 'aprobada'], true)) {
            return false;
        }
        if ($s->estado === 'aprobada') {
            return $u->isAdmin();
        }

        return (int) $s->solicitante_id === (int) $u->id || $u->isAdmin();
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
        $this->assertTurnoPorTurno((string) $s->turno_solicitante, (string) $s->turno_destinatario);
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
            $this->assertTurnoPorTurno((string) $s->turno_solicitante, (string) $s->turno_destinatario);
            $this->assertExtrasEmparejados($sol, $fSol, $s->turno_solicitante, $dest, $fDest, $s->turno_destinatario);
            $this->assertLibreDiaQueRecibe($sol, $dest, $fSol, $fDest);
            // Lo que se cede tiene que seguir en el cuadrante (puede haber cambiado desde la solicitud).
            if (! in_array($s->turno_solicitante, Jornada::turnosTrabajo((int) $sol->id, $fSol), true)
                || ! in_array($s->turno_destinatario, Jornada::turnosTrabajo((int) $dest->id, $fDest), true)) {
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

    /** Pendiente: la elimina quien la pidió o un administrador. Aprobada: solo un administrador, y se deshace en el cuadrante. */
    public function cancelar(Policia $u, int $id): object
    {
        $s = $this->find($id) ?? throw new ErrorNegocio('Solicitud no encontrada.');
        if (! $this->puedeCancelar($s, $u)) {
            throw new ErrorNegocio($s->estado === 'aprobada'
                ? 'Solo un administrador puede deshacer un cambio ya aprobado.'
                : 'No tienes permiso para eliminar esta solicitud.');
        }
        if ($s->estado === 'cancelada' || $s->estado === 'rechazada') {
            throw new ErrorNegocio($s->estado === 'cancelada' ? 'Esta solicitud ya está cancelada.' : 'Esta solicitud ya está rechazada; no hace falta cancelarla.');
        }
        $sol = Policia::find($s->solicitante_id);
        $dest = Policia::find($s->destinatario_id);
        $aplicado = false;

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
        $quien = self::num($u);
        $aviso = $aplicado
            ? "Nº {$quien} ha deshecho el cambio de turno y el cuadrante ha vuelto a como estaba."
            : "Nº {$quien} ha eliminado la solicitud de cambio de turno.";
        foreach (array_unique([(int) $sol->id, (int) $dest->id]) as $tid) {
            if ($tid !== (int) $u->id) {
                $this->avisos->campana($tid, 'info', $aviso, "/cambios/{$id}", 'cambios');
            }
        }
        $oficial = $s->aprobacion_supervisor_solicitante_por_id ? (int) $s->aprobacion_supervisor_solicitante_por_id : null;
        if ($oficial && ! in_array($oficial, [(int) $u->id, (int) $sol->id, (int) $dest->id], true)) {
            $this->avisos->campana($oficial, 'warning', $aviso, "/cambios/{$id}", 'cambios');
        }
        if ((int) $dest->id !== (int) $u->id) {
            $this->avisos->telegram($dest, implode("\n", ['🚫 Cambio de turno cancelado', "Nº {$quien} ha cancelado el intercambio.",
                ...$this->detalle($s, 'destinatario'), $aplicado ? 'El cambio ya estaba en el cuadrante y se ha revertido.' : 'Ya no hace falta que la aceptes ni la rechaces.',
                '➡️ Cuadrante → Solicitudes / Cambios']), 'cambios');
        }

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

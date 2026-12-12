<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Lecturas de Supabase para la vista mensual del cuadrante.
 */
class CuadranteRepository
{
    /** $publica: consulta sin sesión (vista.html): sin nombres ni motivos, solo números y turnos. */
    public function vistaMensual(int $year, int $month, string $hoy, bool $publica = false): array
    {
        $nDays = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $mesInicio = sprintf('%04d-%02d-01', $year, $month);
        $mesFin = sprintf('%04d-%02d-%02d', $year, $month, $nDays);

        $dias = DB::table('app_cuadrante_dias as d')
            ->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')
            ->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->whereBetween('d.fecha', [$mesInicio, $mesFin])
            ->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->select([
                'p.id as policia_id',
                'p.numero_interno',
                'c.id as cuadrante_id',
                'c.fecha_inicio',
                'c.fecha_fin',
                DB::raw('COALESCE(c.grupo_id, p.grupo) as grupo_id'),
                'd.fecha',
                'd.tipo',
                'd.turno',
                'p.activo',
            ])
            ->orderBy('d.fecha')
            ->orderBy('d.id')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();

        $ausencias = [];
        foreach (['app_solicitudes_baja' => 'baja', 'app_solicitudes_vacaciones' => 'vacaciones'] as $tabla => $tipo) {
            $rows = DB::table($tabla)
                ->where('estado', 'aprobada')
                ->where('fecha_inicio', '<=', $mesFin)
                ->where('fecha_fin', '>=', $mesInicio)
                ->get(['solicitante_id as policia_id', 'fecha_inicio', 'fecha_fin']);
            foreach ($rows as $r) {
                $ausencias[] = (array) $r + ['tipo' => $tipo];
            }
        }

        // Cap de Policía: subinspectores activos sin grupo (no tienen turno).
        $caps = DB::table('policias')
            ->where('categoria', 'Subinspector')
            ->whereNull('grupo')
            ->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))
            ->get(['id as policia_id', 'numero_interno', 'nombre', 'username'])
            // Fuera la cuenta técnica "admin" (esCuentaAdminSistema en la app original).
            ->reject(fn ($r) => strtolower(trim((string) $r->username)) === 'admin' || strtolower(trim((string) $r->nombre)) === 'admin')
            ->map(fn ($r) => $publica ? ['nombre' => null, 'username' => null] + (array) $r : (array) $r)
            ->values()
            ->all();

        $ultima = DB::table('app_cuadrante_dias')
            ->whereBetween('fecha', [$mesInicio, $mesFin])
            ->max('actualizado_en');

        $vista = CuadranteMensual::build($year, $month, $hoy, $dias, $ausencias, $caps, $this->ordenMiembros());
        $vista['ultimaActualizacion'] = $ultima;
        $this->marcarTutorYAjustes($vista, $mesInicio, $mesFin, $publica);
        $this->marcarServiciosExtra($vista, $mesInicio, $mesFin);
        $this->marcarDotacion($vista, $dias, $ausencias, $mesInicio, $mesFin);

        return $vista;
    }

    /**
     * Plazas de turno extra abiertas (sin asignar y no cerradas a mano), por día.
     * Día y noche van siempre. El extra por horas solo si ese mes hay alguno.
     *
     * @return list<array{turno:string,codigo:string,celdas:array<int,int>}>
     */
    public function filasVacantes(int $year, int $month): array
    {
        $nDays = (int) date('t', mktime(0, 0, 0, $month, 1, $year));
        $ini = sprintf('%04d-%02d-01', $year, $month);
        $fin = sprintf('%04d-%02d-%02d', $year, $month, $nDays);
        $por = ['dia' => [], 'noche' => [], 'extra' => []];
        $hayExtra = false;
        foreach (DB::table('app_vacantes')->whereNull('policia_asignado_id')->whereBetween('fecha', [$ini, $fin])->get(['fecha', 'turno', 'cubierto_manual']) as $v) {
            if (in_array($v->cubierto_manual, [true, 't', 1, '1'], true)) {
                continue;
            }
            $turno = CuadranteMensual::normalizar($v->turno);
            if (! isset($por[$turno])) {
                continue;
            }
            $day = (int) substr((string) $v->fecha, 8, 2);
            $por[$turno][$day] = ($por[$turno][$day] ?? 0) + 1;
            if ($turno === 'extra') {
                $hayExtra = true;
            }
        }
        $out = [];
        foreach ($hayExtra ? ['dia', 'noche', 'extra'] : ['dia', 'noche'] as $turno) {
            $celdas = [];
            for ($d = 1; $d <= $nDays; $d++) {
                $celdas[$d] = $por[$turno][$d] ?? 0;
            }
            $out[] = ['turno' => $turno, 'codigo' => CuadranteMensual::codigo($turno), 'celdas' => $celdas];
        }

        return $out;
    }

    /** Orden de los miembros dentro de cada grupo, guardado en cuadrante_app_state.payload.meta. */
    private function ordenMiembros(): array
    {
        try {
            $payload = DB::table('cuadrante_app_state')->where('id', 1)->value('payload');
            $data = is_string($payload) ? json_decode($payload, true) : (array) $payload;
            $grupos = $data['meta']['gruposCuadrante'] ?? $data['gruposCuadrante'] ?? [];
        } catch (Throwable) {
            return [];
        }

        $orden = [];
        foreach ((array) $grupos as $g) {
            foreach (array_values((array) ($g['miembros'] ?? [])) as $i => $mid) {
                $orden[(int) ($g['id'] ?? 0).':'.(int) $mid] = $i;
            }
        }

        return $orden;
    }

    /**
     * Policía tutor («PT» sobre turnos y libres, no sobre ausencias) y marca de los días ajustados a mano.
     */
    private function marcarTutorYAjustes(array &$vista, string $ini, string $fin, bool $publica = false): void
    {
        $tutor = [];
        try {
            foreach (DB::table('app_policia_tutor')->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->get() as $t) {
                $tutor[(int) $t->policia_id][] = $t;
            }
        } catch (\Throwable $e) {
            report($e);
        }
        $ajustes = [];
        try {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->value('payload');
            $ajustes = (array) ((is_string($raw) ? json_decode($raw, true) : (array) $raw)['meta']['ajustesManuales'] ?? []);
        } catch (\Throwable $e) {
            report($e);
        }
        $mes = substr($ini, 0, 8);
        foreach ($vista['filas'] as &$fila) {
            $pid = (int) $fila['policiaId'];
            foreach ($fila['celdas'] as $day => &$c) {
                if (! $c) {
                    continue;
                }
                $f = $mes.sprintf('%02d', $day);
                foreach ($tutor[$pid] ?? [] as $t) {
                    if ($f >= substr($t->fecha_inicio, 0, 10) && $f <= substr($t->fecha_fin, 0, 10)
                        && ! in_array($c['clase'], ['celda-ap', 'celda-compensacion', 'celda-baja', 'celda-vacaciones'], true)) {
                        $c = ['codigo' => 'PT', 'clase' => 'celda-tutor', 'title' => "Policía tutor {$t->hora_inicio}–{$t->hora_fin}"];
                    }
                }
                if (isset($ajustes["{$pid}|{$f}"]) && ! $publica) {
                    $c['manual'] = true;
                    $c['title'] = ($c['title'] ?? '').' · Ajuste manual'.(! empty($ajustes["{$pid}|{$f}"]['motivo']) ? ': '.$ajustes["{$pid}|{$f}"]['motivo'] : '');
                }
            }
            unset($c);
        }
        unset($fila);
    }

    /**
     * Servicio extraordinario (esServicioExtraordinario del original): el día o la noche que el agente
     * hace porque cubre una plaza de turno extra se marca «D*» / «N*».
     */
    private function marcarServiciosExtra(array &$vista, string $ini, string $fin): void
    {
        $marcas = [];
        try {
            foreach (DB::table('app_vacantes')->whereNotNull('policia_asignado_id')->whereBetween('fecha', [$ini, $fin])->get(['policia_asignado_id', 'fecha', 'turno']) as $v) {
                $t = CuadranteMensual::normalizar($v->turno);
                if (in_array($t, ['dia', 'noche'], true)) {
                    $marcas[(int) $v->policia_asignado_id][(int) substr((string) $v->fecha, 8, 2)][$t] = true;
                }
            }
        } catch (Throwable $e) {
            report($e);

            return;
        }
        if (! $marcas) {
            return;
        }
        foreach ($vista['filas'] as &$fila) {
            foreach ($marcas[(int) $fila['policiaId']] ?? [] as $day => $turnos) {
                $c = &$fila['celdas'][$day];
                if (! $c || str_ends_with((string) $c['codigo'], '*')) {
                    unset($c);

                    continue;
                }
                $turno = $c['codigo'] === 'D' ? 'dia' : ($c['codigo'] === 'N' ? 'noche' : null);
                if ($turno && isset($turnos[$turno])) {
                    $c['codigo'] .= '*';
                    $c['clase'] = trim(($c['clase'] ?? '').' celda-marca-srv');
                    $c['title'] = ($c['title'] ?? '').' (servicio extraordinario)';
                }
                unset($c);
            }
        }
        unset($fila);
    }

    /**
     * Día o Noche con cuadrante programado y menos de 3 policías de servicio.
     * No cuentan AP, vacaciones, baja, compensación ni policía tutor.
     */
    private function marcarDotacion(array &$vista, array $dias, array $ausencias, string $ini, string $fin): void
    {
        $tutor = [];
        try {
            foreach (DB::table('app_policia_tutor')->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->get() as $t) {
                $tutor[(int) $t->policia_id][] = [substr((string) $t->fecha_inicio, 0, 10), substr((string) $t->fecha_fin, 0, 10)];
            }
        } catch (Throwable) {
        }

        $overlay = [];
        foreach ($ausencias as $a) {
            $desde = substr((string) $a['fecha_inicio'], 0, 10);
            $hasta = substr((string) $a['fecha_fin'], 0, 10);
            if ($hasta < $ini || $desde > $fin) {
                continue;
            }
            $d = max($desde, $ini);
            $end = min($hasta, $fin);
            for ($guard = 0; $d <= $end && $guard < 40; $guard++) {
                $overlay[(int) $a['policia_id'].'|'.$d] = true;
                $d = (new \DateTimeImmutable($d))->modify('+1 day')->format('Y-m-d');
            }
        }

        $esTutor = function (int $pid, string $fecha) use ($tutor): bool {
            foreach ($tutor[$pid] ?? [] as [$a, $b]) {
                if ($fecha >= $a && $fecha <= $b) {
                    return true;
                }
            }

            return false;
        };

        $conteo = [];
        $vistos = [];
        foreach ($dias as $dia) {
            $fecha = substr((string) $dia['fecha'], 0, 10);
            $turno = CuadranteMensual::normalizar($dia['turno'] ?? null);
            if (! in_array($turno, ['dia', 'noche'], true) || ($dia['tipo'] ?? '') === 'libre') {
                continue;
            }
            if (in_array($dia['activo'] ?? null, [false, 0, '0', 'f', 'false'], true)) {
                continue;
            }
            $pid = (int) $dia['policia_id'];
            $clave = "{$pid}|{$fecha}|{$turno}";
            if (isset($vistos[$clave])) {
                continue;
            }
            $vistos[$clave] = true;
            $conteo[$fecha][$turno]['programado'] = ($conteo[$fecha][$turno]['programado'] ?? 0) + 1;
            $ausente = in_array($dia['tipo'] ?? '', ['ap', 'vacaciones', 'baja', 'compensacion'], true)
                || (isset($overlay["{$pid}|{$fecha}"]) && ! in_array($dia['tipo'] ?? '', ['ap', 'compensacion'], true));
            if (! $ausente && ($dia['tipo'] ?? '') === 'trabajo' && ! $esTutor($pid, $fecha)) {
                $conteo[$fecha][$turno]['disponibles'] = ($conteo[$fecha][$turno]['disponibles'] ?? 0) + 1;
            }
        }

        foreach ($vista['columnas'] as &$col) {
            $partes = [];
            foreach (['dia' => 'Día', 'noche' => 'Noche'] as $turno => $label) {
                $info = $conteo[$col['fecha']][$turno] ?? null;
                if (! $info || ($info['programado'] ?? 0) < 1) {
                    continue;
                }
                $disponibles = $info['disponibles'] ?? 0;
                if ($disponibles < 3) {
                    $partes[] = ['turno' => $turno, 'label' => $label, 'disponibles' => $disponibles, 'minimo' => 3];
                }
            }
            $col['dotacion'] = [
                'partes' => $partes,
                'texto' => implode(' · ', array_map(fn ($p) => "{$p['label']}: {$p['disponibles']} policías (mínimo {$p['minimo']})", $partes)),
            ];
        }
        unset($col);
    }
}

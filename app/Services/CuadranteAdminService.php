<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Cuadrantes (cuadranteService.js + ajusteManualService.js), solo administrador:
 * generar el ciclo 2+4 (Día → Noche → 4 libres) por grupo o para todo el plantel, borrar y ajustar días a mano.
 */
class CuadranteAdminService
{
    /** Ciclo de 6 días: [tipo, turno]. */
    public const CICLO = [['trabajo', 'dia'], ['trabajo', 'noche'], ['libre', null], ['libre', null], ['libre', null], ['libre', null]];

    public const REFERENCIA = '2027-01-01';

    public const MODOS = [
        'dia' => ['Día', 'Cambio de turno · 06:00–18:00'], 'noche' => ['Noche', 'Cambio de turno · 18:00–06:00'], 'doble' => ['Día y noche', 'Dos turnos seguidos, sin límite'],
        'libre' => ['Libre', 'Sin servicio'], 'vacaciones' => ['Vacaciones', 'Marca el día como V'], 'ap' => ['AP', 'Asuntos propios'],
        'compensacion' => ['Compensación', 'Día de compensación'], 'baja' => ['Baja', 'Baja'],
    ];

    public function __construct(private AppState $state, private Ausencias $ausencias) {}

    private function assertAdmin(Policia $u): void
    {
        if (! $u->isAdmin()) {
            throw new ErrorNegocio('Solo el administrador puede gestionar los cuadrantes.');
        }
    }

    private static function fecha(string $f, string $msg = 'Indica fecha de inicio y fin.'): string
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f)) {
            throw new ErrorNegocio($msg);
        }

        return $f;
    }

    private static function dias(string $ini, string $fin): int
    {
        return (int) (new DateTimeImmutable($ini))->diff(new DateTimeImmutable($fin))->days + 1;
    }

    /** Las 6 formas de entrar en el ciclo, con una muestra. */
    public static function fases(): array
    {
        $out = [];
        foreach (array_keys(self::CICLO) as $off) {
            $m = [];
            for ($i = 0; $i < 6; $i++) {
                [$t, $tu] = self::CICLO[($i + $off) % 6];
                $m[] = $t === 'trabajo' ? ($tu === 'dia' ? 'D' : 'N') : 'L';
            }
            $libres = strspn(implode('', $m), 'L');
            $titulo = $m[0] === 'D' ? 'Empieza de Día (06–18)' : ($m[0] === 'N' ? 'Empieza de Noche (18–06)' : ($libres === 1 ? 'Empieza en el último día libre' : "Empieza con {$libres} días libres"));
            $out[$off] = ['titulo' => $titulo, 'muestra' => $m];
        }

        return $out;
    }

    /** Fase para que el ciclo empiece en $ini y siga alineado con la fase que el grupo tiene en $ref. */
    public static function faseAlineada(int $faseEnRef, string $ini, string $ref = self::REFERENCIA): int
    {
        $diff = (int) (new DateTimeImmutable($ini))->diff(new DateTimeImmutable($ref))->format('%r%a');

        return ((($faseEnRef - $diff) % 6) + 6) % 6;
    }

    /** Grupos con sus agentes (ficha del policía + meta.gruposCuadrante). */
    public function grupos(): Collection
    {
        $meta = collect($this->state->meta()['gruposCuadrante'] ?? [])->keyBy(fn ($g) => (int) ($g['id'] ?? 0));
        $agentes = Policia::query()->where(fn ($q) => $q->whereNull('eliminado')->orWhere('eliminado', false))->where(fn ($q) => $q->whereNull('activo')->orWhere('activo', true))
            ->whereNotNull('grupo')->whereRaw("lower(coalesce(username,'')) <> 'admin'")->get();

        return $agentes->groupBy('grupo')->map(function ($miembros, $gid) use ($meta) {
            $orden = array_flip(array_map('intval', $meta[$gid]['miembros'] ?? []));

            return ['id' => (int) $gid, 'faseOffset' => (int) ($meta[$gid]['faseOffset'] ?? 0),
                'miembros' => $miembros->sortBy(fn ($p) => [$orden[$p->id] ?? 999, str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT)])->values()];
        })->sortKeys()->values();
    }

    /** Solicitudes vivas o extras asignados en el periodo para estos agentes (se perderían al regenerar). */
    public function conflictos(array $pids, string $ini, string $fin): array
    {
        $vivas = ['pendiente_aprobacion', 'aprobada', 'pendiente_destinatario', 'pendiente_aprobaciones'];
        $n = [];
        $n['AP'] = DB::table('app_solicitudes_ap')->whereIn('solicitante_id', $pids)->whereIn('estado', $vivas)->whereBetween('fecha', [$ini, $fin])->count();
        $n['compensación'] = DB::table('app_solicitudes_compensacion')->whereIn('solicitante_id', $pids)->whereIn('estado', $vivas)->whereBetween('fecha', [$ini, $fin])->count();
        foreach (['app_solicitudes_baja' => 'bajas', 'app_solicitudes_vacaciones' => 'vacaciones'] as $t => $k) {
            $n[$k] = DB::table($t)->whereIn('solicitante_id', $pids)->whereIn('estado', $vivas)->where('fecha_inicio', '<=', $fin)->where('fecha_fin', '>=', $ini)->count();
        }
        $n['cambios de turno'] = DB::table('app_solicitudes_cambio')->where(fn ($q) => $q->whereIn('solicitante_id', $pids)->orWhereIn('destinatario_id', $pids))->whereIn('estado', $vivas)
            ->where(fn ($q) => $q->whereBetween('fecha_solicitante', [$ini, $fin])->orWhereBetween('fecha_destinatario', [$ini, $fin]))->count();
        $n['turnos extra asignados'] = DB::table('app_vacantes')->whereIn('policia_asignado_id', $pids)->whereBetween('fecha', [$ini, $fin])->count();

        return array_filter($n);
    }

    /** Quita los días del agente en el periodo y recorta/borra cuadrantes que se queden vacíos. */
    private function quitarRango(int $pid, string $ini, string $fin): void
    {
        $cuads = DB::table('app_cuadrantes')->where('policia_id', $pid)->pluck('id');
        if ($cuads->isEmpty()) {
            return;
        }
        DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $cuads)->whereBetween('fecha', [$ini, $fin])->delete();
        foreach ($cuads as $cid) {
            $r = DB::table('app_cuadrante_dias')->where('cuadrante_id', $cid)->selectRaw('min(fecha) as a, max(fecha) as b')->first();
            $r->a ? DB::table('app_cuadrantes')->where('id', $cid)->update(['fecha_inicio' => $r->a, 'fecha_fin' => $r->b])
                : DB::table('app_cuadrantes')->where('id', $cid)->delete();
        }
    }

    private function generarAgente(int $pid, string $ini, string $fin, int $fase, ?int $grupo): int
    {
        $this->quitarRango($pid, $ini, $fin);
        $cid = $this->ausencias->siguienteId('app_cuadrantes', 'cuadrantes');
        DB::table('app_cuadrantes')->insert(['id' => $cid, 'policia_id' => $pid, 'fecha_inicio' => $ini, 'fecha_fin' => $fin, 'orden_turnos' => json_encode(['dia', 'noche']),
            'orden_turnos_label' => 'Día → Noche (06–18, luego 18–06)', 'fase_offset' => $fase, 'grupo_id' => $grupo, 'turno_fijo' => 'dia', 'creado_en' => now()]);
        $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
        $filas = [];
        $d = new DateTimeImmutable($ini);
        for ($i = 0; $d->format('Y-m-d') <= $fin; $i++, $d = $d->modify('+1 day')) {
            [$tipo, $turno] = self::CICLO[($i + $fase) % 6];
            $filas[] = ['id' => $id++, 'cuadrante_id' => $cid, 'fecha' => $d->format('Y-m-d'), 'tipo' => $tipo, 'turno' => $turno, 'actualizado_en' => now()];
        }
        foreach (array_chunk($filas, 500) as $lote) {
            DB::table('app_cuadrante_dias')->insert($lote);
        }

        return count($filas);
    }

    /**
     * Genera el ciclo de un grupo (o de todos, alineados con la fase guardada). Sustituye lo que hubiera en el periodo.
     * Si hay solicitudes vivas o extras asignados en el periodo hay que confirmarlo con $forzar.
     */
    public function generar(Policia $u, ?int $grupoId, string $ini, string $fin, ?int $fase, bool $forzar): array
    {
        $this->assertAdmin($u);
        $ini = self::fecha($ini);
        $fin = self::fecha($fin);
        if ($fin < $ini) {
            throw new ErrorNegocio('La fecha fin no puede ser anterior a la fecha inicio.');
        }
        if (self::dias($ini, $fin) > 400) {
            throw new ErrorNegocio('El periodo no puede superar 400 días. Hazlo por tramos.');
        }
        $grupos = $this->grupos();
        if ($grupoId !== null) {
            $grupos = $grupos->where('id', $grupoId)->values();
            if ($grupos->isEmpty()) {
                throw new ErrorNegocio('Ese grupo no tiene agentes. Asígnale el grupo en la ficha de cada policía.');
            }
        } elseif ($grupos->isEmpty()) {
            throw new ErrorNegocio('No hay grupos: asigna el grupo en la ficha de cada policía.');
        }
        $pids = $grupos->flatMap(fn ($g) => $g['miembros']->pluck('id'))->map(fn ($i) => (int) $i)->all();
        $conf = $this->conflictos($pids, $ini, $fin);
        if ($conf && ! $forzar) {
            throw new ErrorNegocio('En ese periodo hay '.collect($conf)->map(fn ($n, $k) => "{$n} {$k}")->implode(', ').'. Al regenerar se perderían sus marcas en el cuadrante. Marca «Regenerar igualmente» si estás seguro.');
        }
        $total = 0;
        ComoUsuario::run($u, function () use ($grupos, $grupoId, $ini, $fin, $fase, &$total) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['cuadrante-generar']);
            foreach ($grupos as $g) {
                $f = $grupoId !== null && $fase !== null ? (($fase % 6) + 6) % 6 : self::faseAlineada($g['faseOffset'], $ini);
                foreach ($g['miembros'] as $p) {
                    $total += $this->generarAgente((int) $p->id, $ini, $fin, $f, $g['id']);
                }
            }
        });
        // Guarda la fase de referencia del grupo (la que tendría el 01/01/2027) para alinear tramos futuros.
        $this->state->actualizar($u, function (array &$pl) use ($grupos, $grupoId, $fase, $ini) {
            $meta = collect($pl['meta']['gruposCuadrante'] ?? [])->keyBy(fn ($g) => (int) ($g['id'] ?? 0))->all();
            foreach ($grupos as $g) {
                $fRef = $grupoId !== null && $fase !== null ? ((($fase + (int) (new DateTimeImmutable($ini))->diff(new DateTimeImmutable(self::REFERENCIA))->format('%r%a')) % 6) + 6) % 6 : $g['faseOffset'];
                $meta[$g['id']] = ['id' => $g['id'], 'miembros' => $g['miembros']->pluck('id')->map(fn ($i) => (int) $i)->all(), 'faseOffset' => $fRef,
                    'turno' => 'dia_noche', 'ordenKey' => 'dia_noche', 'label' => "Grupo {$g['id']} · Día → Noche · fase {$fRef}"];
            }
            ksort($meta);
            $pl['meta']['gruposCuadrante'] = array_values($meta);
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $this->auditar($u, $grupoId ? 'generar_cuadrante_grupo' : 'generar_cuadrante_todo', null, null,
            'Generar cuadrante '.($grupoId ? "del grupo {$grupoId}" : 'de todo el plantel')." · {$ini} → {$fin}",
            count($pids).' agentes, '.$total.' días.'.($conf ? ' Se regeneró con: '.collect($conf)->map(fn ($n, $k) => "{$n} {$k}")->implode(', ').'.' : ''));

        return ['agentes' => count($pids), 'dias' => $total];
    }

    /** Borra cuadrantes: alcance todo | grupo | agente. Los grupos de la ficha no se tocan. */
    public function eliminar(Policia $u, string $alcance, ?int $grupoId, ?int $pid): array
    {
        $this->assertAdmin($u);
        $q = DB::table('app_cuadrantes');
        $etq = match ($alcance) {
            'todo' => 'todo el plantel',
            'grupo' => $grupoId ? "grupo {$grupoId}" : throw new ErrorNegocio('Elige un grupo.'),
            'agente' => $pid ? 'Nº '.(Policia::whereKey($pid)->value('numero_interno') ?? $pid) : throw new ErrorNegocio('Elige un agente.'),
            default => throw new ErrorNegocio('Indica si quieres borrar todo, un grupo o un agente.'),
        };
        $ids = match ($alcance) {
            'todo' => $q->pluck('id'),
            'grupo' => $q->where('grupo_id', $grupoId)->pluck('id'),
            'agente' => $q->where('policia_id', $pid)->pluck('id'),
        };
        if ($ids->isEmpty()) {
            throw new ErrorNegocio($alcance === 'todo' ? 'No hay cuadrante generado.' : 'No tiene cuadrante generado.');
        }
        $pids = DB::table('app_cuadrantes')->whereIn('id', $ids)->distinct()->pluck('policia_id')->map(fn ($i) => (int) $i)->all();
        $dias = 0;
        ComoUsuario::run($u, function () use ($ids, &$dias) {
            $dias = DB::table('app_cuadrante_dias')->whereIn('cuadrante_id', $ids)->delete();
            DB::table('app_cuadrantes')->whereIn('id', $ids)->delete();
        });
        $this->state->actualizar($u, function (array &$pl) use ($pids) {
            foreach (array_keys($pl['meta']['ajustesManuales'] ?? []) as $k) {
                if (in_array((int) explode('|', $k)[0], $pids, true)) {
                    unset($pl['meta']['ajustesManuales'][$k]);
                }
            }
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $this->auditar($u, "eliminar_cuadrante_{$alcance}", $alcance === 'agente' ? $pid : null, $alcance === 'agente' ? $etq : null,
            "Eliminar cuadrante de {$etq} · ".count($pids).' agentes', "Días borrados: {$dias}. Las solicitudes no se han modificado.");

        return ['agentes' => count($pids), 'dias' => $dias];
    }

    private function auditar(Policia $u, string $accion, ?int $objId, ?string $objLabel, string $resumen, string $detalle): void
    {
        try {
            DB::table('app_auditoria')->insert(['accion' => $accion, 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'objetivo_id' => $objId,
                'objetivo_label' => $objLabel, 'resumen' => $resumen, 'detalle' => $detalle, 'canal' => 'app']);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    // ---------------------------------------------------------------- ajuste manual

    private static function filas(string $modo): array
    {
        return match ($modo) {
            'dia' => [['trabajo', 'dia']], 'noche' => [['trabajo', 'noche']], 'doble' => [['trabajo', 'dia'], ['trabajo', 'noche']],
            'libre' => [['libre', null]], 'vacaciones' => [['vacaciones', null]], 'ap' => [['ap', null]],
            'compensacion' => [['compensacion', null]], 'baja' => [['baja', null]],
            default => throw new ErrorNegocio('Elige qué poner en ese día.'),
        };
    }

    public function diasDe(int $pid, string $f): Collection
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->where('c.policia_id', $pid)->where('d.fecha', $f)->orderBy('d.id')->get(['d.*']);
    }

    /** Ajuste guardado que sigue siendo el contenido real del día (si otro flujo lo cambió, ya no cuenta). */
    public function ajuste(int $pid, string $f): ?array
    {
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? null;
        if (! $aj || ! isset(self::MODOS[$aj['modo'] ?? ''])) {
            return null;
        }
        $firma = fn ($rows) => collect($rows)->map(fn ($r) => $r[0].'|'.($r[1] ?? ''))->sort()->values()->all();

        return $firma(self::filas($aj['modo'])) === $firma($this->diasDe($pid, $f)->map(fn ($d) => [$d->tipo, $d->turno])) ? $aj : null;
    }

    /** Aviso de cupo (AP, vacaciones, compensación) antes de un ajuste manual. */
    public function cupo(Policia $p, string $f, string $modo): ?array
    {
        $anio = (int) substr($f, 0, 4);
        $ya = $this->diasDe((int) $p->id, $f)->contains('tipo', $modo);

        return match ($modo) {
            'ap' => ['etiqueta' => 'AP', 'restantes' => app(ApService::class)->diasRestantes($p, $anio), 'ya' => $ya],
            'vacaciones' => ['etiqueta' => 'vacaciones', 'restantes' => app(VacacionesService::class)->diasRestantes($p, $anio), 'ya' => $ya],
            'compensacion' => ['etiqueta' => 'compensación', 'restantes' => app(CompensacionService::class)->saldo($p, $anio)['restantes'], 'ya' => $ya],
            default => null,
        };
    }

    public function aplicarAjuste(Policia $u, int $pid, string $f, string $modo, ?string $motivo, bool $sinCupo): void
    {
        $this->assertAdmin($u);
        $f = self::fecha($f, 'Fecha no válida.');
        $nuevas = self::filas($modo);
        $p = Policia::find($pid);
        if (! $p || $p->eliminado) {
            throw new ErrorNegocio('Ese agente no existe.');
        }
        $c = $this->cupo($p, $f, $modo);
        if ($c && ! $c['ya'] && $c['restantes'] < 1 && ! $sinCupo) {
            throw new ErrorNegocio("Nº {$p->numero_interno} no tiene días de {$c['etiqueta']} restantes en ".substr($f, 0, 4).'. Marca «Aplicar sin cupo» para hacerlo igualmente.');
        }
        $nota = mb_substr(trim((string) $motivo), 0, 300);
        $antes = null;
        ComoUsuario::run($u, function () use ($pid, $f, $nuevas, &$antes) {
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id')
                ?? throw new ErrorNegocio('Ese agente no tiene cuadrante en esa fecha.');
            $existentes = $this->diasDe($pid, $f);
            $antes = $existentes->map(fn ($d) => ['cuadranteId' => (int) $d->cuadrante_id, 'tipo' => $d->tipo, 'turno' => $d->turno])->all();
            DB::table('app_cuadrante_dias')->whereIn('id', $existentes->pluck('id'))->delete();
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach ($nuevas as [$tipo, $turno]) {
                DB::table('app_cuadrante_dias')->insert(['id' => $id++, 'cuadrante_id' => $cuad, 'fecha' => $f, 'tipo' => $tipo, 'turno' => $turno, 'actualizado_en' => now()]);
            }
        });
        $this->state->actualizar($u, function (array &$pl) use ($pid, $f, $modo, $nota, $u, $antes) {
            $k = "{$pid}|{$f}";
            $previo = $pl['meta']['ajustesManuales'][$k] ?? null;
            $pl['meta']['ajustesManuales'][$k] = ['modo' => $modo, 'motivo' => $nota, 'at' => date(DATE_ATOM), 'actorId' => (int) $u->id,
                'antes' => $previo['antes'] ?? $antes];
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $label = self::MODOS[$modo][0];
        $this->auditar($u, "ajuste_{$modo}", $pid, (string) $p->numero_interno, "{$label} · {$p->numero_interno} · {$f}",
            "Tipo de cambio: {$label}. Agente {$p->numero_interno}, día {$f}. ".($nota !== '' ? "Motivo: {$nota}" : 'Sin motivo.').($sinCupo ? ' Sin días restantes: aplicado bajo criterio del administrador.' : ''));
    }

    /** Devuelve el día a como estaba antes del primer ajuste manual. */
    public function quitarAjuste(Policia $u, int $pid, string $f): void
    {
        $this->assertAdmin($u);
        $f = self::fecha($f, 'Fecha no válida.');
        $aj = $this->state->meta()['ajustesManuales']["{$pid}|{$f}"] ?? throw new ErrorNegocio('Ese día no tiene un ajuste manual.');
        ComoUsuario::run($u, function () use ($pid, $f, $aj) {
            $existentes = $this->diasDe($pid, $f);
            $cuad = DB::table('app_cuadrantes')->where('policia_id', $pid)->where('fecha_inicio', '<=', $f)->where('fecha_fin', '>=', $f)->orderBy('id')->value('id');
            if (! $cuad && $aj['antes']) {
                throw new ErrorNegocio('No hay cuadrante que cubra esa fecha.');
            }
            DB::table('app_cuadrante_dias')->whereIn('id', $existentes->pluck('id'))->delete();
            $id = $this->ausencias->siguienteId('app_cuadrante_dias', 'cuadranteDias');
            foreach ((array) $aj['antes'] as $r) {
                $c = DB::table('app_cuadrantes')->where('id', $r['cuadranteId'] ?? 0)->exists() ? $r['cuadranteId'] : $cuad;
                DB::table('app_cuadrante_dias')->insert(['id' => $id++, 'cuadrante_id' => $c, 'fecha' => $f, 'tipo' => $r['tipo'], 'turno' => $r['turno'] ?? null, 'actualizado_en' => now()]);
            }
        });
        $this->state->actualizar($u, function (array &$pl) use ($pid, $f) {
            unset($pl['meta']['ajustesManuales']["{$pid}|{$f}"]);
            $pl['meta']['cuadranteUpdatedAt'] = date(DATE_ATOM);
        });
        $num = Policia::whereKey($pid)->value('numero_interno');
        $this->auditar($u, 'ajuste_restaurar', $pid, (string) $num, "Restaurar ciclo · {$num} · {$f}", "Tipo de cambio: restaurar el ciclo. Agente {$num}, día {$f}. Se quitó el ajuste manual.");
    }

    /** Resumen por agente para la pantalla de cuadrantes. */
    public function resumen(): Collection
    {
        return DB::table('app_cuadrantes as c')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->groupBy('c.policia_id', 'p.numero_interno', 'p.nombre', 'p.grupo')
            ->selectRaw('c.policia_id, p.numero_interno, p.nombre, p.grupo, min(c.fecha_inicio) as desde, max(c.fecha_fin) as hasta, count(*) as tramos')
            ->get()->sortBy(fn ($r) => [$r->grupo ?? 999, str_pad((string) $r->numero_interno, 10, '0', STR_PAD_LEFT)])->values();
    }
}

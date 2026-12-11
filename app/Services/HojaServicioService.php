<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\CuadranteMensual;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hojas de servicio (hojaServicioService.js): una por día y turno, 10 servicios (anverso + reverso),
 * órdenes ejecutadas y notas. Cualquier agente puede completarla; cada uno firma solo su casilla y
 * solo si está de turno ese día. Borrar: mandos o quien la creó.
 */
class HojaServicioService
{
    public const TABLA = 'app_hojas_servicio';

    public function __construct(private Ausencias $ausencias) {}

    public static function json(mixed $v): array
    {
        $a = is_string($v) ? json_decode($v, true) : (array) $v;

        return is_array($a) ? $a : [];
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    /** Agentes de trabajo ese día y turno según el cuadrante. */
    public function deTurno(string $f, string $turno): Collection
    {
        return DB::table('app_cuadrante_dias as d')->join('app_cuadrantes as c', 'c.id', '=', 'd.cuadrante_id')->join('policias as p', 'p.id', '=', 'c.policia_id')
            ->where('d.fecha', $f)->where('d.tipo', 'trabajo')->where(fn ($q) => $q->whereNull('p.eliminado')->orWhere('p.eliminado', false))
            ->whereRaw("lower(coalesce(p.username,'')) <> 'admin'")->get(['p.id', 'p.numero_interno', 'p.nombre', 'd.turno'])
            ->filter(fn ($r) => CuadranteMensual::normalizar($r->turno) === $turno)->unique('id')
            ->sortBy(fn ($p) => str_pad((string) $p->numero_interno, 10, '0', STR_PAD_LEFT))->values();
    }

    public function estaDeTurno(int $pid, object $h): bool
    {
        return $this->deTurno(substr($h->fecha, 0, 10), $h->turno)->contains('id', $pid);
    }

    private static function agente(object $p, ?array $prev = null): array
    {
        $firmado = ! empty($prev['firmado']);

        return ['policiaId' => (int) $p->id, 'numeroInterno' => (string) $p->numero_interno, 'nombre' => (string) $p->nombre,
            'firma' => $firmado ? 'Signat' : '', 'firmado' => $firmado, 'firmadoEn' => $firmado ? ($prev['firmadoEn'] ?? null) : null, 'firmadoPorId' => $firmado ? ($prev['firmadoPorId'] ?? null) : null];
    }

    public static function serviciosVacios(): array
    {
        return array_map(fn ($i) => ['numero' => $i + 1, 'cara' => $i < 5 ? 'anverso' : 'reverso', 'hora' => '', 'descripcion' => '', 'actualizadoEn' => null, 'actualizadoPorId' => null], range(0, 9));
    }

    public function crear(Policia $u, string $f, string $turno): int
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $f) || ! in_array($turno, ['dia', 'noche'], true)) {
            throw new ErrorNegocio('Indica fecha y turno (día o noche).');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $f, $turno) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["hoja|{$f}|{$turno}"]);
            if ($id = DB::table(self::TABLA)->where('fecha', $f)->where('turno', $turno)->value('id')) {
                return (int) $id; // ya existe: se abre la misma
            }
            $id = $this->ausencias->siguienteId(self::TABLA, 'hojasServicio');
            DB::table(self::TABLA)->insert(['id' => $id, 'fecha' => $f, 'turno' => $turno, 'agentes' => json_encode($this->deTurno($f, $turno)->map(fn ($p) => self::agente($p))->all()),
                'servicios' => json_encode(self::serviciosVacios()), 'ordenes_ejecutadas' => '[]', 'notas' => '', 'creado_en' => now(), 'creado_por_id' => $u->id, 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

            return $id;
        });
    }

    /** Guarda servicios, órdenes ejecutadas, notas y la firma propia. $version evita pisar a otro compañero. */
    public function guardar(Policia $u, int $id, array $d, ?string $version): bool
    {
        if ($u->eliminado || $u->activo === false) {
            throw new ErrorNegocio('Usuario no válido.');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $id, $d, $version) {
            $h = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Hoja de servicio no encontrada.');
            if ($version !== null && $version !== '' && (string) $h->actualizado_en !== $version) {
                throw new ErrorNegocio('Un compañero ha guardado esta hoja mientras la editabas. Recarga para ver sus cambios (lo que escribiste sigue en el formulario: cópialo antes).');
            }
            $ahora = date(DATE_ATOM);
            $serv = self::json($h->servicios) ?: self::serviciosVacios();
            foreach (self::serviciosVacios() as $i => $vacio) {
                $prev = $serv[$i] ?? $vacio;
                $hora = mb_substr(trim((string) ($d['servicios'][$i]['hora'] ?? '')), 0, 20);
                $desc = mb_substr(trim((string) ($d['servicios'][$i]['descripcion'] ?? '')), 0, 2000);
                $cambio = $hora !== (string) ($prev['hora'] ?? '') || $desc !== (string) ($prev['descripcion'] ?? '');
                $serv[$i] = $vacio + ['hora' => $hora, 'descripcion' => $desc] ;
                $serv[$i]['hora'] = $hora;
                $serv[$i]['descripcion'] = $desc;
                $serv[$i]['actualizadoEn'] = $cambio ? $ahora : ($prev['actualizadoEn'] ?? null);
                $serv[$i]['actualizadoPorId'] = $cambio ? (int) $u->id : ($prev['actualizadoPorId'] ?? null);
            }
            $ord = [];
            foreach ((array) ($d['ordenes'] ?? []) as $o) {
                $fila = ['ordenId' => is_numeric($o['ordenId'] ?? null) ? (int) $o['ordenId'] : null];
                foreach (['ordenTexto' => 200, 'horaInicio' => 10, 'horaFinal' => 10, 'lugar' => 200, 'descripcion' => 2000] as $k => $max) {
                    $fila[$k] = mb_substr(trim((string) ($o[$k] ?? '')), 0, $max);
                }
                if ($fila['ordenId'] || implode('', array_slice($fila, 1))) {
                    $ord[] = $fila + ['actualizadoEn' => $ahora, 'actualizadoPorId' => (int) $u->id];
                }
            }
            // Firma: solo la propia y solo si está de turno ese día.
            $agentes = self::json($h->agentes);
            if (array_key_exists('firmar', $d)) {
                $quiere = (bool) $d['firmar'];
                foreach ($agentes as &$a) {
                    if ((int) $a['policiaId'] === (int) $u->id) {
                        if (! $this->estaDeTurno((int) $u->id, $h)) {
                            throw new ErrorNegocio('Solo puedes firmar tu casilla si estás de turno ese día.');
                        }
                        $a['firmado'] = $quiere;
                        $a['firma'] = $quiere ? 'Signat' : '';
                        $a['firmadoEn'] = $quiere ? ($a['firmadoEn'] ?? null ?: $ahora) : null;
                        $a['firmadoPorId'] = $quiere ? (int) $u->id : null;
                    }
                }
                unset($a);
            }
            DB::table(self::TABLA)->where('id', $id)->update(['servicios' => json_encode($serv, JSON_UNESCAPED_UNICODE), 'ordenes_ejecutadas' => json_encode($ord, JSON_UNESCAPED_UNICODE),
                'agentes' => json_encode($agentes, JSON_UNESCAPED_UNICODE), 'notas' => mb_substr(trim((string) ($d['notas'] ?? '')), 0, 4000), 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

            return true;
        });
    }

    /** Añadir (o quitar) un agente; «sincronizar» añade los de turno que falten conservando las firmas. */
    public function agentes(Policia $u, int $id, string $accion, ?int $pid = null): void
    {
        ComoUsuario::autorizado($u, function () use ($id, $accion, $pid) {
            $h = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Hoja de servicio no encontrada.');
            $ag = collect(self::json($h->agentes))->keyBy('policiaId');
            if ($accion === 'sincronizar') {
                foreach ($this->deTurno(substr($h->fecha, 0, 10), $h->turno) as $p) {
                    $ag[(int) $p->id] ??= self::agente($p);
                }
            } elseif ($accion === 'anadir') {
                $p = Policia::find($pid);
                if (! $p || $p->eliminado || $p->activo === false || strtolower((string) $p->username) === 'admin') {
                    throw new ErrorNegocio('Agente no encontrado.');
                }
                if ($ag->has($pid)) {
                    throw new ErrorNegocio('Ese agente ya está en la hoja.');
                }
                $ag[$pid] = self::agente($p);
            } elseif ($accion === 'quitar') {
                if (! empty($ag[$pid]['firmado'])) {
                    throw new ErrorNegocio('No se puede quitar a un agente que ya ha firmado.');
                }
                $ag->forget($pid);
            }
            DB::table(self::TABLA)->where('id', $id)->update(['agentes' => json_encode($ag->sortBy(fn ($a) => str_pad((string) $a['numeroInterno'], 10, '0', STR_PAD_LEFT))->values()->all(), JSON_UNESCAPED_UNICODE), 'actualizado_en' => now()]);
        });
    }

    public function puedeEliminar(object $h, Policia $u): bool
    {
        return $u->isAdmin() || $u->isSupervisor() || (int) $h->creado_por_id === (int) $u->id;
    }

    public function eliminar(Policia $u, int $id): void
    {
        $h = $this->find($id) ?? throw new ErrorNegocio('Hoja de servicio no encontrada.');
        if (! $this->puedeEliminar($h, $u)) {
            throw new ErrorNegocio('Solo un mando o quien creó la hoja puede eliminarla.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->delete());
        DB::table('app_auditoria')->insert(['accion' => 'eliminar_hoja_servicio', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username,
            'resumen' => 'Hoja de servicio eliminada · '.Fechas::corta($h->fecha).' · '.CuadranteMensual::labelTurno($h->turno), 'canal' => 'app']);
    }
}

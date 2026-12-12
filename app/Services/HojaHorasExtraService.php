<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Prioridad;
use App\Support\Reglas;
use DateTimeImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Hojas de horas extra (hojaHorasExtraService.js): el agente rellena una hoja oficial por cada turno extra
 * asignado; al enviarla queda para quien gestiona los turnos extra, que la marca como procesada.
 */
class HojaHorasExtraService
{
    public const TABLA = 'app_hojas_horas_extra';

    public const DIAS = ['dilluns' => ['Lunes', 'DILLUNS', 1], 'dimarts' => ['Martes', 'DIMARTS', 2], 'dimecres' => ['Miércoles', 'DIMECRES', 3],
        'dijous' => ['Jueves', 'DIJOUS', 4], 'divendres' => ['Viernes', 'DIVENDRES', 5], 'dissabte' => ['Sábado', 'DISSABTE', 6], 'diumenge' => ['Domingo', 'DIUMENGE', 0]];

    public const TIPOS_HORAS = ['laborals' => ['Laborables', 'LABORALS'], 'festives' => ['Festivos', 'FESTIVES'], 'prolongacio' => ['Prolongación de jornada', 'PROLONGACIÓ JORNADA']];

    public const TIPOS_COMP = ['cobrament' => ['Cobro', 'COBRAMENT'], 'diesLliures' => ['Días libres', 'DIES LLIURES']];

    /** valor => [grupo, grupo PDF, etiqueta, etiqueta PDF] */
    public const OPCIONES = [
        'fest_4_25_1' => ['Festivos, sábados y domingos', 'FESTIUS, DISSABTES I DIUMENGES', 'Hasta 4 horas: 25% y un día de compensación', 'FINS A 4 HORES: 25% I UN DIA DE COMPENSACIÓ'],
        'fest_8_50_1' => ['Festivos, sábados y domingos', 'FESTIUS, DISSABTES I DIUMENGES', 'Hasta 8 horas: 50% y un día de compensación', 'FINS A 8 HORES: 50% I UN DIA DE COMPENSACIÓ'],
        'fest_25_2' => ['Festivos, sábados y domingos', 'FESTIUS, DISSABTES I DIUMENGES', '25% y dos días de compensación', '25% I DOS DIES DE COMPENSACIÓ'],
        'lab_4_25_1' => ['Laborables', 'LABORALS', 'Hasta 4 horas: 25% y un día de compensación', 'FINS A 4 HORES: 25% I UN DIA DE COMPENSACIÓ'],
        'lab_8_50_1' => ['Laborables', 'LABORALS', 'Hasta 8 horas: 50% y un día de compensación', 'FINS A 8 HORES: 50% I UN DIA DE COMPENSACIÓ'],
        'lab_2' => ['Laborables', 'LABORALS', 'Dos días de compensación', 'DOS DIES DE COMPENSACIÓ'],
        'pro_3' => ['Prolongación de jornada', 'PROLONGACIÓ DE JORNADA', 'Hasta 3 horas', 'FINS A 3 HORES'],
        'pro_mas3' => ['Prolongación de jornada', 'PROLONGACIÓ DE JORNADA', 'Más de 3 horas', 'MÉS DE 3 HORES'],
    ];

    public function __construct(private TurnoExtraService $te, private Reglas $reglas, private Ausencias $ausencias) {}

    public function puedeGestionar(Policia $u): bool
    {
        return $this->te->puedeGestionar($u);
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public static function datos(object $h): array
    {
        $d = is_string($h->datos) ? json_decode($h->datos, true) : (array) $h->datos;

        return is_array($d) ? $d : [];
    }

    public function puedeVer(object $h, Policia $u): bool
    {
        return (int) $h->policia_id === (int) $u->id || ($this->puedeGestionar($u) && in_array($h->estado, ['enviada', 'procesada'], true));
    }

    /** Turnos extra asignados del agente (Sa Pobla y otros municipios). */
    public function asignaciones(int $pid): Collection
    {
        $out = collect();
        foreach (DB::table('app_vacantes')->where('policia_asignado_id', $pid)->orderByDesc('fecha')->get() as $v) {
            $out->push($this->asigLocal($v));
        }
        foreach (DB::table('turnos_municipales_inscripciones as i')->join('turnos_municipales as t', 't.id', '=', 'i.turno_municipal_id')
            ->where('i.policia_id', $pid)->where('i.estado', 'asignado')->orderByDesc('t.fecha_inicio')->get(['t.*']) as $t) {
            $out->push($this->asigMun($t, $pid));
        }

        return $out->sortByDesc('fecha')->values();
    }

    private function asigLocal(object $v): array
    {
        preg_match('/^extra@(\d{2}:\d{2})-(\d{2}:\d{2})$/', (string) $v->turno, $m);

        return ['origen' => 'local', 'referencia_id' => (int) $v->id, 'policia_id' => (int) $v->policia_asignado_id, 'fecha' => substr($v->fecha, 0, 10), 'fecha_fin' => substr($v->fecha, 0, 10),
            'turno' => $v->turno, 'municipio' => 'Sa Pobla', 'hora_inicio' => $m[1] ?? null, 'hora_fin' => $m[2] ?? null, 'motivo' => (string) $v->motivo];
    }

    private function asigMun(object $t, int $pid): array
    {
        $ok = preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_inicio) && preg_match('/^\d{2}:\d{2}$/', (string) $t->hora_fin);

        return ['origen' => 'municipal', 'referencia_id' => (int) $t->id, 'policia_id' => $pid, 'fecha' => substr($t->fecha_inicio, 0, 10), 'fecha_fin' => substr($t->fecha_fin, 0, 10),
            'turno' => $ok ? "extra@{$t->hora_inicio}-{$t->hora_fin}" : 'extra', 'municipio' => $t->municipio, 'hora_inicio' => $t->hora_inicio, 'hora_fin' => $t->hora_fin, 'motivo' => (string) $t->detalle];
    }

    /** La asignación tiene que seguir existiendo y ser del agente. */
    public function asignacion(string $origen, int $ref, int $pid): ?array
    {
        if ($origen === 'local') {
            $v = DB::table('app_vacantes')->where('id', $ref)->where('policia_asignado_id', $pid)->first();

            return $v ? $this->asigLocal($v) : null;
        }
        if ($origen === 'municipal') {
            $t = DB::table('turnos_municipales')->where('id', $ref)->first();
            $mia = $t && DB::table('turnos_municipales_inscripciones')->where('turno_municipal_id', $ref)->where('policia_id', $pid)->where('estado', 'asignado')->exists();

            return $mia ? $this->asigMun($t, $pid) : null;
        }

        return null;
    }

    public function hojaDe(string $origen, int $ref, int $pid): ?object
    {
        return DB::table(self::TABLA)->where('origen', $origen)->where('referencia_id', $ref)->where('policia_id', $pid)->first();
    }

    private static function dias(string $ini, string $fin): array
    {
        $out = [];
        $d = new DateTimeImmutable($ini);
        $f = new DateTimeImmutable(max($ini, $fin));
        for ($i = 0; $d <= $f && $i < 62; $i++, $d = $d->modify('+1 day')) {
            $out[] = $d->format('Y-m-d');
        }

        return $out;
    }

    /** Datos propuestos a partir de la asignación (lo que el agente puede corregir). */
    public function inicial(array $a, Policia $p): array
    {
        [$any, $mes, $dia] = explode('-', $a['fecha']);
        $marcados = array_fill_keys(array_keys(self::DIAS), false);
        $festivo = false;
        foreach (self::dias($a['fecha'], $a['fecha_fin']) as $f) {
            $dow = (int) date('w', strtotime($f));
            foreach (self::DIAS as $k => [, , $n]) {
                if ($n === $dow) {
                    $marcados[$k] = true;
                }
            }
            $festivo = $festivo || $dow === 0 || $dow === 6 || $this->reglas->esDiaEspecial($f);
        }
        $n = \App\Support\CuadranteMensual::normalizar($a['turno']);
        $porDia = in_array($n, ['dia', 'noche'], true) ? 12.0 : Prioridad::horasEntre($a['hora_inicio'], $a['hora_fin']);
        $total = $porDia ? round($porDia * count(self::dias($a['fecha'], $a['fecha_fin'])), 2) : null;

        return [
            'any' => $any, 'mes' => $mes, 'dia' => $dia, 'nombre' => (string) $p->nombre, 'cpIntern' => (string) $p->numero_interno, 'categoria' => (string) $p->categoria,
            'dias' => $marcados, 'motivoTareas' => $a['motivo'], 'totalHores' => $total ? rtrim(rtrim(number_format($total, 2, '.', ''), '0'), '.') : '',
            'tipusHores' => $festivo ? 'festives' : 'laborals', 'tipusCompensacio' => '', 'opcio' => '', 'signatura' => (string) $p->nombre, 'dataSignatura' => date('Y-m-d'),
        ];
    }

    /** Normaliza lo enviado por el formulario (todo opcional, con longitudes máximas). */
    public static function normalizar(array $r): array
    {
        $c = fn ($k, $max) => mb_substr(trim((string) ($r[$k] ?? '')), 0, $max);
        $dias = [];
        foreach (array_keys(self::DIAS) as $k) {
            $dias[$k] = ! empty($r['dias'][$k]);
        }
        $firma = substr((string) ($r['dataSignatura'] ?? ''), 0, 10);

        return [
            'any' => $c('any', 4), 'mes' => $c('mes', 2), 'dia' => $c('dia', 2), 'nombre' => $c('nombre', 160), 'cpIntern' => $c('cpIntern', 40), 'categoria' => $c('categoria', 80),
            'dias' => $dias, 'motivoTareas' => $c('motivoTareas', 2000), 'totalHores' => $c('totalHores', 20),
            'tipusHores' => isset(self::TIPOS_HORAS[$r['tipusHores'] ?? '']) ? $r['tipusHores'] : '',
            'tipusCompensacio' => isset(self::TIPOS_COMP[$r['tipusCompensacio'] ?? '']) ? $r['tipusCompensacio'] : '',
            'opcio' => isset(self::OPCIONES[$r['opcio'] ?? '']) ? $r['opcio'] : '',
            'signatura' => $c('signatura', 160), 'dataSignatura' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $firma) ? $firma : '',
        ];
    }

    /** Guarda (borrador) o envía la hoja del agente asignado. */
    public function guardar(Policia $u, string $origen, int $ref, array $raw, bool $enviar): object
    {
        $a = $this->asignacion($origen, $ref, (int) $u->id) ?? throw new ErrorNegocio('Solo el agente asignado puede rellenar esta hoja (o la asignación ya no existe).');
        $datos = self::normalizar($raw);

        $id = ComoUsuario::run($u, function () use ($u, $a, $datos, $enviar) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ["hoja|{$a['origen']}|{$a['referencia_id']}|{$u->id}"]);
            $h = $this->hojaDe($a['origen'], $a['referencia_id'], (int) $u->id);
            // Una hoja ya enviada no se cambia en silencio: corregirla es volver a enviarla (y se revisa otra vez).
            if (! $enviar && $h && in_array($h->estado, ['enviada', 'procesada'], true)) {
                throw new ErrorNegocio('Esta hoja ya está enviada. Para corregirla, usa «Guardar y reenviar»: volverá a revisión.');
            }
            // Reenviar una hoja procesada la devuelve a «enviada» para que se revise de nuevo.
            $fila = ['fecha' => $a['fecha'], 'fecha_fin' => $a['fecha_fin'], 'turno' => $a['turno'], 'municipio' => $a['municipio'], 'hora_inicio' => $a['hora_inicio'],
                'hora_fin' => $a['hora_fin'], 'motivo_turno' => $a['motivo'], 'datos' => json_encode($datos, JSON_UNESCAPED_UNICODE), 'actualizado_en' => now()];
            if ($enviar) {
                $fila += ['estado' => 'enviada', 'enviada_en' => now(), 'procesada_en' => null, 'procesada_por_id' => null];
            } elseif (! $h || ! in_array($h->estado, ['enviada', 'procesada'], true)) {
                $fila['estado'] = 'borrador';
            }
            if ($h) {
                DB::table(self::TABLA)->where('id', $h->id)->update($fila);

                return (int) $h->id;
            }
            $id = $this->ausencias->siguienteId(self::TABLA, 'hojasHorasExtra');
            DB::table(self::TABLA)->insert($fila + ['id' => $id, 'origen' => $a['origen'], 'referencia_id' => $a['referencia_id'], 'policia_id' => $u->id, 'creado_en' => now(), 'estado' => $fila['estado'] ?? 'borrador']);

            return $id;
        });

        return $this->find($id);
    }

    public function procesar(Policia $u, int $id): object
    {
        if (! $this->puedeGestionar($u)) {
            throw new ErrorNegocio('No tienes permiso para procesar hojas de horas extra.');
        }
        $h = $this->find($id) ?? throw new ErrorNegocio('Hoja no encontrada.');
        if ($h->estado === 'procesada') {
            return $h;
        }
        if ($h->estado !== 'enviada') {
            throw new ErrorNegocio('Solo se puede procesar una hoja ya enviada.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->where('estado', 'enviada')
            ->update(['estado' => 'procesada', 'procesada_en' => now(), 'procesada_por_id' => $u->id, 'actualizado_en' => now()]))
            || throw new ErrorNegocio('La hoja cambió en otra sesión. Vuelve a abrirla.');

        return $this->find($id);
    }
}

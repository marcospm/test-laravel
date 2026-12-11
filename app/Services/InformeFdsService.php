<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use DateTimeImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Informe (comunicado de intervenciones) de fin de semana, viernes–domingo (informeFinDeSemanaService.js).
 * Un informe por fin de semana. Los agentes de cada turno se marcan a mano; los textos pueden copiarse
 * de las hojas de servicio (sin modificarlas).
 */
class InformeFdsService
{
    public const TABLA = 'app_informes_fin_de_semana';

    public const DIAS = ['viernes', 'sabado', 'domingo'];

    public const TURNOS = ['dia', 'noche'];

    public const I18N = [
        'ca' => ['titulo' => "COMUNICAT D'INTERVENCIONS DE CAP DE SETMANA", 'seleccionar' => '[seleccioneu agent]',
            'intro' => "Que l'agent %s procedeix a realitzar el present informe sobre els serveis més destacats del cap de setmana del %s al %s per ordre de Prefectura.",
            'conAgentes' => 'Que els serveis destacats del torn %s del %s dia %s, amb els agents de servei %s són els següents:',
            'sinAgentes' => 'Que els serveis destacats del torn %s del %s dia %s són els següents:',
            'hora' => 'a les %s hores', 'y' => 'i', 'semana' => ['diumenge', 'dilluns', 'dimarts', 'dimecres', 'dijous', 'divendres', 'dissabte'],
            'dias' => ['viernes' => 'divendres', 'sabado' => 'dissabte', 'domingo' => 'diumenge'], 'diasLabel' => ['viernes' => 'Divendres', 'sabado' => 'Dissabte', 'domingo' => 'Diumenge'],
            'turnos' => ['dia' => 'DIÜRN', 'noche' => 'NOCTURN'], 'turnoTitulo' => 'Torn %s', 'archivo' => 'Comunicat_cap_de_setmana', 'vacio' => 'Encara no hi ha torns amb serveis destacats.'],
        'es' => ['titulo' => 'COMUNICADO DE INTERVENCIONES FIN DE SEMANA', 'seleccionar' => '[seleccione agente]',
            'intro' => 'Que el agente %s procede a realizar el presente informe sobre los servicios más destacados del fin de semana del %s al %s por orden de Jefatura.',
            'conAgentes' => 'Que los servicios destacados del turno %s del %s día %s, con los agentes de servicio %s son los siguientes:',
            'sinAgentes' => 'Que los servicios destacados del turno %s del %s día %s son los siguientes:',
            'hora' => 'a las %s horas', 'y' => 'y', 'semana' => ['domingo', 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado'],
            'dias' => ['viernes' => 'viernes', 'sabado' => 'sábado', 'domingo' => 'domingo'], 'diasLabel' => ['viernes' => 'Viernes', 'sabado' => 'Sábado', 'domingo' => 'Domingo'],
            'turnos' => ['dia' => 'DIURNO', 'noche' => 'NOCTURNO'], 'turnoTitulo' => 'Turno %s', 'archivo' => 'Comunicado_fin_de_semana', 'vacio' => 'Aún no hay turnos con servicios destacados.'],
    ];

    public function __construct(private Ausencias $ausencias) {}

    /** Viernes, sábado y domingo del fin de semana de $ref (o el próximo, si es laborable). */
    public static function rango(string $ref): ?array
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $ref) || ! strtotime($ref)) {
            return null;
        }
        $d = new DateTimeImmutable($ref, Fechas::tz());
        $dow = (int) $d->format('w');
        $off = match ($dow) { 5 => 0, 6 => -1, 0 => -2, default => 5 - $dow };
        $v = $d->modify("{$off} days");

        return ['viernes' => $v->format('Y-m-d'), 'sabado' => $v->modify('+1 day')->format('Y-m-d'), 'domingo' => $v->modify('+2 days')->format('Y-m-d')];
    }

    public static function refPorDefecto(): string
    {
        return self::rango(Fechas::hoy())['viernes'] > Fechas::hoy() ? self::rango(Fechas::hoy())['viernes'] : Fechas::hoy();
    }

    public static function es(string $iso): string
    {
        return (new DateTimeImmutable($iso))->format('d/m/Y');
    }

    public static function turnosVacios(): array
    {
        $o = [];
        foreach (self::DIAS as $d) {
            foreach (self::TURNOS as $t) {
                $o["{$d}_{$t}"] = ['agentes' => [], 'texto' => ''];
            }
        }

        return $o;
    }

    public static function normalizar(mixed $raw): array
    {
        $src = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
        $o = self::turnosVacios();
        foreach ($o as $id => $_) {
            $ag = array_values(array_unique(array_filter(array_map(fn ($x) => mb_substr(trim((string) $x), 0, 20), (array) ($src[$id]['agentes'] ?? [])), 'strlen')));
            sort($ag, SORT_NATURAL);
            $o[$id] = ['agentes' => $ag, 'texto' => mb_substr(str_replace("\r\n", "\n", (string) ($src[$id]['texto'] ?? '')), 0, 6000)];
        }

        return $o;
    }

    /** Texto de una hoja de servicio: una línea por servicio con hora. */
    public static function textoHoja(?object $h): string
    {
        if (! $h) {
            return '';
        }
        $l = [];
        foreach (HojaServicioService::json($h->servicios) as $s) {
            $desc = trim((string) ($s['descripcion'] ?? ''));
            if ($desc === '') {
                continue;
            }
            $l[] = preg_match('/^(\d{1,2}):(\d{2})/', (string) ($s['hora'] ?? ''), $m) ? sprintf('%02d:%s %s', $m[1], $m[2], $desc) : $desc;
        }

        return implode("\n", $l);
    }

    public function textosHojas(string $ref): array
    {
        $r = self::rango($ref);
        $hojas = DB::table(HojaServicioService::TABLA)->whereIn('fecha', array_values($r))->get()->keyBy(fn ($h) => substr($h->fecha, 0, 10).'|'.$h->turno);
        $o = [];
        foreach (self::DIAS as $d) {
            foreach (self::TURNOS as $t) {
                $o["{$d}_{$t}"] = self::textoHoja($hojas[$r[$d].'|'.$t] ?? null);
            }
        }

        return $o;
    }

    public function find(int $id): ?object
    {
        return DB::table(self::TABLA)->where('id', $id)->first();
    }

    public function crear(Policia $u, string $ref, string $idioma, ?int $redactor, string $nombre): int
    {
        $r = self::rango($ref) ?? throw new ErrorNegocio('Indica un fin de semana válido.');
        if ($redactor && ! Policia::whereKey($redactor)->exists()) {
            throw new ErrorNegocio('El redactor indicado no existe.');
        }

        return ComoUsuario::autorizado($u, function () use ($u, $ref, $r, $idioma, $redactor, $nombre) {
            DB::select('select pg_advisory_xact_lock(hashtext(?))', ['fds|'.$r['viernes']]);
            if (DB::table(self::TABLA)->where('fecha_viernes', $r['viernes'])->exists()) {
                throw new ErrorNegocio('Ya existe un informe para el fin de semana del '.self::es($r['viernes']).'. Ábrelo para editarlo.');
            }
            $turnos = self::turnosVacios();
            foreach ($this->textosHojas($ref) as $k => $t) {
                $turnos[$k]['texto'] = $t;
            }
            $id = $this->ausencias->siguienteId(self::TABLA, 'informesFinDeSemana');
            DB::table(self::TABLA)->insert(['id' => $id, 'nombre' => trim($nombre) ?: 'FDS '.self::es($r['viernes']).' – '.self::es($r['domingo']), 'idioma' => $idioma === 'es' ? 'es' : 'ca',
                'fecha_ref' => $ref, 'fecha_viernes' => $r['viernes'], 'fecha_domingo' => $r['domingo'], 'fecha_elaboracion' => Fechas::hoy(), 'hora_elaboracion' => (new DateTimeImmutable('now', Fechas::tz()))->format('H:i'),
                'redactor_id' => $redactor ?: $u->id, 'turnos' => json_encode($turnos, JSON_UNESCAPED_UNICODE), 'creado_en' => now(), 'creado_por_id' => $u->id, 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);

            return $id;
        });
    }

    public function actualizar(Policia $u, int $id, array $d, ?string $version): void
    {
        ComoUsuario::autorizado($u, function () use ($u, $id, $d, $version) {
            $i = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Informe de fin de semana no encontrado.');
            if ($version !== null && $version !== '' && (string) $i->actualizado_en !== $version) {
                throw new ErrorNegocio('Otro compañero ha guardado este informe mientras lo editabas. Recarga para ver sus cambios (lo que escribiste sigue en el formulario).');
            }
            $redactor = ($d['redactor_id'] ?? '') !== '' ? (int) $d['redactor_id'] : null;
            if ($redactor && ! Policia::whereKey($redactor)->exists()) {
                throw new ErrorNegocio('El redactor indicado no existe.');
            }
            $hora = trim((string) ($d['hora_elaboracion'] ?? ''));
            if ($hora !== '' && ! preg_match('/^\d{1,2}:\d{2}$/', $hora)) {
                throw new ErrorNegocio('La hora de elaboración debe tener formato HH:MM.');
            }
            $fe = (string) ($d['fecha_elaboracion'] ?? '');
            DB::table(self::TABLA)->where('id', $id)->update(['nombre' => mb_substr(trim((string) ($d['nombre'] ?? '')), 0, 200) ?: $i->nombre, 'idioma' => ($d['idioma'] ?? '') === 'es' ? 'es' : 'ca',
                'fecha_elaboracion' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fe) ? $fe : null, 'hora_elaboracion' => $hora,
                'redactor_id' => $redactor, 'turnos' => json_encode(self::normalizar($d['turnos'] ?? []), JSON_UNESCAPED_UNICODE), 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);
        });
    }

    /** Copia los textos de las hojas de servicio a los turnos (por defecto solo a los vacíos). */
    public function importar(Policia $u, int $id, bool $soloVacios = true): array
    {
        return ComoUsuario::autorizado($u, function () use ($u, $id, $soloVacios) {
            $i = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Informe de fin de semana no encontrado.');
            $t = self::normalizar($i->turnos);
            $imp = 0;
            foreach ($this->textosHojas(substr($i->fecha_viernes, 0, 10)) as $k => $txt) {
                if ($txt !== '' && (! $soloVacios || trim($t[$k]['texto']) === '')) {
                    $t[$k]['texto'] = $txt;
                    $imp++;
                }
            }
            if ($imp) {
                DB::table(self::TABLA)->where('id', $id)->update(['turnos' => json_encode($t, JSON_UNESCAPED_UNICODE), 'actualizado_en' => now(), 'actualizado_por_id' => $u->id]);
            }

            return ['importados' => $imp];
        });
    }

    public function puedeEliminar(object $i, Policia $u): bool
    {
        return $u->isAdmin() || $u->isSupervisor() || (int) $i->creado_por_id === (int) $u->id;
    }

    public function eliminar(Policia $u, int $id): void
    {
        $i = $this->find($id) ?? throw new ErrorNegocio('Informe de fin de semana no encontrado.');
        if (! $this->puedeEliminar($i, $u)) {
            throw new ErrorNegocio('Solo un mando o quien creó el informe puede eliminarlo.');
        }
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->delete());
    }

    /** Lista «1, 2 y 3». */
    public static function lista(array $n, string $y): string
    {
        sort($n, SORT_NATURAL);
        if (count($n) < 2) {
            return (string) ($n[0] ?? '');
        }

        return implode(', ', array_slice($n, 0, -1))." {$y} ".end($n);
    }

    public static function servicios(string $txt): array
    {
        return array_values(array_filter(array_map(fn ($l) => trim(preg_replace('/^\s*(?:[-*•·]|\d+[.)])\s*/u', '', $l)), preg_split('/\r?\n+/', $txt)), 'strlen'));
    }

    /** Documento del comunicado (título, fecha de elaboración, intro, bloques por turno). */
    public static function documento(object $i): array
    {
        $L = self::I18N[$i->idioma === 'es' ? 'es' : 'ca'];
        $r = self::rango(substr($i->fecha_viernes, 0, 10));
        $red = $i->redactor_id ? Policia::find($i->redactor_id) : null;
        $num = $red ? ($red->numero_interno ?: $red->username) : null;
        $t = self::normalizar($i->turnos);
        $bloques = [];
        foreach (self::DIAS as $d) {
            foreach (self::TURNOS as $tu) {
                $x = $t["{$d}_{$tu}"];
                if (trim($x['texto']) === '' && ! $x['agentes']) {
                    continue;
                }
                $nums = self::lista($x['agentes'], $L['y']);
                $cab = $nums !== '' ? sprintf($L['conAgentes'], $L['turnos'][$tu], $L['dias'][$d], self::es($r[$d]), $nums) : sprintf($L['sinAgentes'], $L['turnos'][$tu], $L['dias'][$d], self::es($r[$d]));
                $bloques[] = ['cabecera' => $cab, 'servicios' => self::servicios($x['texto'])];
            }
        }
        $sub = '';
        if ($i->fecha_elaboracion) {
            $f = new DateTimeImmutable(substr($i->fecha_elaboracion, 0, 10));
            $sub = mb_strtoupper(mb_substr($L['semana'][(int) $f->format('w')], 0, 1)).mb_substr($L['semana'][(int) $f->format('w')], 1).' '.$f->format('d/m/Y');
        }
        if (preg_match('/^(\d{1,2}):(\d{2})/', (string) $i->hora_elaboracion, $m)) {
            $sub = trim($sub.' '.sprintf($L['hora'], sprintf('%02d:%s', $m[1], $m[2])));
        }

        return ['titulo' => $L['titulo'], 'subtitulo' => $sub, 'num' => $num ?: $L['seleccionar'], 'f1' => self::es($r['viernes']), 'f2' => self::es($r['domingo']),
            'intro' => sprintf($L['intro'], $num ?: $L['seleccionar'], self::es($r['viernes']), self::es($r['domingo'])), 'introTpl' => $L['intro'],
            'bloques' => $bloques, 'vacio' => $L['vacio'], 'incompleto' => ! $red, 'archivo' => $L['archivo'].'_'.str_replace('/', '-', self::es($r['viernes'])).'_'.str_replace('/', '-', self::es($r['domingo']))];
    }

    public static function textoPlano(array $doc): string
    {
        $p = [$doc['titulo']];
        if ($doc['subtitulo']) {
            $p[] = $doc['subtitulo'];
        }
        array_push($p, '', $doc['intro'], '');
        foreach ($doc['bloques'] as $b) {
            $p[] = $b['cabecera'];
            $p[] = '';
            if ($b['servicios']) {
                $p[] = count($b['servicios']) === 1 ? $b['servicios'][0] : implode("\n", array_map(fn ($s) => "• {$s}", $b['servicios']));
                $p[] = '';
            }
        }

        return trim(implode("\n", $p))."\n";
    }
}

<?php

namespace App\Services;

use App\Models\Policia;
use App\Support\AppState;
use App\Support\Ausencias;
use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use App\Support\Fechas;
use Illuminate\Support\Facades\DB;

/**
 * Mapa policial (mapaService.js + mapaTiposService.js). Apuntes en app_puntos; prioridad, estado,
 * fecha y geometría van dentro de `recorrido` (jsonb {v:1,…}) como en la app anterior.
 * Catálogo de tipos en meta.mapaTipos. Cualquier agente puede crear y corregir apuntes y tipos.
 */
class MapaService
{
    public const TABLA = 'app_puntos';

    public const CENTRO = [39.769, 3.024];

    public const GRUPOS = ['incidencia' => 'Incidencias', 'regulacion' => 'Regulación urbana', 'operativo' => 'Operativo'];

    public const PRIORIDADES = ['baja' => 'Baja', 'media' => 'Media', 'alta' => 'Alta', 'critica' => 'Crítica'];

    public const ESTADOS = ['abierto' => 'Abierto', 'seguimiento' => 'En seguimiento', 'cerrado' => 'Cerrado'];

    /** id => [label, abrev, color, grupo, prioridadSugerida] */
    public const DEFECTO = [
        'accidente' => ['Accidente de tráfico', 'ACC', '#b91c1c', 'incidencia', 'alta'],
        'drogas' => ['Drogas / consumo', 'DRO', '#7c3aed', 'incidencia', 'media'],
        'desobediencia' => ['Desobediencia / falta de respeto', 'DES', '#6d28d9', 'incidencia', 'media'],
        'desorden_publico' => ['Desorden público', 'DPU', '#be185d', 'incidencia', 'media'],
        'vecinal' => ['Conflicto vecinal', 'VEC', '#b45309', 'incidencia', 'media'],
        'ruido' => ['Ruido / molestias', 'RUI', '#ca8a04', 'incidencia', 'media'],
        'vandalismo' => ['Vandalismo / daños', 'VAN', '#9f1239', 'incidencia', 'media'],
        'hurto' => ['Hurto / robo', 'HUR', '#c2410c', 'incidencia', 'media'],
        'pelea' => ['Pelea / agresión', 'PEL', '#dc2626', 'incidencia', 'alta'],
        'carga_descarga' => ['Carga y descarga', 'C/D', '#ea580c', 'regulacion', 'baja'],
        'minusvalidos' => ['Aparcamiento PMR', 'PMR', '#1d4ed8', 'regulacion', 'baja'],
        'acire' => ['Zona ACIRE', 'ACI', '#15803d', 'regulacion', 'baja'],
        'estacionamiento' => ['Estacionamiento indebido', 'EST', '#0369a1', 'regulacion', 'baja'],
        'vigilancia' => ['Punto de vigilancia', 'VIG', '#0f766e', 'operativo', 'baja'],
        'control_trafico' => ['Control de tráfico', 'CTR', '#1e40af', 'operativo', 'baja'],
        'punto_caliente' => ['Punto caliente', 'HOT', '#be123c', 'operativo', 'alta'],
        'otro' => ['Otro', 'OTR', '#64748b', 'operativo', 'media'],
    ];

    public function __construct(private AppState $state, private Ausencias $ausencias) {}

    private static function defectos(): array
    {
        $o = [];
        $i = 0;
        foreach (self::DEFECTO as $id => [$l, $a, $c, $g]) {
            $o[] = ['id' => $id, 'label' => $l, 'color' => $c, 'abrev' => $a, 'grupo' => $g, 'esRecorrido' => $id === 'acire', 'activo' => true, 'orden' => $i++];
        }

        return $o;
    }

    private static function normTipo(array $t, int $i): ?array
    {
        $id = trim((string) ($t['id'] ?? ''));
        if ($id === '') {
            return null;
        }
        $color = preg_match('/^#[0-9A-Fa-f]{6}$/', (string) ($t['color'] ?? '')) ? $t['color'] : '#64748b';
        $ab = mb_strtoupper(mb_substr(trim((string) ($t['abrev'] ?? '')), 0, 4)) ?: mb_strtoupper(mb_substr($id, 0, 3));

        return ['id' => $id, 'label' => trim((string) ($t['label'] ?? '')) ?: $id, 'color' => $color, 'abrev' => $ab, 'grupo' => isset(self::GRUPOS[$t['grupo'] ?? '']) ? $t['grupo'] : 'operativo',
            'esRecorrido' => ! empty($t['esRecorrido']), 'activo' => ($t['activo'] ?? true) !== false, 'orden' => is_numeric($t['orden'] ?? null) ? (int) $t['orden'] : $i];
    }

    /** Tipos guardados + los de fábrica que falten. */
    public function tipos(bool $soloActivos = false): array
    {
        return self::desde((array) ($this->state->meta()['mapaTipos'] ?? []), $soloActivos);
    }

    private static function desde(array $raw, bool $soloActivos = false): array
    {
        $raw = $raw ?: self::defectos();
        $ids = array_column($raw, 'id');
        foreach (self::defectos() as $d) {
            if (! in_array($d['id'], $ids, true)) {
                $raw[] = $d;
            }
        }
        $o = [];
        foreach (array_values($raw) as $i => $t) {
            if (is_array($t) && ($n = self::normTipo($t, $i)) && (! $soloActivos || $n['activo'])) {
                $o[$n['id']] = $n;
            }
        }
        uasort($o, fn ($a, $b) => [$a['orden'], $a['label']] <=> [$b['orden'], $b['label']]);

        return $o;
    }

    private function guardarTipos(Policia $u, callable $fn): void
    {
        $this->state->actualizar($u, function (array &$p) use ($fn) {
            $lista = array_values(self::desde((array) ($p['meta']['mapaTipos'] ?? [])));
            $fn($lista);
            $p['meta']['mapaTipos'] = array_values($lista);
        });
    }

    private static function slug(string $s): string
    {
        $s = iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s) ?: $s;
        $s = trim(preg_replace('/[^a-z0-9]+/', '_', strtolower($s)), '_');

        return substr($s, 0, 40) ?: 'tipo_'.time();
    }

    public function guardarTipo(Policia $u, ?string $id, array $d): string
    {
        $label = mb_substr(trim((string) ($d['label'] ?? '')), 0, 80);
        if ($label === '') {
            throw new ErrorNegocio('Indica un nombre para el tipo.');
        }
        $color = (string) ($d['color'] ?? '');
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw new ErrorNegocio('Indica un color válido en formato #RRGGBB.');
        }
        $datos = ['label' => $label, 'color' => $color, 'abrev' => mb_strtoupper(mb_substr(trim((string) ($d['abrev'] ?? '')), 0, 4)), 'grupo' => isset(self::GRUPOS[$d['grupo'] ?? '']) ? $d['grupo'] : 'operativo',
            'esRecorrido' => ! empty($d['esRecorrido']), 'activo' => ! array_key_exists('activo', $d) || ! empty($d['activo'])];
        $res = $id;
        $this->guardarTipos($u, function (array &$l) use ($id, $datos, &$res) {
            if ($id !== null) {
                foreach ($l as &$t) {
                    if ($t['id'] === $id) {
                        $t = array_merge($t, $datos);

                        return;
                    }
                }
                throw new ErrorNegocio('Tipo no encontrado.');
            }
            $base = self::slug($datos['label']);
            $nuevo = $base;
            for ($n = 2; in_array($nuevo, array_column($l, 'id'), true); $n++) {
                $nuevo = "{$base}_{$n}";
            }
            $l[] = ['id' => $nuevo, 'orden' => count($l)] + $datos;
            $res = $nuevo;
        });

        return $res;
    }

    /** Elimina el tipo; si hay apuntes que lo usan, lo desactiva. */
    public function eliminarTipo(Policia $u, string $id): string
    {
        $usado = DB::table(self::TABLA)->where('categoria', $id)->exists();
        $this->guardarTipos($u, function (array &$l) use ($id, $usado) {
            foreach ($l as $k => &$t) {
                if ($t['id'] === $id) {
                    if ($usado) {
                        $t['activo'] = false;
                    } else {
                        unset($l[$k]);
                    }

                    return;
                }
            }
            throw new ErrorNegocio('Tipo no encontrado.');
        });

        return $usado ? 'desactivado' : 'eliminado';
    }

    // ---------------- Apuntes ----------------

    private static function ruta(mixed $r): ?array
    {
        if (is_string($r)) {
            $r = $r === '' ? null : json_decode($r, true);
        }
        if (! is_array($r)) {
            return null;
        }
        $o = [];
        foreach ($r as $par) {
            if (is_array($par) && count($par) >= 2 && is_numeric($par[0]) && is_numeric($par[1]) && abs((float) $par[0]) <= 90 && abs((float) $par[1]) <= 180) {
                $o[] = [round((float) $par[0], 7), round((float) $par[1], 7)];
            }
        }

        return $o ?: null;
    }

    /** Apunte con los datos operativos desempaquetados. */
    public function normalizar(object $p, ?array $tipos = null): array
    {
        $tipos ??= $this->tipos();
        $r = is_string($p->recorrido) ? json_decode($p->recorrido, true) : $p->recorrido;
        $v1 = is_array($r) && (int) ($r['v'] ?? 0) === 1;
        $path = self::ruta($v1 ? ($r['path'] ?? null) : $r);
        $geo = $v1 ? ($r['geometria'] ?? null) : null;
        $geo = in_array($geo, ['punto', 'linea', 'zona'], true) ? $geo : ($path && count($path) >= 2 ? 'linea' : (($tipos[$p->categoria]['esRecorrido'] ?? false) ? 'linea' : 'punto'));
        if (($geo === 'linea' && count($path ?? []) < 2) || ($geo === 'zona' && count($path ?? []) < 3)) {
            $geo = 'punto';
        }
        [$lat, $lng] = $geo !== 'punto' && $path ? [array_sum(array_column($path, 0)) / count($path), array_sum(array_column($path, 1)) / count($path)] : [(float) $p->latitud, (float) $p->longitud];
        $t = $tipos[$p->categoria] ?? null;

        return ['id' => (int) $p->id, 'nombre' => $p->nombre, 'categoria' => $p->categoria, 'categoriaLabel' => $t['label'] ?? $p->categoria, 'abrev' => $t['abrev'] ?? '·',
            'color' => preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $p->color) ? $p->color : ($t['color'] ?? '#64748b'), 'lat' => $lat, 'lng' => $lng, 'latitud' => $p->latitud, 'longitud' => $p->longitud,
            'geometria' => $geo, 'recorrido' => $path ?? [], 'direccion' => $p->direccion, 'descripcion' => $p->descripcion,
            'prioridad' => isset(self::PRIORIDADES[$r['prioridad'] ?? '']) ? $r['prioridad'] : 'media', 'estado' => isset(self::ESTADOS[$r['estado'] ?? '']) ? $r['estado'] : 'abierto',
            'fechaHecho' => $v1 && ! empty($r['fechaHecho']) ? substr((string) $r['fechaHecho'], 0, 10) : null, 'activo' => $p->activo !== false,
            'creadoPorId' => $p->creado_por_id ? (int) $p->creado_por_id : null, 'creadoEn' => $p->creado_en, 'actualizadoEn' => $p->actualizado_en];
    }

    public function lista(array $f = []): array
    {
        $tipos = $this->tipos();
        $l = DB::table(self::TABLA)->where('activo', true)->get()->map(fn ($p) => $this->normalizar($p, $tipos));
        if (! empty($f['categorias'])) {
            $l = $l->whereIn('categoria', $f['categorias']);
        }
        if (empty($f['cerrados'])) {
            $l = $l->where('estado', '!=', 'cerrado');
        }
        if (($q = mb_strtolower(trim((string) ($f['q'] ?? '')))) !== '') {
            $l = $l->filter(fn ($p) => str_contains(mb_strtolower("{$p['nombre']} {$p['direccion']} {$p['descripcion']} {$p['categoriaLabel']}"), $q));
        }

        return $l->sortBy([fn ($a, $b) => strcmp((string) ($b['fechaHecho'] ?? $b['creadoEn']), (string) ($a['fechaHecho'] ?? $a['creadoEn'])), fn ($a, $b) => strcmp((string) $a['nombre'], (string) $b['nombre'])])->values()->all();
    }

    public function find(int $id): ?array
    {
        $p = DB::table(self::TABLA)->where('id', $id)->first();

        return $p ? $this->normalizar($p) : null;
    }

    /** Valida y empaqueta los datos de un apunte. */
    private function preparar(array $d, bool $nuevo): array
    {
        $nombre = mb_substr(trim((string) ($d['nombre'] ?? '')), 0, 200);
        if ($nombre === '') {
            throw new ErrorNegocio('Indica un título o lugar para el apunte.');
        }
        $tipos = $this->tipos();
        $cat = (string) ($d['categoria'] ?? '');
        if (! isset($tipos[$cat])) {
            throw new ErrorNegocio('Tipo no válido. Crea o activa el tipo en «Gestionar tipos».');
        }
        if ($nuevo && ! $tipos[$cat]['activo']) {
            throw new ErrorNegocio('Ese tipo está desactivado. Actívalo o elige otro.');
        }
        $geo = in_array($d['geometria'] ?? '', ['punto', 'linea', 'zona'], true) ? $d['geometria'] : 'punto';
        $path = $geo === 'punto' ? null : self::ruta($d['recorrido'] ?? null);
        if ($geo === 'linea' && count($path ?? []) < 2) {
            throw new ErrorNegocio('Un tramo necesita al menos 2 puntos en el mapa.');
        }
        if ($geo === 'zona' && count($path ?? []) < 3) {
            throw new ErrorNegocio('Una zona necesita al menos 3 puntos en el mapa.');
        }
        $lat = $d['latitud'] ?? null;
        $lng = $d['longitud'] ?? null;
        if ($path) {
            [$lat, $lng] = $path[0];
        }
        if (! is_numeric($lat) || ! is_numeric($lng)) {
            throw new ErrorNegocio('Pulsa en el mapa para fijar la ubicación.');
        }
        if (abs((float) $lat) > 90 || abs((float) $lng) > 180) {
            throw new ErrorNegocio('Coordenadas fuera de rango.');
        }
        $color = (string) ($d['color'] ?? '') ?: $tipos[$cat]['color'];
        if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $color)) {
            throw new ErrorNegocio('Indica un color válido en formato #RRGGBB.');
        }
        $fh = (string) ($d['fechaHecho'] ?? '');

        return ['nombre' => $nombre, 'categoria' => $cat, 'color' => $color, 'latitud' => (string) round((float) $lat, 7), 'longitud' => (string) round((float) $lng, 7),
            'direccion' => mb_substr(trim((string) ($d['direccion'] ?? '')), 0, 300) ?: null, 'descripcion' => mb_substr(trim((string) ($d['descripcion'] ?? '')), 0, 3000) ?: null,
            'recorrido' => json_encode(['v' => 1, 'prioridad' => isset(self::PRIORIDADES[$d['prioridad'] ?? '']) ? $d['prioridad'] : 'media', 'estado' => isset(self::ESTADOS[$d['estado'] ?? '']) ? $d['estado'] : 'abierto',
                'fechaHecho' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fh) ? $fh : ($nuevo ? Fechas::hoy() : null), 'geometria' => $geo, 'path' => $path], JSON_UNESCAPED_UNICODE)];
    }

    public function crear(Policia $u, array $d): int
    {
        $fila = $this->preparar($d, true);

        return ComoUsuario::autorizado($u, function () use ($u, $fila) {
            $id = $this->ausencias->siguienteId(self::TABLA, 'puntos');
            DB::table(self::TABLA)->insert(['id' => $id, 'activo' => true, 'creado_en' => now(), 'creado_por_id' => $u->id] + $fila);

            return $id;
        });
    }

    public function actualizar(Policia $u, int $id, array $d): void
    {
        $fila = $this->preparar($d, false);
        ComoUsuario::autorizado($u, function () use ($id, $fila) {
            $n = DB::table(self::TABLA)->where('id', $id)->update(['actualizado_en' => now()] + $fila);
            if (! $n) {
                throw new ErrorNegocio('Apunte no encontrado.');
            }
        });
    }

    public function cambiarEstado(Policia $u, int $id, string $estado): void
    {
        if (! isset(self::ESTADOS[$estado])) {
            throw new ErrorNegocio('Estado no válido.');
        }
        ComoUsuario::autorizado($u, function () use ($id, $estado) {
            $p = DB::table(self::TABLA)->where('id', $id)->lockForUpdate()->first() ?? throw new ErrorNegocio('Apunte no encontrado.');
            $r = $this->normalizar($p);
            DB::table(self::TABLA)->where('id', $id)->update(['actualizado_en' => now(), 'recorrido' => json_encode(['v' => 1, 'prioridad' => $r['prioridad'], 'estado' => $estado,
                'fechaHecho' => $r['fechaHecho'], 'geometria' => $r['geometria'], 'path' => $r['recorrido'] ?: null], JSON_UNESCAPED_UNICODE)]);
        });
    }

    public function eliminar(Policia $u, int $id): void
    {
        $p = DB::table(self::TABLA)->where('id', $id)->first() ?? throw new ErrorNegocio('Apunte no encontrado.');
        ComoUsuario::autorizado($u, fn () => DB::table(self::TABLA)->where('id', $id)->delete());
        DB::table('app_auditoria')->insert(['accion' => 'eliminar_punto_mapa', 'actor_id' => $u->id, 'actor_label' => $u->nombre ?: $u->username, 'resumen' => 'Apunte del mapa eliminado: '.$p->nombre, 'canal' => 'app']);
    }
}

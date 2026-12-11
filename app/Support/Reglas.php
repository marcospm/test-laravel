<?php

namespace App\Support;

/**
 * Reglas de Configuraciones (meta.rules) con los mismos valores por defecto que rulesService.js.
 */
class Reglas
{
    public function __construct(private AppState $state) {}

    public function ap(): array
    {
        $r = (array) ($this->state->rules()['ap'] ?? []);

        return [
            'diasApDefecto' => self::nonNegInt($r['diasApDefecto'] ?? null, 5),
            'minHorasAntelacion' => self::nonNegInt($r['minHorasAntelacion'] ?? null, 24),
            'maxHorasAntelacion' => self::nonNegInt($r['maxHorasAntelacion'] ?? null, 24 * 30),
            'minAgentesEnTurno' => self::nonNegInt($r['minAgentesEnTurno'] ?? null, 3),
        ];
    }

    /**
     * Reglas de vacaciones; con $p, aplica la cuota propia del agente (días por bloque / bloques).
     * Igual que getRules().vacaciones y getRulesForPolicia().
     */
    public function vacaciones(?object $p = null): array
    {
        $v = (array) ($this->state->rules()['vacaciones'] ?? []);
        $dpb = self::nonNegInt($v['diasPorBloque'] ?? null, 2);
        $bloques = self::nonNegInt($v['maxBloquesAnualesDefecto'] ?? null, 5);
        $r = [
            'diasPorBloque' => $dpb,
            'maxBloquesAnualesDefecto' => $bloques,
            'maxPersonasPorGrupo' => self::nonNegInt($v['maxPersonasPorGrupo'] ?? null, 2),
            'maxPersonasPlantilla' => self::posInt($v['maxPersonasPlantilla'] ?? $v['maxPersonasPorBloque'] ?? null, 3),
            'minDotacionPorTurno' => self::nonNegInt($v['minDotacionPorTurno'] ?? null, 3),
            'diasVacacionesDefecto' => self::nonNegInt($v['diasVacacionesDefecto'] ?? null, $bloques * $dpb),
            'cuotaPropia' => false,
        ];
        if ($p) {
            $propioDpb = self::intEnRango($p->dias_por_bloque ?? null, 1, 30);
            $propioBloques = self::intEnRango($p->bloques_anuales_defecto ?? null, 1, 50);
            if ($propioDpb !== null || $propioBloques !== null) {
                $r['diasPorBloque'] = $propioDpb ?? $r['diasPorBloque'];
                $r['maxBloquesAnualesDefecto'] = $propioBloques ?? $r['maxBloquesAnualesDefecto'];
                $r['diasVacacionesDefecto'] = $r['maxBloquesAnualesDefecto'] * $r['diasPorBloque'];
                $r['cuotaPropia'] = true;
            }
        }

        return $r;
    }

    /** Quién puede crear / asignar turnos extra además de admin y supervisor. */
    public function turnosExtra(): array
    {
        $r = (array) ($this->state->rules()['turnosExtra'] ?? []);
        $ids = fn ($v) => array_values(array_unique(array_filter(array_map('intval', (array) $v), fn ($n) => $n > 0)));

        return ['creadoresIds' => $ids($r['creadoresIds'] ?? []), 'asignadoresIds' => $ids($r['asignadoresIds'] ?? [])];
    }

    public function turnoEspecifico(): array
    {
        $r = (array) ($this->state->rules()['turnoEspecifico'] ?? []);

        return [
            'maxHorasPlazoSolicitud' => self::nonNegInt($r['maxHorasPlazoSolicitud'] ?? null, 6),
            'asignadoresIds' => array_values(array_filter(array_map('intval', (array) ($r['asignadoresIds'] ?? [])), fn ($n) => $n > 0)),
        ];
    }

    public function prolongacion(): array
    {
        $r = (array) ($this->state->rules()['prolongacion'] ?? []);

        return ['maxHorasPlazoSolicitud' => self::nonNegInt($r['maxHorasPlazoSolicitud'] ?? null, 6)];
    }

    public function compensacion(): array
    {
        $r = (array) ($this->state->rules()['compensacion'] ?? []);

        return ['minAgentesEnTurno' => self::nonNegInt($r['minAgentesEnTurno'] ?? null, 1)];
    }

    /** Festivo oficial o evento de alta asistencia marcado en Configuraciones. */
    public function esDiaEspecial(string $fecha): bool
    {
        foreach ((array) ($this->state->rules()['diasEspeciales'] ?? []) as $d) {
            if (substr((string) ($d['fecha'] ?? ''), 0, 10) === substr($fecha, 0, 10)) {
                return true;
            }
        }

        return false;
    }

    /** @return array{inicio:?string, fin:?string} */
    public function santAntoni(): array
    {
        $sa = (array) ($this->state->rules()['santAntoni'] ?? []);
        $f = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}/', $v) ? substr($v, 0, 10) : null;

        return ['inicio' => $f($sa['inicio'] ?? null), 'fin' => $f($sa['fin'] ?? null)];
    }

    public function telegram(): array
    {
        $tg = (array) ($this->state->rules()['telegram'] ?? []);

        return [
            'enabled' => is_bool($tg['enabled'] ?? null) ? $tg['enabled'] : true,
            'redirectAll' => ($tg['redirectAll'] ?? false) === true,
            'redirectChatId' => self::chatId($tg['redirectChatId'] ?? null),
            'notifyGrupoProlongacion' => ($tg['notifyGrupoProlongacion'] ?? false) === true,
        ];
    }

    /** Preferencias de avisos del agente (meta.notifPrefsByUser). */
    public function prefsAvisos(int $policiaId): array
    {
        $p = (array) ($this->state->meta()['notifPrefsByUser'][(string) $policiaId] ?? []);

        return [
            'appEnabled' => ($p['appEnabled'] ?? true) !== false,
            'appByKey' => (array) ($p['appByKey'] ?? []),
            'telegramByKey' => (array) ($p['telegramByKey'] ?? []),
        ];
    }

    /** Copia de seguridad de chat IDs guardada en meta (la usa la app original). */
    public function chatIdRespaldo(int $policiaId): ?string
    {
        return self::chatId($this->state->meta()['policiasTelegramChatIds'][(string) $policiaId] ?? null);
    }

    public function nextId(string $coleccion): int
    {
        return (int) ($this->state->payload()['nextIds'][$coleccion] ?? 1);
    }

    public static function chatId(mixed $v): ?string
    {
        $s = trim((string) $v);

        return preg_match('/^(-?\d+|@[A-Za-z0-9_]{4,})$/', $s) ? $s : null;
    }

    private static function posInt(mixed $v, int $def): int
    {
        return is_numeric($v) && (float) $v > 0 ? (int) floor((float) $v) : $def;
    }

    private static function intEnRango(mixed $v, int $min, int $max): ?int
    {
        if ($v === null || $v === '' || ! is_numeric($v)) {
            return null;
        }
        $n = (int) $v;

        return $n >= $min && $n <= $max ? $n : null;
    }

    private static function nonNegInt(mixed $v, int $def): int
    {
        if (is_numeric($v) && (float) $v >= 0) {
            return (int) floor((float) $v);
        }

        return $def;
    }
}

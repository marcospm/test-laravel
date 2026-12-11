<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Agente de la plantilla. Tabla `policias` de Supabase (ya existente).
 *
 * El login se valida contra Supabase Auth (`auth.users`), enlazado por `auth_user_id`.
 */
class Policia extends Authenticatable
{
    protected $table = 'policias';

    public $timestamps = false;

    /** La tabla no tiene columna remember_token. */
    protected $rememberTokenName = '';

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
            'eliminado' => 'boolean',
            'en_practicas' => 'boolean',
            'grupo' => 'integer',
        ];
    }

    /** Roles normalizados (ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_POLICIA…), como en la app original. */
    public function roles(): array
    {
        $raw = $this->getAttributes()['roles'] ?? null;
        if (is_string($raw) && preg_match('/^\s*\{(.*)\}\s*$/s', $raw, $m)) {
            // Columna text[] de Postgres: llega como literal «{ROLE_POLICIA,ROLE_ADMIN}» (con comillas si hace falta).
            $list = $m[1] === '' ? [] : array_map(fn ($x) => stripcslashes(trim($x, " \t\"")), str_getcsv($m[1], ',', '"', '\\'));
        } elseif (is_string($raw)) {
            $decoded = json_decode($raw, true);
            $list = is_array($decoded) ? $decoded : (str_contains($raw, ',') ? explode(',', $raw) : [$raw]);
        } else {
            $list = is_array($raw) ? $raw : [];
        }

        $alias = [
            'admin' => 'ROLE_ADMIN',
            'role_admin' => 'ROLE_ADMIN',
            'supervisor' => 'ROLE_SUPERVISOR',
            'role_supervisor' => 'ROLE_SUPERVISOR',
            'policia' => 'ROLE_POLICIA',
            'usuario' => 'ROLE_POLICIA',
            'role_policia' => 'ROLE_POLICIA',
            'vestuario' => 'ROLE_RESPONSABLE_VESTUARIO',
            'role_responsable_vestuario' => 'ROLE_RESPONSABLE_VESTUARIO',
            'armamento' => 'ROLE_RESPONSABLE_ARMAMENTO',
            'role_responsable_armamento' => 'ROLE_RESPONSABLE_ARMAMENTO',
            'tutor' => 'ROLE_POLICIA_TUTOR',
            'policia_tutor' => 'ROLE_POLICIA_TUTOR',
            'role_policia_tutor' => 'ROLE_POLICIA_TUTOR',
        ];

        $out = [];
        foreach ($list as $r) {
            $key = trim((string) $r);
            if ($key === '') {
                continue;
            }
            $out[$alias[strtolower($key)] ?? $key] = true;
        }

        return array_keys($out);
    }

    /**
     * Valor para guardar en policias.roles respetando el tipo real de la columna
     * (text[] en Supabase; jsonb en otras instalaciones).
     */
    public static function rolesParaBd(array $roles): string
    {
        static $tipo = null;
        $tipo ??= (string) (\Illuminate\Support\Facades\DB::table('information_schema.columns')
            ->where('table_schema', 'public')->where('table_name', 'policias')->where('column_name', 'roles')->value('data_type') ?? 'jsonb');
        $roles = array_values(array_unique(array_map('strval', $roles)));
        if (strtoupper($tipo) === 'ARRAY') {
            return '{'.implode(',', array_map(fn ($r) => '"'.addcslashes($r, '"\\').'"', $roles)).'}';
        }

        return json_encode($roles);
    }

    public function isAdmin(): bool
    {
        return in_array('ROLE_ADMIN', $this->roles(), true);
    }

    public function isSupervisor(): bool
    {
        return in_array('ROLE_SUPERVISOR', $this->roles(), true);
    }

    public function etiqueta(): string
    {
        return (string) ($this->numero_interno ?: $this->username);
    }
}

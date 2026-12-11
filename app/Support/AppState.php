<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Acceso a cuadrante_app_state.payload (fila id=1): meta, reglas y configuración.
 * Se lee una sola vez por petición.
 */
class AppState
{
    /** Módulos del inicio (id => [etiqueta, grupo, solo]). Igual que DASHBOARD_MODULOS. */
    public const MODULOS = [
        'cuadrante' => ['Ver cuadrante', 'Cuadrante', null],
        'miCuadrante' => ['Mi cuadrante', 'Cuadrante', null],
        'perfil' => ['Mi perfil', 'Mi cuenta', null],
        'notificaciones' => ['Mis notificaciones', 'Mi cuenta', null],
        'cambios' => ['Cambios de turno', 'Permisos y cambios', null],
        'ap' => ['AP', 'Permisos y cambios', null],
        'bajas' => ['Bajas', 'Permisos y cambios', null],
        'compensacion' => ['Compensación', 'Permisos y cambios', null],
        'vacaciones' => ['Vacaciones', 'Permisos y cambios', null],
        'prolongacion' => ['Prolongación', 'Refuerzos y horas', null],
        'turnosEspecificos' => ['Turnos/horas especiales', 'Refuerzos y horas', null],
        'turnosExtra' => ['Turnos extra', 'Refuerzos y horas', null],
        'prioridadExtra' => ['Prioridad horas extra', 'Refuerzos y horas', null],
        'hojasServicio' => ['Hojas de servicio', 'Documentación e informes', null],
        'ordenesServicio' => ['Órdenes de servicio', 'Documentación e informes', null],
        'informeFinDeSemana' => ['Informe semanal', 'Documentación e informes', null],
        'reportes' => ['Reportes', 'Documentación e informes', null],
        'mapa' => ['Mapa policial', 'Documentación e informes', null],
        'vestuario' => ['Vestuario', 'Material y buzón', null],
        'armamento' => ['Armamento', 'Material y buzón', null],
        'sugerencias' => ['Buzón de sugerencias', 'Material y buzón', null],
        'historialCambios' => ['Historial cambios', 'Seguimiento', 'mando'],
        'auditoria' => ['Auditoría', 'Seguimiento', 'admin'],
        'policias' => ['Policías', 'Personal', 'admin'],
        'especialidades' => ['Especialidades', 'Personal', 'admin'],
        'cuadrantes' => ['Cuadrantes', 'Planificación', 'admin'],
        'configuraciones' => ['Configuraciones', 'Planificación', 'admin'],
        'configuracionWeb' => ['Configuración web', 'Planificación', 'admin'],
    ];

    private const VISIBLES_DEFECTO = ['sugerencias', 'informeFinDeSemana', 'ordenesServicio', 'auditoria'];

    private ?array $payload = null;

    public function payload(): array
    {
        if ($this->payload === null) {
            try {
                $raw = DB::table('cuadrante_app_state')->where('id', 1)->value('payload');
                $this->payload = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
            } catch (Throwable $e) {
                report($e);
                $this->payload = [];
            }
        }

        return $this->payload;
    }

    public function meta(): array
    {
        return (array) ($this->payload()['meta'] ?? []);
    }

    public function rules(): array
    {
        return (array) ($this->meta()['rules'] ?? []);
    }

    /** ¿El inicio muestra este acceso? (dashboardModuloVisible) */
    public function moduloVisible(string $id): bool
    {
        if ($id === 'configuraciones') {
            return true;
        }
        $mods = $this->rules()['dashboard']['modulos'] ?? null;
        if (is_array($mods) && is_bool($mods[$id] ?? null)) {
            return $mods[$id];
        }

        return in_array($id, self::VISIBLES_DEFECTO, true);
    }

    /**
     * Modifica el payload con la fila bloqueada (evita pisar cambios simultáneos). $fn recibe el payload
     * por referencia. Se ejecuta como el usuario: la base de datos solo deja cambiar meta.rules al admin.
     */
    public function actualizar(\App\Models\Policia $u, callable $fn): array
    {
        $nuevo = ComoUsuario::run($u, function () use ($fn) {
            $raw = DB::table('cuadrante_app_state')->where('id', 1)->lockForUpdate()->value('payload');
            $payload = is_string($raw) ? (json_decode($raw, true) ?: []) : (array) $raw;
            $reglasAntes = $payload['meta']['rules'] ?? null;
            $fn($payload);
            $json = json_encode($payload, JSON_UNESCAPED_UNICODE);
            if (is_array($payload['meta'] ?? null) && array_key_exists('rules', $payload['meta']) && $payload['meta']['rules'] == $reglasAntes) {
                // Reglas sin cambios: se conserva el JSON exacto guardado ({} no pasa a ser []), para que
                // la protección de la base de datos no lo tome como un cambio de reglas hecho por un no-admin.
                DB::update("update cuadrante_app_state set payload = jsonb_set(?::jsonb, '{meta,rules}', payload->'meta'->'rules') where id = 1 and payload->'meta'->'rules' is not null", [$json])
                    || DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => $json]);
            } else {
                DB::table('cuadrante_app_state')->where('id', 1)->update(['payload' => $json]);
            }

            return $payload;
        });
        $this->payload = $nuevo;

        return $nuevo;
    }
}

<?php

namespace App\Http\Controllers;

use App\Support\AppState;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    /** Módulos ya migrados a Laravel: id => [ruta, parámetros]. */
    public const MIGRADOS = [
        'cuadrante' => ['cuadrante', []],
        'miCuadrante' => ['cuadrante', ['mine' => 1]],
        'perfil' => ['perfil', []],
        'ap' => ['ap.index', []],
        'compensacion' => ['compensacion.index', []],
        'bajas' => ['bajas.index', []],
        'vacaciones' => ['vacaciones.index', []],
        'cambios' => ['cambios.index', []],
        'prolongacion' => ['prolongacion.index', []],
        'turnosExtra' => ['turnos-extra.index', []],
        'turnosEspecificos' => ['turnos-especificos.index', []],
        'hojasHorasExtra' => ['hojas.index', []],
        'hojasServicio' => ['hojas-servicio.index', []],
        'informeFinDeSemana' => ['informes-fds.index', []],
        'reportes' => ['reportes.index', []],
        'mapa' => ['mapa.index', []],
        'especialidades' => ['especialidades.index', []],
        'policias' => ['policias.index', []],
        'cuadrantes' => ['cuadrantes.admin', []],
        'configuraciones' => ['configuraciones', []],
        'auditoria' => ['auditoria', []],
        'notificaciones' => ['notificaciones', []],
        'sugerencias' => ['sugerencias.index', []],
        'ordenesServicio' => ['ordenes.index', []],
        'vestuario' => ['material.index', ['tipo' => 'vestuario']],
        'armamento' => ['material.index', ['tipo' => 'armamento']],
        'configuracionWeb' => ['web.edit', []],
        'prioridadExtra' => ['prioridad.index', []],
        'historialCambios' => ['cambios.historial', []],
    ];

    public function index(Request $request, AppState $state)
    {
        $user = $request->user();
        $admin = $user->isAdmin();
        $supervisor = $user->isSupervisor();

        $pendientes = rescue(fn () => app(\App\Services\PendientesService::class)->items($user), [], true);
        $claveTipo = ['ap' => 'ap', 'bajas' => 'bajas', 'compensacion' => 'compensacion', 'vacaciones' => 'vacaciones', 'cambios' => 'cambios',
            'prolongacion' => 'prolongacion', 'turnosEspecificos' => 'turnos-especificos', 'vestuario' => 'vestuario', 'armamento' => 'armamento',
            'sugerencias' => 'sugerencias', 'hojasHorasExtra' => 'hojasHorasExtra'];
        // Un módulo desactivado no se puede abrir (ModuloActivo): sus pendientes no se enseñan, salvo al admin.
        if (! $admin) {
            $moduloDe = array_flip($claveTipo);
            $pendientes = array_values(array_filter($pendientes, fn ($p) => ! isset(AppState::MODULOS[$moduloDe[$p['tipo']] ?? '']) || $state->moduloVisible($moduloDe[$p['tipo']])));
        }
        $porTipo = collect($pendientes)->countBy('tipo')->all();
        // El menú de gestión (solo admin/mando) se ve siempre: ocultarlo dejaría al admin sin acceso.
        $siempre = ['policias', 'especialidades', 'cuadrantes', 'configuraciones', 'configuracionWeb', 'auditoria', 'historialCambios'];
        $boton = function (string $id, string $clase = 'btn-secondary') use ($state, $siempre, $porTipo, $claveTipo) {
            if (! in_array($id, $siempre, true) && ! $state->moduloVisible($id)) {
                return null;
            }
            $n = $porTipo[$claveTipo[$id] ?? ''] ?? 0;

            return [
                'label' => AppState::MODULOS[$id][0].($n ? " ({$n})" : ''),
                'href' => self::href($id),
                'clase' => $clase,
                'migrado' => isset(self::MIGRADOS[$id]),
            ];
        };

        $seccion = fn (string $titulo, array $botones) => ['titulo' => $titulo, 'botones' => array_values(array_filter($botones))];

        $usuario = array_filter([
            $seccion('Cuadrante', [$boton('cuadrante', 'btn-primary'), $boton('miCuadrante')]),
            $seccion('Mi cuenta', [$boton('perfil'), $boton('notificaciones')]),
            $seccion('Permisos y cambios', array_map($boton, ['cambios', 'ap', 'bajas', 'compensacion', 'vacaciones'])),
            $seccion('Refuerzos y horas', array_map($boton, ['prolongacion', 'turnosEspecificos', 'turnosExtra', 'prioridadExtra'])),
            $seccion('Documentación e informes', array_map($boton, ['hojasServicio', 'ordenesServicio', 'informeFinDeSemana', 'reportes', 'mapa'])),
            $seccion('Material y buzón', array_map($boton, ['vestuario', 'armamento', 'sugerencias'])),
        ], fn ($s) => $s['botones']);

        $supervisorSecciones = ($supervisor && ! $admin)
            ? array_filter([$seccion('Equipo', [$boton('historialCambios', 'btn-oficial')])], fn ($s) => $s['botones'])
            : [];

        $adminSecciones = $admin ? array_filter([
            $seccion('Personal', [$boton('policias', 'btn-admin'), $boton('especialidades', 'btn-admin')]),
            $seccion('Planificación', [$boton('cuadrantes', 'btn-admin'), $boton('configuraciones', 'btn-admin'), $boton('configuracionWeb', 'btn-admin')]),
            $seccion('Seguimiento', [$boton('historialCambios', 'btn-admin'), $boton('auditoria', 'btn-admin')]),
        ], fn ($s) => $s['botones']) : [];

        $numero = trim((string) ($user->numero_interno ?: $user->username));
        $nombre = trim((string) $user->nombre);

        return view('dashboard', [
            'user' => $user,
            'saludo' => implode(', ', array_filter([$numero, $nombre !== $numero ? $nombre : ''])),
            'rol' => $admin ? 'Administrador' : ($supervisor ? 'Supervisor' : 'Usuario'),
            'admin' => $admin,
            'usuario' => array_values($usuario),
            'supervisor' => array_values($supervisorSecciones),
            'adminSecciones' => array_values($adminSecciones),
            'pendientes' => $pendientes,
        ]);
    }

    /** Página para módulos que aún no están en la versión Laravel. */
    public function pendiente(string $modulo)
    {
        abort_unless(isset(AppState::MODULOS[$modulo]), 404);

        return view('pendiente', ['titulo' => AppState::MODULOS[$modulo][0]]);
    }

    public static function href(string $id): string
    {
        if (isset(self::MIGRADOS[$id])) {
            [$ruta, $params] = self::MIGRADOS[$id];

            return route($ruta, $params);
        }

        return route('modulo.pendiente', $id);
    }
}

<?php

use App\Http\Controllers\ApController;
use App\Http\Controllers\BajaController;
use App\Http\Controllers\CambioController;
use App\Http\Controllers\CompensacionController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\ConfiguracionController;
use App\Http\Controllers\CuadranteAdminController;
use App\Http\Controllers\CuadranteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\MaterialController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\OrdenServicioController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PoliciaAdminController;
use App\Http\Controllers\EspecialidadController;
use App\Http\Controllers\HojaHorasExtraController;
use App\Http\Controllers\PrioridadController;
use App\Http\Controllers\TurnoEspecificoController;
use App\Http\Controllers\ProlongacionController;
use App\Http\Controllers\SugerenciaController;
use App\Http\Controllers\TurnoExtraController;
use App\Http\Controllers\WebController;
use App\Http\Controllers\VacacionesController;
use Illuminate\Support\Facades\Route;

// «/» lleva al login (o al inicio de la intranet si ya hay sesión). La web pública sigue en /web.
Route::get('/', fn () => redirect(auth()->check() ? '/inicio' : '/login'));
Route::get('/web', [WebController::class, 'home'])->name('web.home');
Route::get('/vista', [CuadranteController::class, 'vista'])->name('vista');
Route::get('/vista.html', [CuadranteController::class, 'vista']);

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::get('/inicio', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/cuadrante', [CuadranteController::class, 'mensual'])->name('cuadrante');

    Route::get('/perfil', [PerfilController::class, 'show'])->name('perfil');
    Route::post('/perfil/telegram', [PerfilController::class, 'telegram'])->name('perfil.telegram');
    Route::post('/perfil/telegram/probar', [PerfilController::class, 'probarTelegram'])->name('perfil.telegram.probar')->middleware('throttle:5,1');
    Route::post('/perfil/antiguedad', [PerfilController::class, 'antiguedad'])->name('perfil.antiguedad');
    Route::post('/perfil/password', [PerfilController::class, 'password'])->name('perfil.password')->middleware('throttle:5,1');

    // Vestuario y armamento
    // 'modulo:x': si x está desmarcado en «Menú del inicio», solo el admin entra (ModuloActivo).
    Route::prefix('{tipo}')->where(['tipo' => 'vestuario|armamento'])->middleware('modulo:@tipo')->name('material.')->controller(MaterialController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}/{accion}', 'accion')->whereNumber('id')->where('accion', 'aprobar|rechazar|cancelar')->name('accion');
    });

    // Órdenes de servicio
    Route::middleware('modulo:ordenesServicio')->group(function () {
        Route::get('/ordenes-servicio', [OrdenServicioController::class, 'index'])->name('ordenes.index');
        Route::post('/ordenes-servicio', [OrdenServicioController::class, 'store'])->middleware('throttle:10,1')->name('ordenes.store');
        Route::post('/ordenes-servicio/{id}/telegram', [OrdenServicioController::class, 'telegram'])->whereNumber('id')->middleware('throttle:10,1')->name('ordenes.telegram');
        Route::post('/ordenes-servicio/{id}/eliminar', [OrdenServicioController::class, 'destroy'])->whereNumber('id')->name('ordenes.destroy');
    });

    // Buzón de sugerencias
    Route::prefix('sugerencias')->middleware('modulo:sugerencias')->name('sugerencias.')->controller(SugerenciaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->middleware('throttle:10,1')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
    });

    // Notificaciones
    Route::get('/notificaciones', [NotificacionController::class, 'index'])->name('notificaciones');
    Route::get('/notificaciones/{id}/abrir', [NotificacionController::class, 'abrir'])->name('notificaciones.abrir');
    Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'leerTodas'])->name('notificaciones.leerTodas');
    Route::post('/notificaciones/borrar-leidas', [NotificacionController::class, 'borrarLeidas'])->name('notificaciones.borrarLeidas');
    Route::post('/notificaciones/preferencias', [NotificacionController::class, 'preferencias'])->name('notificaciones.preferencias');

    // Ausencias: AP, compensación y bajas (mismas pantallas y acciones).
    $ausencias = [
        'ap' => ApController::class,
        'compensacion' => CompensacionController::class,
        'bajas' => BajaController::class,
        'vacaciones' => VacacionesController::class,
    ];
    foreach ($ausencias as $ruta => $ctrl) {
        Route::prefix($ruta)->middleware("modulo:{$ruta}")->name("{$ruta}.")->controller($ctrl)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/nueva', 'create')->name('create');
            Route::get('/turnos', 'turnos')->name('turnos');
            Route::post('/', 'store')->name('store');
            Route::get('/{id}', 'show')->whereNumber('id')->name('show');
            Route::post('/{id}/aprobar', 'aprobar')->whereNumber('id')->name('aprobar');
            Route::post('/{id}/rechazar', 'rechazar')->whereNumber('id')->name('rechazar');
            Route::post('/{id}/cancelar', 'cancelar')->whereNumber('id')->name('cancelar');
        });
    }
    Route::get('/bajas/{id}/editar', [BajaController::class, 'edit'])->whereNumber('id')->middleware('modulo:bajas')->name('bajas.edit');
    Route::post('/bajas/{id}/editar', [BajaController::class, 'update'])->whereNumber('id')->middleware('modulo:bajas')->name('bajas.update');
    Route::middleware('rol:admin')->group(function () {
        Route::get('/vacaciones/{id}/editar', [VacacionesController::class, 'edit'])->whereNumber('id')->name('vacaciones.edit');
        Route::post('/vacaciones/{id}/editar', [VacacionesController::class, 'update'])->whereNumber('id')->name('vacaciones.update');
        Route::post('/vacaciones/{id}/eliminar', [VacacionesController::class, 'destroy'])->whereNumber('id')->name('vacaciones.destroy');
    });

    // Cambios de turno
    Route::prefix('cambios')->middleware('modulo:cambios')->name('cambios.')->controller(CambioController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::get('/asignaciones', 'asignaciones')->name('asignaciones');
        Route::get('/sugerencias', 'sugerencias')->name('sugerencias');
        Route::get('/historial', 'historial')->middleware('rol:mando')->name('historial');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        foreach (['aceptar', 'aprobar', 'rechazar', 'cancelar'] as $accion) {
            Route::post("/{id}/{$accion}", $accion)->whereNumber('id')->name($accion);
        }
    });

    // Prolongación de jornada
    Route::prefix('prolongacion')->middleware('modulo:prolongacion')->name('prolongacion.')->controller(ProlongacionController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nueva', 'create')->name('create');
        Route::get('/asignar', 'asignarForm')->name('asignarForm');
        Route::get('/turnos', 'turnos')->name('turnos');
        Route::post('/', 'store')->name('store');
        Route::post('/asignar', 'asignar')->name('asignar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}/editar', 'update')->whereNumber('id')->name('update');
        foreach (['aprobar', 'rechazar', 'cancelar'] as $accion) {
            Route::post("/{id}/{$accion}", $accion)->whereNumber('id')->name($accion);
        }
    });

    // Turnos extra (Sa Pobla y otros municipios) y prioridad
    Route::prefix('turnos-extra')->middleware('modulo:turnosExtra')->name('turnos-extra.')->controller(TurnoExtraController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::get('/vacaciones', 'vacaciones')->name('vacaciones');
        Route::post('/vacaciones', 'publicarVacacion')->middleware('throttle:60,1')->name('publicarVacacion');
        Route::post('/cobertura', 'publicarCobertura')->middleware('throttle:60,1')->name('publicarCobertura');
        Route::post('/', 'store')->middleware('throttle:20,1')->name('store');
        Route::get('/{ref}', 'show')->where('ref', '(local|mun)-\d+')->name('show');
        Route::get('/{ref}/editar', 'edit')->where('ref', '(local|mun)-\d+')->name('edit');
        Route::post('/{ref}/editar', 'update')->where('ref', '(local|mun)-\d+')->name('update');
        Route::post('/{ref}/{accion}', 'accion')->where(['ref' => '(local|mun)-\d+', 'accion' => '[a-z]+'])->middleware('throttle:60,1')->name('accion');
    });
    Route::get('/prioridad', [PrioridadController::class, 'index'])->middleware('modulo:prioridadExtra')->name('prioridad.index');
    Route::get('/prioridad/{id}', [PrioridadController::class, 'show'])->whereNumber('id')->middleware('modulo:prioridadExtra')->name('prioridad.show');

    // Turnos específicos (horas de especialidad) y especialidades (admin)
    Route::prefix('turnos-especificos')->middleware('modulo:turnosEspecificos')->name('turnos-especificos.')->controller(TurnoEspecificoController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::get('/asignar', 'asignarForm')->name('asignarForm');
        Route::post('/', 'store')->name('store');
        Route::post('/asignar', 'asignar')->name('asignar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}/editar', 'update')->whereNumber('id')->name('update');
        foreach (['aprobar', 'rechazar', 'cancelar'] as $accion) {
            Route::post("/{id}/{$accion}", $accion)->whereNumber('id')->name($accion);
        }
    });
    Route::prefix('especialidades')->name('especialidades.')->middleware('rol:admin')->controller(EspecialidadController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'guardar')->name('store');
        Route::post('/{id}', 'guardar')->whereNumber('id')->name('update');
        Route::post('/{id}/eliminar', 'eliminar')->whereNumber('id')->name('destroy');
        Route::post('/{id}/asignar', 'asignar')->whereNumber('id')->name('asignar');
        Route::post('/{id}/quitar/{pid}', 'quitar')->whereNumber(['id', 'pid'])->name('quitar');
    });

    // Hojas de horas extra
    Route::prefix('hojas-horas-extra')->name('hojas.')->controller(HojaHorasExtraController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/enviadas', 'pendientes')->name('pendientes');
        Route::get('/{origen}/{ref}', 'form')->where('origen', 'local|municipal')->whereNumber('ref')->name('form');
        Route::post('/{origen}/{ref}', 'guardar')->where('origen', 'local|municipal')->whereNumber('ref')->name('guardar');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::post('/{id}/procesar', 'procesar')->whereNumber('id')->name('procesar');
    });

    // Hojas de servicio (una por día y turno; cualquier agente las completa)
    Route::prefix('hojas-servicio')->middleware('modulo:hojasServicio')->name('hojas-servicio.')->controller(\App\Http\Controllers\HojaServicioController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'show')->whereNumber('id')->name('show');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/agentes', 'agentes')->whereNumber('id')->name('agentes');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
    });

    // Informes de fin de semana (comunicado de intervenciones vie–dom)
    Route::prefix('informes-fin-de-semana')->middleware('modulo:informeFinDeSemana')->name('informes-fds.')->controller(\App\Http\Controllers\InformeFdsController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/importar', 'importar')->whereNumber('id')->name('importar');
        Route::get('/{id}/word', 'word')->whereNumber('id')->name('word');
        Route::post('/{id}/telegram', 'telegram')->whereNumber('id')->name('telegram');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
    });

    // Reportes (mismo alcance para todo el plantel)
    Route::prefix('reportes')->middleware('modulo:reportes')->name('reportes.')->controller(\App\Http\Controllers\ReporteController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/balance-servicios', 'balance')->name('balance');
        Route::get('/fin-de-semana', fn () => redirect()->route('informes-fds.index'));
        Route::get('/{tipo}', 'ver')->where('tipo', 'turnos-extra|prolongacion|turnos-especificos|policia-tutor')->name('ver');
    });

    // Mapa policial (cualquier agente crea y corrige apuntes y tipos)
    Route::prefix('mapa')->middleware('modulo:mapa')->name('mapa.')->controller(\App\Http\Controllers\MapaController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}/editar', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/estado', 'estado')->whereNumber('id')->name('estado');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
        Route::get('/tipos', 'tipos')->name('tipos');
        Route::post('/tipos', 'guardarTipo')->name('tipos.store');
        Route::post('/tipos/{id}', 'guardarTipo')->where('id', '[a-z0-9_]+')->name('tipos.update');
        Route::post('/tipos/{id}/eliminar', 'eliminarTipo')->where('id', '[a-z0-9_]+')->name('tipos.destroy');
    });

    // Administración de policías (solo admin) e impersonación
    Route::prefix('policias')->name('policias.')->middleware('rol:admin')->controller(PoliciaAdminController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/grupos', 'grupos')->name('grupos');
        Route::get('/nuevo', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{id}', 'edit')->whereNumber('id')->name('edit');
        Route::post('/{id}', 'update')->whereNumber('id')->name('update');
        Route::post('/{id}/eliminar', 'destroy')->whereNumber('id')->name('destroy');
        Route::post('/{id}/acceso', 'acceso')->whereNumber('id')->middleware('throttle:10,1')->name('acceso');
        Route::post('/{id}/impersonar', 'impersonar')->whereNumber('id')->name('impersonar');
        Route::post('/{id}/probar-telegram', 'probarTelegram')->whereNumber('id')->middleware('throttle:5,1')->name('probarTelegram');
        Route::post('/{id}/tutor', 'tutorCrear')->whereNumber('id')->name('tutorCrear');
        Route::post('/{id}/tutor/{periodo}/quitar', 'tutorQuitar')->whereNumber(['id', 'periodo'])->name('tutorQuitar');
    });
    Route::post('/impersonacion/salir', [PoliciaAdminController::class, 'dejarImpersonar'])->name('impersonacion.salir');

    // Cuadrantes (solo admin)
    Route::prefix('cuadrantes')->name('cuadrantes.')->middleware('rol:admin')->controller(CuadranteAdminController::class)->group(function () {
        Route::get('/', 'index')->name('admin');
        Route::post('/generar', 'generar')->name('generar');
        Route::post('/eliminar', 'eliminar')->name('eliminar');
        Route::get('/ajuste', 'ajuste')->name('ajuste');
        Route::post('/ajuste', 'aplicarAjuste')->name('aplicarAjuste');
        Route::post('/ajuste/quitar', 'quitarAjuste')->name('quitarAjuste');
    });

    // Configuraciones (solo admin)
    Route::middleware('rol:admin')->group(function () {
        Route::match(['get', 'post'], '/configuraciones/pin', fn () => redirect()->route('configuraciones'))->middleware('pin.config')->name('configuraciones.pin');
        Route::get('/configuraciones', [ConfiguracionController::class, 'index'])->middleware('pin.config')->name('configuraciones');
        Route::get('/auditoria', [AuditoriaController::class, 'index'])->name('auditoria');
        Route::get('/configuracion-web', [WebController::class, 'edit'])->middleware('pin.config')->name('web.edit');
        Route::post('/configuracion-web', [WebController::class, 'update'])->middleware('pin.config')->name('web.update');
        Route::post('/configuraciones', [ConfiguracionController::class, 'guardar'])->middleware('pin.config')->name('configuraciones.guardar');
        Route::post('/configuraciones/probar-telegram', [ConfiguracionController::class, 'probarTelegram'])->middleware(['throttle:5,1', 'pin.config'])->name('configuraciones.probarTelegram');
    });

    Route::get('/modulo/{modulo}', [DashboardController::class, 'pendiente'])->name('modulo.pendiente');

    Route::get('/sesion/actividad', fn () => response()->noContent())->name('sesion.actividad');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});

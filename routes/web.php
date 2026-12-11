<?php

use App\Http\Controllers\ApController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuadranteController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PerfilController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/inicio');
    Route::get('/inicio', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/cuadrante', [CuadranteController::class, 'mensual'])->name('cuadrante');

    Route::get('/perfil', [PerfilController::class, 'show'])->name('perfil');
    Route::post('/perfil/telegram', [PerfilController::class, 'telegram'])->name('perfil.telegram');
    Route::post('/perfil/telegram/probar', [PerfilController::class, 'probarTelegram'])->name('perfil.telegram.probar')->middleware('throttle:5,1');
    Route::post('/perfil/antiguedad', [PerfilController::class, 'antiguedad'])->name('perfil.antiguedad');
    Route::post('/perfil/password', [PerfilController::class, 'password'])->name('perfil.password')->middleware('throttle:5,1');

    // Asuntos personales (AP)
    Route::get('/ap', [ApController::class, 'index'])->name('ap.index');
    Route::get('/ap/nueva', [ApController::class, 'create'])->name('ap.create');
    Route::get('/ap/turnos', [ApController::class, 'turnos'])->name('ap.turnos');
    Route::post('/ap', [ApController::class, 'store'])->name('ap.store');
    Route::get('/ap/{id}', [ApController::class, 'show'])->whereNumber('id')->name('ap.show');
    Route::post('/ap/{id}/aprobar', [ApController::class, 'aprobar'])->whereNumber('id')->name('ap.aprobar');
    Route::post('/ap/{id}/rechazar', [ApController::class, 'rechazar'])->whereNumber('id')->name('ap.rechazar');
    Route::post('/ap/{id}/cancelar', [ApController::class, 'cancelar'])->whereNumber('id')->name('ap.cancelar');

    Route::get('/modulo/{modulo}', [DashboardController::class, 'pendiente'])->name('modulo.pendiente');

    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});

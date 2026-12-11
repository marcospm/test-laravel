<?php

use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\CuadranteController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:10,1');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/', '/cuadrante');
    Route::get('/cuadrante', [CuadranteController::class, 'mensual'])->name('cuadrante');
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');
});

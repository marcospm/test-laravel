<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Una lectura de cuadrante_app_state por petición.
        $this->app->scoped(\App\Support\AppState::class);

        // Límites de intentos (login, PIN, contraseña, Telegram…). En Wasmer cada petición puede
        // caer en una instancia nueva, así que una caché en memoria o en disco no los cuenta:
        // se guardan en la tabla `cache` de la base si existe (supabase/laravel_cache.sql).
        $this->app->singleton(\Illuminate\Cache\RateLimiter::class, function ($app) {
            $store = $app['config']->get('cache.limiter') ?: $app['config']->get('cache.default');
            try {
                $tabla = $app['config']->get('cache.stores.database.table', 'cache');
                if (\Illuminate\Support\Facades\DB::selectOne('select to_regclass(?) as t', ['public.'.$tabla])?->t) {
                    $store = 'database';
                }
            } catch (\Throwable $e) {
                report($e);
            }

            return new \Illuminate\Cache\RateLimiter($app->make('cache')->driver($store));
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}

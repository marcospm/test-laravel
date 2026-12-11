<?php

use App\Support\ComoUsuario;
use App\Support\ErrorNegocio;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Session\TokenMismatchException;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->redirectGuestsTo('/login');
        $middleware->redirectUsersTo('/inicio');
        // Wasmer sirve la app detrás de un proxy HTTPS.
        $middleware->trustProxies(at: '*');
        $middleware->alias(['rol' => \App\Http\Middleware\Rol::class, 'pin.config' => \App\Http\Middleware\PinConfiguracion::class]);
        $middleware->appendToGroup('web', \App\Http\Middleware\AgenteActivo::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\Inactividad::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        // Contexto en todos los logs: quién, dónde y una referencia que también ve el usuario.
        $exceptions->context(fn () => [
            'ref' => \App\Support\RegistroErrores::ref(),
            'usuario' => rescue(fn () => auth()->id(), null, false),
            'url' => rescue(fn () => request()->method().' '.request()->fullUrl(), null, false),
        ]);
        // Además del log, los errores inesperados quedan en Auditoría (persistente y visible para el admin).
        $exceptions->reportable(function (Throwable $e) {
            \App\Support\RegistroErrores::guardar($e);
        });

        // Regla de negocio incumplida: se vuelve al formulario con el mensaje, sin perder lo escrito.
        $exceptions->dontReport(ErrorNegocio::class);
        $exceptions->render(function (ErrorNegocio $e, Request $request) {
            \Illuminate\Support\Facades\Log::info('Acción rechazada por una regla', ['motivo' => $e->getMessage(), 'usuario' => $request->user()?->id, 'url' => $request->path()]);
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 422);
            }

            return back()->withInput($request->except(['password', 'actual', 'nueva', 'nueva2']))
                ->withErrors(['error' => $e->getMessage()]);
        });

        // Formulario caducado (sesión expirada): volver a entrar sin una página 419 en blanco.
        $exceptions->render(function (TokenMismatchException $e, Request $request) {
            if ($request->expectsJson()) {
                return null;
            }

            return redirect()->route('login')->withErrors(['username' => 'La sesión ha caducado. Vuelve a iniciar sesión.']);
        });

        // Fallo de base de datos: mensaje comprensible y el detalle técnico solo en el log.
        $exceptions->render(function (QueryException $e, Request $request) {
            if (config('app.debug') || $request->expectsJson()) {
                return null;
            }
            $msg = ComoUsuario::mensaje($e);
            $tecnico = str_contains($msg, 'SQLSTATE') || str_contains($msg, 'connection') || str_contains($msg, 'could not');

            return back()->withInput()->withErrors(['error' => $tecnico
                ? 'No se ha podido completar la operación con la base de datos. Inténtalo de nuevo en unos segundos.'
                : $msg]);
        });

        $exceptions->render(function (HttpException $e, Request $request) {
            if ($e->getStatusCode() === 403 && ! $request->expectsJson() && $request->user()) {
                return redirect()->route('dashboard')->withErrors(['permiso' => $e->getMessage() ?: 'No tienes permiso para esta acción.']);
            }

            return null;
        });
    })->create();

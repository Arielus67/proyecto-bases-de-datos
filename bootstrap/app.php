<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'rol.sql' => \App\Http\Middleware\AplicarRolSql::class,
            'idempotente' => \App\Http\Middleware\Idempotente::class,
            'sin.conexion' => \App\Http\Middleware\PaginaSinConexion::class,
        ]);

        $middleware->append(\App\Http\Middleware\CabecerasSeguridad::class);

        $middleware->web(append: [
            \App\Http\Middleware\BloquearDuranteRestauracion::class,
            \App\Http\Middleware\IdentificarUsuarioSql::class,
            \App\Http\Middleware\VerificarSesionUnica::class,
            \App\Http\Middleware\ExigirDosPasos::class,
        ]);

        $middleware->encryptCookies(except: ['menu_contraido']);

        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('inicio'));

        // Detrás de un proxy inverso con HTTPS (Nginx, IIS, balanceador) se confía en X-Forwarded-*
        if (filled(env('TRUSTED_PROXIES'))) {
            $middleware->trustProxies(at: env('TRUSTED_PROXIES') === '*' ? '*' : explode(',', env('TRUSTED_PROXIES')));
        }
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Nunca se registran contraseñas en los informes de error
        $exceptions->dontFlash(['contrasena', 'contrasena_confirmation', 'password', 'password_confirmation']);
    })->create();

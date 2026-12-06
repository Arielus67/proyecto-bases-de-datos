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
            'publica' => \App\Http\Middleware\PaginaPublica::class,
            'preferencias' => \App\Http\Middleware\PreferenciasPublicas::class,
        ]);

        $middleware->append(\App\Http\Middleware\CabecerasSeguridad::class);

        $middleware->web(append: [
            \App\Http\Middleware\IdentificarEmpresa::class,
            \App\Http\Middleware\BloquearDuranteRestauracion::class,
            \App\Http\Middleware\IdentificarUsuarioSql::class,
            \App\Http\Middleware\VerificarSesionUnica::class,
            \App\Http\Middleware\ExigirDosPasos::class,
            \App\Http\Middleware\VerificarPlanEmpresa::class,
        ]);

        // La empresa se elige apenas hay sesión: antes de autenticar y de resolver los modelos de la ruta
        $middleware->appendToPriorityList(\Illuminate\Session\Middleware\StartSession::class, \App\Http\Middleware\IdentificarEmpresa::class);

        $middleware->encryptCookies(except: ['menu_contraido']);

        // La consola de la plataforma (/plataforma) tiene su propio inicio de sesión
        $middleware->redirectGuestsTo(fn ($request) => $request->is('plataforma', 'plataforma/*') ? route('plataforma.acceso') : route('login'));
        $middleware->redirectUsersTo(fn ($request) => $request->is('plataforma', 'plataforma/*') ? route('plataforma.inicio') : route('inicio'));

        // Proxies de confianza (Nginx, túnel de Cloudflare...): AppServiceProvider con
        // config('restaurante.proxies_confiables'); con env() aquí se perdían con config:cache.
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Nunca se registran contraseñas en los informes de error
        $exceptions->dontFlash(['contrasena', 'contrasena_confirmation', 'password', 'password_confirmation']);

        // Actividad sospechosa a storage/logs/seguridad-*.log (la respuesta no cambia)
        // (cuando llegan aquí ya se convirtieron en HttpException: 419 sin token CSRF, 403 sin permiso)
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpExceptionInterface $e) {
            $tipo = match (true) {
                $e instanceof \Illuminate\Routing\Exceptions\InvalidSignatureException => 'enlace_firmado_invalido',
                $e->getStatusCode() === 419 => 'csrf_invalido',
                $e->getStatusCode() === 403 => 'acceso_denegado',
                default => null,
            };

            if ($tipo) {
                \App\Support\RegistroSeguridad::evento($tipo);
            }
        });
    })->create();

<?php

namespace App\Providers;

use App\Models\Empleado;
use App\Support\Acceso;
use App\Support\Empresa;
use Illuminate\Validation\Rules\Password;
use Illuminate\Support\Facades\Blade;
use App\View\Composers\RecursosPlantilla;
use Illuminate\Support\Facades\Gate;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        // Traducciones al inglés de las páginas públicas: lang/en.json y las de la contratación aparte
        $this->app['translator']->addJsonPath(lang_path('contratar'));

        // Límites de la consola de la plataforma, cada uno con su propia clave (operador o IP + nombre
        // del límite), para que navegar no gaste el cupo de las acciones delicadas.
        $quien = fn (\Illuminate\Http\Request $r) => 'op:' . (\Illuminate\Support\Facades\Auth::guard('plataforma')->id() ?? $r->ip());
        foreach (['consola' => 240, 'consola-cambios' => 30, 'consola-exportar' => 10, 'consola-acceso' => 10, 'consola-critica' => 5] as $nombre => $porMinuto) {
            \Illuminate\Support\Facades\RateLimiter::for($nombre, fn (\Illuminate\Http\Request $r) => \Illuminate\Cache\RateLimiting\Limit::perMinute($porMinuto)->by($nombre . '|' . $quien($r)));
        }

        $proxies = trim((string) config('restaurante.proxies_confiables'));
        if ($proxies !== '') {
            \Illuminate\Http\Middleware\TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // En producción nunca se muestran trazas de error, aunque el .env diga APP_DEBUG=true
        if ($this->app->isProduction() && config('app.debug')) {
            config(['app.debug' => false]);
            \Illuminate\Support\Facades\Log::critical('APP_DEBUG=true en producción: se desactivó. Corrija el archivo .env.');
        }

        if (config('restaurante.forzar_https')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Precios de los planes cambiados desde la consola de la plataforma (base central)
        \App\Support\PreciosPlanes::aplicar();

        Paginator::defaultView('vendor.pagination.sistema');

        // @dinero($monto) → monto en la moneda del restaurante (₡4 200,00 · Q4,200.00) · @colones($monto) → ₡4 200,00 · @numero($cantidad) → 4 200,00
        Blade::directive('colones', fn ($expresion) => "<?php echo e(\App\Support\Formato::colones({$expresion})); ?>");
        Blade::directive('dinero', fn ($expresion) => "<?php echo e(\App\Support\Formato::dinero({$expresion})); ?>");
        Blade::directive('numero', fn ($expresion) => "<?php echo e(\App\Support\Formato::numero({$expresion})); ?>");

        View::composer(['layouts.app', 'layouts.operativo'], RecursosPlantilla::class);

        Blade::if('accesible', fn (?string $url, string $metodo = 'GET') => Acceso::permite($url, $metodo));

        Gate::before(fn ($usuario, string $permiso) => $usuario instanceof Empleado && $usuario->tienePermiso($permiso) ? true : null);

        // Contraseñas: una sola política para el formulario de empleados, el restablecimiento y la consola
        Password::defaults(fn () => Password::min(12)->letters()->mixedCase()->numbers()->max(100));

        // El nombre de la empresa (Administración → Empresa) reemplaza a APP_NAME en todo el sistema
        if (! $this->app->runningUnitTests()) {
            config(['app.name' => Empresa::nombre()]);
        }

        View::composer('*', fn ($vista) => $vista->with('empresa', Empresa::datos()));
    }
}

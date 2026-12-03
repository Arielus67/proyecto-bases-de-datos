<?php

namespace App\Http\Middleware;

use App\Models\EmpresaCliente;
use App\Support\Inquilino;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Elige la base de la empresa que atiende la petición (plataforma multiempresa).
 *
 *  - Con sesión: la empresa guardada al iniciar sesión.
 *  - Enlace para crear o restablecer la contraseña: la empresa va en el enlace firmado.
 *  - Visitante: ninguna; el sistema se presenta con la marca de la plataforma.
 *
 * Corre justo después de StartSession y antes de resolver el usuario o los parámetros de la
 * ruta, para que todo lo demás ya consulte la base correcta.
 */
class IdentificarEmpresa
{
    private const RUTAS_CON_EMPRESA_EN_ENLACE = ['contrasena.restablecer', 'contrasena.guardar'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! Inquilino::habilitado()) {
            return $next($request);
        }

        // La empresa del enlace solo cuenta si la firma es válida: este middleware corre antes que
        // «signed», y sin esta comprobación un enlace alterado elegiría la base por un instante
        $id = $request->routeIs(...self::RUTAS_CON_EMPRESA_EN_ENLACE) && $request->query('empresa') && $request->hasValidSignature()
            ? (int) $request->query('empresa')
            : (int) $request->session()->get(Inquilino::SESION, 0);

        if ($id === 0) {
            Inquilino::usarMarca();

            return $next($request);
        }

        $empresa = EmpresaCliente::find($id);

        // Suspendida, desactivada, eliminada o bloqueada desde la consola: la sesión se corta ya
        if (! $empresa || ($motivo = $empresa->motivoSinAcceso()) !== null) {
            \App\Support\CierreSesion::restaurante($request);

            return redirect()->route('login')->withErrors([
                'correo' => $motivo ?? 'La empresa de esta cuenta no está disponible.',
            ]);
        }

        Inquilino::activar($empresa);

        return $next($request);
    }
}

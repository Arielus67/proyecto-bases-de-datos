<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad en todas las respuestas:
 *  - CSP estricta: solo scripts y estilos en archivos del propio servidor (las bibliotecas se
 *    sirven desde public/vendor). Sin 'unsafe-inline': un script inyectado no se ejecuta.
 *    Las vistas pasan datos en <script type="application/json"> (no ejecutable) y los valores
 *    dinámicos de estilo en data-css-valor; una prueba impide volver a usar código en línea.
 *  - frame-ancestors / X-Frame-Options: nadie puede incrustar el sistema (clickjacking).
 *  - HSTS solo cuando la petición llega por HTTPS.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);

        $cabeceras = [
            'Content-Security-Policy' => self::politica(),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(self), serial=(self), bluetooth=(self)',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if ($request->isSecure()) {
            $cabeceras['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($cabeceras as $nombre => $valor) {
            if (! $respuesta->headers->has($nombre)) {
                $respuesta->headers->set($nombre, $valor);
            }
        }

        $respuesta->headers->remove('X-Powered-By');

        return $respuesta;
    }

    /**
     * Política de contenido. Con $pagoOnvo (solo la página de pago) se permite el formulario de
     * ONVO: su script y su iframe de sdk.onvopay.com, y los estilos en línea que ese script pone
     * en la página. Los scripts siguen limitados a este servidor y a ONVO.
     */
    public static function politica(bool $pagoOnvo = false): string
    {
        $onvo = $pagoOnvo ? ' https://sdk.onvopay.com' : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'" . $onvo,
            "style-src 'self'" . ($pagoOnvo ? " 'unsafe-inline'" : ''),
            "img-src 'self' data: blob:",
            "font-src 'self' data:",
            "connect-src 'self'",
            "form-action 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            'frame-src ' . ($pagoOnvo ? 'https://sdk.onvopay.com' : "'none'"),
            "worker-src 'self'",
            "manifest-src 'self'",
        ]);
    }
}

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
 *  - X-Robots-Tag: noindex en todo lo que no sea una página comercial pública (middleware
 *    «publica»): paneles, formularios, archivos JSON y la instalación de cada restaurante.
 *    En las páginas comerciales, si hay Google Analytics configurado, la CSP admite sus dominios.
 */
class CabecerasSeguridad
{
    public function handle(Request $request, Closure $next): Response
    {
        $respuesta = $next($request);
        $publica = (bool) $request->attributes->get('indexable');

        $cabeceras = [
            'Content-Security-Policy' => self::politica(analitica: $publica && \App\Support\Seo::ga4() !== null),
            'X-Frame-Options' => 'DENY',
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'same-origin',
            'Permissions-Policy' => 'camera=(), microphone=(), geolocation=(), payment=(), usb=(self), serial=(self), bluetooth=(self)',
            'Cross-Origin-Opener-Policy' => 'same-origin',
        ];

        if (! $publica) {
            $cabeceras['X-Robots-Tag'] = 'noindex, nofollow';
        }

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
    public static function politica(bool $pagoOnvo = false, bool $analitica = false): string
    {
        $onvo = $pagoOnvo ? ' https://sdk.onvopay.com' : '';
        // Google Analytics 4 (gtag.js): el script, las imágenes de seguimiento y el envío de eventos
        $gtag = $analitica ? ' https://www.googletagmanager.com' : '';
        $ga = $analitica ? ' https://*.google-analytics.com https://*.analytics.google.com https://*.googletagmanager.com' : '';
        // Pagar con PayPal: el formulario de contratar termina en una redirección a PayPal para
        // aprobar el pago, y form-action también se aplica a las redirecciones del envío
        $paypal = \App\Support\PayPal::configurado()
            ? (\App\Support\PayPal::enVivo() ? ' https://www.paypal.com' : ' https://www.sandbox.paypal.com')
            : '';

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'" . $onvo . $gtag,
            "style-src 'self'" . ($pagoOnvo ? " 'unsafe-inline'" : ''),
            "img-src 'self' data: blob:" . $ga,
            "font-src 'self' data:",
            "connect-src 'self'" . $ga,
            "form-action 'self'" . $paypal,
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "object-src 'none'",
            'frame-src ' . ($pagoOnvo ? 'https://sdk.onvopay.com' : "'none'"),
            "worker-src 'self'",
            "manifest-src 'self'",
        ]);
    }
}

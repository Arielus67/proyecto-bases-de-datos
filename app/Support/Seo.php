<?php

namespace App\Support;

/**
 * URL canónicas y datos de buscadores de la página comercial.
 *
 * Las URL canónicas se arman con config('seo.url') y no con la petición: la misma página
 * abierta por www, por IP o por un túnel siempre declara una sola dirección.
 */
final class Seo
{
    /** URL canónica de una ruta con nombre (sin parámetros de consulta ni barra final). */
    public static function ruta(string $nombre, array|string $parametros = []): string
    {
        return self::url((string) parse_url(route($nombre, $parametros), PHP_URL_PATH));
    }

    /** URL canónica de una ruta relativa («/blog/mi-articulo»). La raíz lleva barra: «https://dominio/». */
    public static function url(string $ruta = '/'): string
    {
        $ruta = trim($ruta, '/');

        return config('seo.url') . '/' . $ruta;
    }

    /** URL absoluta de un archivo de public/ con el dominio canónico. */
    public static function recurso(string $ruta): string
    {
        return config('seo.url') . '/' . ltrim($ruta, '/');
    }

    /**
     * Versión WebP de una imagen de public/ («img/sistema/caja.jpg» → «img/sistema/caja.webp»),
     * o null si no existe. Se usa en <picture> con el JPG de respaldo.
     */
    public static function webp(string $ruta): ?string
    {
        $webp = preg_replace('/\.(jpe?g|png)$/i', '.webp', ltrim($ruta, '/'));

        return $webp !== ltrim($ruta, '/') && is_file(public_path($webp)) ? $webp : null;
    }

    /** ID de Google Analytics 4 solo si tiene el formato correcto (G-XXXXXXXX). */
    public static function ga4(): ?string
    {
        $id = strtoupper(trim((string) config('seo.ga4')));

        // Google Analytics 4 (G-…) o un contenedor de Google Tag Manager (GTM-…)
        return preg_match('/^(G|GTM)-[A-Z0-9]{4,20}$/', $id) ? $id : null;
    }

    /** ¿Esta instalación muestra la página comercial (y se deja indexar)? */
    public static function comercial(): bool
    {
        return (bool) config('restaurante.pagina_comercial');
    }

    /** Organización y sitio web (schema.org), comunes a todas las páginas comerciales. */
    public static function organizacion(): array
    {
        $marca = Comercial::marca();

        return [
            array_filter([
                '@type' => 'Organization',
                '@id' => self::url() . '#organizacion',
                'name' => $marca,
                'url' => self::url(),
                'logo' => self::recurso('img/marca/arqenta-system-logo.svg'),
                'email' => Comercial::correo() ?: null,
                'telephone' => Comercial::whatsapp() ? '+' . Comercial::whatsapp() : null,
                'areaServed' => ['@type' => 'Country', 'name' => 'Costa Rica'],
            ]),
            [
                '@type' => 'WebSite',
                '@id' => self::url() . '#sitio',
                'name' => $marca,
                'url' => self::url(),
                'inLanguage' => 'es-CR',
                'publisher' => ['@id' => self::url() . '#organizacion'],
            ],
        ];
    }

    /** Ruta de migas (BreadcrumbList): [[nombre, url], ...] empezando después de «Inicio». */
    public static function migas(array $pasos): array
    {
        $lista = [['Inicio', self::url()], ...$pasos];

        return [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_map(fn ($paso, $i) => [
                '@type' => 'ListItem',
                'position' => $i + 1,
                'name' => $paso[0],
                'item' => $paso[1],
            ], $lista, array_keys($lista)),
        ];
    }
}

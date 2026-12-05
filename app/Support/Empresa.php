<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Datos de la empresa (tabla EMPRESA, una sola fila): nombre comercial, datos fiscales,
 * contacto, logo y tasas. Se guardan en caché y se olvidan al editarlos.
 *
 * Si la tabla todavía no existe (base sin la actualización 001 o pruebas en SQLite), devuelve
 * valores por defecto: el nombre de APP_NAME, IVA 13 % y servicio 10 %.
 */
final class Empresa
{
    private const CLAVE_CACHE = 'empresa.datos';

    private static ?object $memoria = null;

    public static function datos(): object
    {
        if (self::$memoria !== null) {
            return self::$memoria;
        }

        try {
            $datos = Cache::rememberForever(self::CLAVE_CACHE, fn () => self::leer());
        } catch (\Throwable) {
            // Sin base de datos todavía (instalación, composer install) o con la caché en la base
            // inaccesible: el sistema arranca con los valores por defecto en lugar de caerse
            $datos = null;
        }

        return self::$memoria = (object) ($datos ?? self::porDefecto());
    }

    public static function olvidar(): void
    {
        self::$memoria = null;

        try {
            Cache::forget(self::CLAVE_CACHE);
        } catch (\Throwable) {
            // Sin caché disponible no hay nada que olvidar
        }
    }

    /** Olvida solo la copia en memoria (al cambiar de empresa en la plataforma multiempresa). */
    public static function reiniciarMemoria(): void
    {
        self::$memoria = null;
    }

    /** Sin empresa (visitante de la plataforma): valores por defecto con el nombre indicado. */
    public static function usarNombre(string $nombre): void
    {
        self::$memoria = (object) (['nombre_comercial' => $nombre] + self::porDefecto());
    }

    public static function nombre(): string
    {
        return (string) self::datos()->nombre_comercial;
    }

    public static function tasaIva(): float
    {
        return (float) self::datos()->tasa_iva;
    }

    public static function tasaServicio(): float
    {
        return (float) self::datos()->tasa_servicio;
    }

    public static function logoUrl(): ?string
    {
        $logo = self::datos()->logo ?? null;

        return $logo ? asset($logo) : null;
    }

    /** Línea de identificación fiscal, p. ej. «Cédula jurídica 3-101-123456». */
    public static function identificacionTexto(): ?string
    {
        $datos = self::datos();

        if (blank($datos->identificacion ?? null)) {
            return null;
        }

        $tipos = [
            'FISICA' => 'Cédula física',
            'JURIDICA' => 'Cédula jurídica',
            'DIMEX' => 'DIMEX',
            'NITE' => 'NITE',
        ];

        return ($tipos[$datos->tipo_identificacion] ?? 'Identificación') . ' ' . $datos->identificacion;
    }

    /** Provincia, cantón, distrito y dirección en una línea. */
    public static function direccionTexto(): ?string
    {
        $datos = self::datos();
        $pais = ($datos->pais ?? 'CR') !== 'CR' ? Ubicaciones::nombrePais($datos->pais) : null;
        $partes = array_filter([$datos->direccion ?? null, $datos->distrito ?? null, $datos->canton ?? null, $datos->provincia ?? null, $pais], 'filled');

        return $partes ? implode(', ', $partes) : null;
    }

    private static function leer(): ?array
    {
        try {
            $fila = DB::connection()->table('EMPRESA')->where('id_empresa', 1)->first();
        } catch (\Throwable) {
            return null;
        }

        // Columnas agregadas por actualizaciones posteriores (p. ej. país) toman su valor por defecto
        return $fila ? array_merge(self::porDefecto(), (array) $fila) : null;
    }

    private static function porDefecto(): array
    {
        return [
            'nombre_comercial' => (string) config('app.name'),
            'razon_social' => null,
            'tipo_identificacion' => 'JURIDICA',
            'identificacion' => null,
            'actividad_economica' => null,
            'telefono' => null,
            'correo' => null,
            'sitio_web' => null,
            'pais' => 'CR',
            'provincia' => null,
            'canton' => null,
            'distrito' => null,
            'direccion' => null,
            'logo' => null,
            'moneda' => 'CRC',
            'tasa_iva' => 13.00,
            'tasa_servicio' => 10.00,
            'mensaje_ticket' => '¡Gracias por su visita!',
            'responsable_datos' => null,
            'correo_privacidad' => null,
            'dias_retencion_bitacora' => 365,
            'modo_operacion' => 'RESTAURANTE',
            'modo_cocina' => 'PANTALLA',
            'venta_rapida' => 0,
        ];
    }
}

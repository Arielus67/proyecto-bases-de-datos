<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Comprueba que un correo pueda recibir mensajes antes de usarlo.
 *
 * Se consulta el DNS del dominio: tiene que publicar servidores de correo (registros MX) o,
 * si no tiene MX, una dirección propia (A/AAAA), que según RFC 5321 también recibe correo.
 * Un «MX nulo» (RFC 7505) declara que el dominio no recibe correo y se rechaza.
 *
 * No se abre una conexión SMTP para preguntar por el buzón: los servidores grandes (Gmail,
 * Outlook) no lo revelan y esa sonda bloquea la IP del remitente. Que el buzón exista lo
 * confirma la entrega del propio correo.
 */
class VerificadorCorreo
{
    /** Dominios comunes, para sugerir la corrección de un error de tipeo («gmial.com»). */
    private const COMUNES = ['gmail.com', 'hotmail.com', 'outlook.com', 'yahoo.com', 'icloud.com', 'live.com', 'racsa.co.cr', 'ice.co.cr'];

    public function dominioRecibeCorreo(string $correo): bool
    {
        $dominio = $this->dominio($correo);
        if ($dominio === null) {
            return false;
        }

        $clave = 'correo.dominio.' . sha1($dominio);
        $guardado = Cache::get($clave);
        if ($guardado !== null) {
            return (bool) $guardado;
        }

        $recibe = $this->consultarDns($dominio);
        // Un dominio válido se recuerda un día; uno que falla, pocos minutos (puede ser un fallo pasajero del DNS)
        Cache::put($clave, $recibe, $recibe ? now()->addDay() : now()->addMinutes(10));

        return $recibe;
    }

    /** Sugiere el correo corregido si el dominio se parece mucho a uno común; null si no hay sugerencia. */
    public function sugerencia(string $correo): ?string
    {
        $dominio = $this->dominio($correo);
        if ($dominio === null || in_array($dominio, self::COMUNES, true)) {
            return null;
        }

        foreach (self::COMUNES as $comun) {
            if (levenshtein($dominio, $comun) <= 2) {
                return strstr($correo, '@', true) . '@' . $comun;
            }
        }

        return null;
    }

    protected function consultarDns(string $dominio): bool
    {
        $mx = @dns_get_record($dominio, DNS_MX);
        if (is_array($mx) && $mx !== []) {
            foreach ($mx as $registro) {
                $destino = rtrim((string) ($registro['target'] ?? ''), '.');
                if ($destino !== '') {
                    return true;
                }
            }

            return false; // Solo MX nulo: el dominio declara que no recibe correo
        }

        return @checkdnsrr($dominio, 'A') || @checkdnsrr($dominio, 'AAAA');
    }

    private function dominio(string $correo): ?string
    {
        $posicion = strrpos($correo, '@');
        if ($posicion === false) {
            return null;
        }

        $dominio = strtolower(rtrim(trim(substr($correo, $posicion + 1)), '.'));
        if ($dominio === '' || ! str_contains($dominio, '.')) {
            return null;
        }

        // Dominios con tildes o eñe (cañón.cr) se consultan en su forma ASCII
        if (function_exists('idn_to_ascii') && preg_match('/[^\x20-\x7e]/', $dominio)) {
            $ascii = idn_to_ascii($dominio, IDNA_DEFAULT, INTL_IDNA_VARIANT_UTS46);
            $dominio = $ascii ?: $dominio;
        }

        return $dominio;
    }
}

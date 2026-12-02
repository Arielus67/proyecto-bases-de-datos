<?php

namespace App\Support\Plataforma;

/** Describe un navegador a partir de su User-Agent («Chrome en Android»). Solo para mostrar. */
final class Dispositivo
{
    public static function describir(?string $agente): string
    {
        if (blank($agente)) {
            return 'Desconocido';
        }

        $sistema = match (true) {
            str_contains($agente, 'iPhone') => 'iPhone',
            str_contains($agente, 'iPad') => 'iPad',
            str_contains($agente, 'Android') => 'Android',
            str_contains($agente, 'Windows') => 'Windows',
            str_contains($agente, 'Mac OS X') || str_contains($agente, 'Macintosh') => 'Mac',
            str_contains($agente, 'CrOS') => 'Chromebook',
            str_contains($agente, 'Linux') => 'Linux',
            default => null,
        };

        $navegador = match (true) {
            str_contains($agente, 'Edg/') => 'Edge',
            str_contains($agente, 'OPR/') || str_contains($agente, 'Opera') => 'Opera',
            str_contains($agente, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($agente, 'Firefox/') => 'Firefox',
            str_contains($agente, 'Chrome/') || str_contains($agente, 'CriOS') => 'Chrome',
            str_contains($agente, 'Safari/') => 'Safari',
            str_contains($agente, 'curl/') => 'curl',
            default => null,
        };

        return match (true) {
            $navegador && $sistema => "{$navegador} en {$sistema}",
            (bool) $navegador => $navegador,
            (bool) $sistema => $sistema,
            default => 'Otro navegador',
        };
    }
}

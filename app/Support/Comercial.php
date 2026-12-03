<?php

namespace App\Support;

/** Datos de contacto de ventas que usan todas las páginas comerciales. */
final class Comercial
{
    public static function marca(): string
    {
        return config('restaurante.marca.nombre') ?: 'Arqenta System';
    }

    public static function correo(): ?string
    {
        return config('restaurante.marca.correo') ?: null;
    }

    /** Número de WhatsApp de ventas (solo dígitos, con código de país) o null. */
    public static function whatsapp(): ?string
    {
        return config('restaurante.marca.whatsapp') ?: null;
    }

    /** Enlace wa.me con el mensaje ya escrito, o null si no hay WhatsApp configurado. */
    public static function enlaceWhatsapp(string $texto): ?string
    {
        $numero = self::whatsapp();

        return $numero ? 'https://wa.me/' . $numero . '?text=' . rawurlencode($texto) : null;
    }

    /** Número para mostrar: +506 8691 3917. */
    public static function whatsappVisible(): ?string
    {
        $numero = self::whatsapp();

        return $numero ? '+' . substr($numero, 0, 3) . ' ' . substr($numero, 3, 4) . ' ' . substr($numero, 7) : null;
    }
}

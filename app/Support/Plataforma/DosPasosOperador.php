<?php

namespace App\Support\Plataforma;

use App\Models\OperadorPlataforma;
use App\Support\DosPasos;
use Illuminate\Support\Facades\Crypt;

/**
 * Segundo paso (TOTP) de los operadores de la consola. Usa el mismo motor que el del personal
 * (App\Support\DosPasos): secreto cifrado con APP_KEY y un código ya usado no vuelve a servir.
 * Si se pierde el teléfono: php artisan plataforma:operador correo --reiniciar-dos-pasos
 */
final class DosPasosOperador
{
    public static function urlConfiguracion(OperadorPlataforma $operador, string $secreto): string
    {
        return DosPasos::motor()->getQRCodeUrl(
            (string) (config('restaurante.marca.nombre') ?: 'Arqenta System') . ' · Consola',
            $operador->correo,
            $secreto
        );
    }

    public static function activar(OperadorPlataforma $operador, string $secreto): void
    {
        $operador->forceFill([
            'dos_pasos_secreto' => Crypt::encryptString($secreto),
            'dos_pasos_paso' => null,
            'dos_pasos_desde' => now(),
        ])->save();
    }

    public static function reiniciar(OperadorPlataforma $operador): void
    {
        $operador->forceFill(['dos_pasos_secreto' => null, 'dos_pasos_paso' => null, 'dos_pasos_desde' => null])->save();
    }

    /** Comprueba el código y, si sirve, lo marca como usado para que no se repita. */
    public static function verificar(OperadorPlataforma $operador, string $codigo): bool
    {
        $limpio = preg_replace('/\D/', '', $codigo);

        if (strlen((string) $limpio) !== 6 || ! $operador->tieneDosPasos()) {
            return false;
        }

        try {
            $secreto = Crypt::decryptString($operador->dos_pasos_secreto);
        } catch (\Throwable) {
            return false;
        }

        $paso = DosPasos::motor()->verifyKeyNewer($secreto, $limpio, (int) ($operador->dos_pasos_paso ?? 0), 1);

        if ($paso === false) {
            return false;
        }

        $operador->forceFill(['dos_pasos_paso' => $paso === true ? (int) floor(time() / 30) : (int) $paso])->save();

        return true;
    }
}

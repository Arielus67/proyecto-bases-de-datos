<?php

namespace App\Support;

use App\Models\Empleado;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use PragmaRX\Google2FA\Google2FA;

/**
 * Verificación en dos pasos con códigos de 6 dígitos que cambian cada 30 s (TOTP, RFC 6238),
 * compatible con Google Authenticator, Microsoft Authenticator, Authy, 1Password, etc.
 *
 *  - El secreto se guarda cifrado con APP_KEY (si cambia la clave, hay que restablecer la 2FA).
 *  - Los códigos de respaldo se guardan como huella HMAC y sirven una sola vez.
 *  - Un código ya aceptado no se puede volver a usar (se guarda el último paso de tiempo).
 */
class DosPasos
{
    public const TABLA = 'EMPLEADO_DOS_PASOS';

    private const VENTANA = 1;          // acepta el código anterior y el siguiente (±30 s de desfase)
    private const CODIGOS_RESPALDO = 8;

    public static function motor(): Google2FA
    {
        return new Google2FA();
    }

    public static function nuevoSecreto(): string
    {
        return self::motor()->generateSecretKey(32);
    }

    /** ¿El sistema usa la verificación en dos pasos? (restaurante.dos_pasos.activa) */
    public static function habilitada(): bool
    {
        return (bool) config('restaurante.dos_pasos.activa', false);
    }

    public static function disponible(): bool
    {
        if (! self::habilitada()) {
            return false;
        }

        try {
            DB::table(self::TABLA)->limit(1)->exists();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    public static function registro(Empleado|int $empleado): ?object
    {
        try {
            return DB::table(self::TABLA)->where('id_empleado', self::id($empleado))->first();
        } catch (\Throwable) {
            return null;
        }
    }

    public static function activa(Empleado|int $empleado): bool
    {
        return self::habilitada() && ! self::empresaExenta() && self::registro($empleado) !== null;
    }

    /** La empresa actual está en restaurante.dos_pasos.empresas_exentas (no pide la 2FA a nadie). */
    public static function empresaExenta(): bool
    {
        $id = Inquilino::id();

        return $id !== null && in_array($id, (array) config('restaurante.dos_pasos.empresas_exentas', []), true);
    }

    /**
     * ¿La política exige la 2FA a este empleado?
     * restaurante.dos_pasos.obligatoria: «administradores» (por defecto), «todos» o «nadie».
     */
    public static function obligatoria(Empleado $empleado): bool
    {
        if (! self::habilitada() || self::empresaExenta()) {
            return false;
        }

        return match (config('restaurante.dos_pasos.obligatoria')) {
            'todos' => true,
            'nadie', '', null => false,
            default => collect(config('restaurante.dos_pasos.permisos_administrativos'))->contains(fn ($p) => $empleado->tienePermiso($p)),
        };
    }

    /** Dirección otpauth:// para la app de autenticación. */
    public static function urlConfiguracion(Empleado $empleado, string $secreto): string
    {
        $emisor = trim(Empresa::nombre() . (config('restaurante.marca.nombre') ? ' · ' . config('restaurante.marca.nombre') : ''));

        return self::motor()->getQRCodeUrl($emisor, $empleado->correo, $secreto);
    }

    /** Código QR como data URI SVG (img-src permite data:, sin estilos en línea). */
    public static function qr(string $url): string
    {
        $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd())))->writeString($url);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /** Comprueba un código contra un secreto todavía no guardado (al activar). */
    public static function codigoValidoParaSecreto(string $secreto, string $codigo): bool
    {
        $codigo = self::limpiar($codigo);

        return strlen($codigo) === 6 && self::motor()->verifyKey($secreto, $codigo, self::VENTANA);
    }

    /** @return list<string> códigos de respaldo en claro (se muestran una sola vez) */
    public static function activar(Empleado $empleado, string $secreto): array
    {
        $codigos = self::generarCodigos();

        DB::table(self::TABLA)->updateOrInsert(
            ['id_empleado' => $empleado->id_empleado],
            [
                'secreto' => Crypt::encryptString($secreto),
                'codigos_respaldo' => json_encode(array_map([self::class, 'huella'], $codigos)),
                'ultimo_paso' => null,
                'activado_en' => now(),
                'ultimo_uso' => null,
            ],
        );

        self::bitacora('DOS_PASOS_ACTIVADA', 'Verificación en dos pasos activada.', $empleado->id_empleado);

        return $codigos;
    }

    public static function desactivar(Empleado|int $empleado, ?int $porEmpleado = null): void
    {
        $id = self::id($empleado);
        DB::table(self::TABLA)->where('id_empleado', $id)->delete();

        $porOtro = $porEmpleado && $porEmpleado !== $id;
        self::bitacora(
            $porOtro ? 'DOS_PASOS_RESTABLECIDA' : 'DOS_PASOS_DESACTIVADA',
            $porOtro ? "Verificación en dos pasos restablecida para el empleado #{$id}." : 'Verificación en dos pasos desactivada.',
            $porEmpleado ?? $id,
        );
    }

    /** @return list<string> */
    public static function regenerarCodigos(Empleado $empleado): array
    {
        $codigos = self::generarCodigos();
        DB::table(self::TABLA)->where('id_empleado', $empleado->id_empleado)
            ->update(['codigos_respaldo' => json_encode(array_map([self::class, 'huella'], $codigos))]);

        self::bitacora('DOS_PASOS_CODIGOS', 'Códigos de respaldo regenerados.', $empleado->id_empleado);

        return $codigos;
    }

    public static function codigosRestantes(Empleado|int $empleado): int
    {
        $registro = self::registro($empleado);

        return $registro ? count(json_decode($registro->codigos_respaldo, true) ?: []) : 0;
    }

    /**
     * Verifica un código de la app (6 dígitos) o un código de respaldo (XXXX-XXXX).
     * Devuelve 'app', 'respaldo' o null si no es válido.
     */
    public static function verificar(Empleado|int $empleado, string $codigo): ?string
    {
        $id = self::id($empleado);

        // Bloqueo de fila: dos envíos simultáneos del mismo código no pueden aceptarse ambos
        return DB::transaction(function () use ($id, $codigo) {
            $registro = DB::table(self::TABLA)->where('id_empleado', $id)->lockForUpdate()->first();
            if (! $registro) {
                return null;
            }

            $limpio = self::limpiar($codigo);

            if (strlen($limpio) === 6 && ctype_digit($limpio)) {
                try {
                    $secreto = Crypt::decryptString($registro->secreto);
                } catch (\Throwable $e) {
                    Log::error('No se pudo descifrar el secreto de la verificación en dos pasos (¿cambió APP_KEY?)', ['id_empleado' => $id]);

                    return null;
                }

                // Con un paso de referencia (0 si nunca se usó) la librería devuelve el paso aceptado,
                // y solo admite códigos de pasos posteriores: un código no sirve dos veces
                $paso = self::motor()->verifyKeyNewer($secreto, $limpio, (int) ($registro->ultimo_paso ?? 0), self::VENTANA);
                if (! is_int($paso)) {
                    return null;
                }

                DB::table(self::TABLA)->where('id_empleado', $id)->update(['ultimo_paso' => $paso, 'ultimo_uso' => now()]);

                return 'app';
            }

            $huellas = json_decode($registro->codigos_respaldo, true) ?: [];
            $huella = self::huella($limpio);
            foreach ($huellas as $i => $guardada) {
                if (hash_equals($guardada, $huella)) {
                    unset($huellas[$i]);
                    DB::table(self::TABLA)->where('id_empleado', $id)->update(['codigos_respaldo' => json_encode(array_values($huellas)), 'ultimo_uso' => now()]);
                    self::bitacora('DOS_PASOS_RESPALDO', 'Inicio de sesión con un código de respaldo (quedan ' . count($huellas) . ').', $id);

                    return 'respaldo';
                }
            }

            return null;
        });
    }

    /** @return list<string> */
    private static function generarCodigos(): array
    {
        $alfabeto = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789'; // sin 0/O ni 1/I para evitar confusiones
        $codigos = [];
        while (count($codigos) < self::CODIGOS_RESPALDO) {
            $codigo = '';
            for ($i = 0; $i < 8; $i++) {
                $codigo .= $alfabeto[random_int(0, strlen($alfabeto) - 1)];
            }
            $codigos[] = substr($codigo, 0, 4) . '-' . substr($codigo, 4);
        }

        return array_values(array_unique($codigos));
    }

    private static function huella(string $codigo): string
    {
        return hash_hmac('sha256', self::limpiar($codigo), (string) config('app.key'));
    }

    private static function limpiar(string $codigo): string
    {
        return strtoupper(preg_replace('/[^0-9A-Za-z]/', '', $codigo));
    }

    private static function id(Empleado|int $empleado): int
    {
        return $empleado instanceof Empleado ? (int) $empleado->id_empleado : $empleado;
    }

    private static function bitacora(string $evento, string $detalles, ?int $idEmpleado): void
    {
        try {
            DB::table('BITACORA_EVENTO')->insert(['evento' => $evento, 'detalles' => $detalles, 'id_empleado' => $idEmpleado]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar el evento de seguridad en la bitácora', ['evento' => $evento, 'error' => $e->getMessage()]);
        }
    }
}

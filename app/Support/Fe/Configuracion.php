<?php

namespace App\Support\Fe;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * Configuración de facturación electrónica del restaurante (tabla FE_CONFIGURACION, una fila).
 *
 * La clave del ATV, la llave .p12 y su PIN se guardan cifrados con la APP_KEY de Laravel: un
 * respaldo de la base no basta para firmar comprobantes a nombre del restaurante.
 */
final class Configuracion
{
    private function __construct(private readonly object $fila) {}

    /** Configuración actual, o null si la tabla no existe todavía (falta la actualización 006). */
    public static function actual(): ?self
    {
        try {
            $fila = DB::connection()->table('FE_CONFIGURACION')->where('id_configuracion', 1)->first();
        } catch (\Throwable) {
            return null;
        }

        return new self($fila ?? (object) [
            'activa' => 0, 'ambiente' => 'sandbox', 'usuario_atv' => null, 'clave_atv' => null,
            'llave_p12' => null, 'pin_p12' => null, 'certificado_titular' => null,
            'certificado_vence' => null, 'sucursal' => '001', 'terminal' => '00001',
        ]);
    }

    /** ¿Se emiten comprobantes al cobrar? */
    public static function emisionActiva(): bool
    {
        // Hacienda es de Costa Rica: en otro país nunca se emiten comprobantes
        return \App\Support\Pais::facturacionElectronica() && (bool) (self::actual()?->activa());
    }

    public function activa(): bool
    {
        return (bool) $this->fila->activa;
    }

    public function ambiente(): string
    {
        return $this->fila->ambiente === 'produccion' ? 'produccion' : 'sandbox';
    }

    public function usuarioAtv(): ?string
    {
        return $this->fila->usuario_atv ?: null;
    }

    public function claveAtv(): ?string
    {
        return self::descifrar($this->fila->clave_atv);
    }

    /** Contenido binario de la llave .p12. */
    public function llaveP12(): ?string
    {
        $base64 = self::descifrar($this->fila->llave_p12);

        return $base64 === null ? null : (base64_decode($base64, true) ?: null);
    }

    public function pinP12(): ?string
    {
        return self::descifrar($this->fila->pin_p12);
    }

    public function tieneLlave(): bool
    {
        return filled($this->fila->llave_p12) && filled($this->fila->pin_p12);
    }

    public function tieneCredenciales(): bool
    {
        return filled($this->fila->usuario_atv) && filled($this->fila->clave_atv);
    }

    public function titularCertificado(): ?string
    {
        return $this->fila->certificado_titular ?: null;
    }

    public function venceCertificado(): ?\Carbon\Carbon
    {
        return $this->fila->certificado_vence ? \Carbon\Carbon::parse($this->fila->certificado_vence) : null;
    }

    public function sucursal(): string
    {
        return (string) $this->fila->sucursal;
    }

    public function terminal(): string
    {
        return (string) $this->fila->terminal;
    }

    /**
     * Guarda los cambios. Los secretos solo se reemplazan si vienen (un campo vacío en el
     * formulario conserva el valor guardado).
     */
    public static function guardar(array $datos): void
    {
        $cambios = [
            'activa' => (int) ($datos['activa'] ?? 0),
            'ambiente' => $datos['ambiente'] ?? 'sandbox',
            'usuario_atv' => $datos['usuario_atv'] ?? null,
            'sucursal' => $datos['sucursal'] ?? '001',
            'terminal' => $datos['terminal'] ?? '00001',
        ];

        if (filled($datos['clave_atv'] ?? null)) {
            $cambios['clave_atv'] = Crypt::encryptString($datos['clave_atv']);
        }

        if (filled($datos['llave_p12'] ?? null)) {
            $cambios['llave_p12'] = Crypt::encryptString(base64_encode($datos['llave_p12']));
            $cambios['pin_p12'] = Crypt::encryptString((string) $datos['pin_p12']);
            $cambios['certificado_titular'] = $datos['certificado_titular'] ?? null;
            $cambios['certificado_vence'] = $datos['certificado_vence'] ?? null;
        }

        $tabla = DB::connection()->table('FE_CONFIGURACION');

        if ($tabla->where('id_configuracion', 1)->exists()) {
            DB::connection()->table('FE_CONFIGURACION')->where('id_configuracion', 1)->update($cambios);
        } else {
            DB::connection()->table('FE_CONFIGURACION')->insert(['id_configuracion' => 1] + $cambios);
        }
    }

    private static function descifrar(?string $valor): ?string
    {
        if (blank($valor)) {
            return null;
        }

        try {
            return Crypt::decryptString($valor);
        } catch (\Throwable) {
            // Cambió la APP_KEY: hay que volver a cargar las credenciales
            return null;
        }
    }
}

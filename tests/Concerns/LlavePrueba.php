<?php

namespace Tests\Concerns;

/**
 * Llave criptográfica (.p12) autofirmada para las pruebas de factura electrónica. Se genera
 * al vuelo (no hay llaves guardadas en el repositorio). En Windows PHP no trae openssl.cnf,
 * así que se usa uno mínimo temporal.
 */
trait LlavePrueba
{
    protected function crearLlaveP12(string $pin = '1234', int $dias = 365, string $titular = 'EMPRESA DE PRUEBA'): string
    {
        $cnf = tempnam(sys_get_temp_dir(), 'ossl');
        file_put_contents($cnf, "[req]\ndistinguished_name=dn\n[dn]\n");

        $opciones = [
            'config' => $cnf,
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
            'digest_alg' => 'sha256',
        ];

        try {
            $llave = openssl_pkey_new($opciones);
            $csr = openssl_csr_new(['CN' => $titular, 'O' => 'PERSONA JURIDICA', 'C' => 'CR'], $llave, $opciones);
            $certificado = openssl_csr_sign($csr, null, $llave, $dias, $opciones, random_int(1000, 999999));
            openssl_pkcs12_export($certificado, $p12, $llave, $pin);
        } finally {
            @unlink($cnf);
        }

        return $p12;
    }
}

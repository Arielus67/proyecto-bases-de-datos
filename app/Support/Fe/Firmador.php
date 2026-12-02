<?php

namespace App\Support\Fe;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Firma XAdES-EPES de los comprobantes con la llave criptográfica (.p12) que Hacienda
 * entrega a cada contribuyente. PHP puro (openssl + DOM): no requiere Java ni Node.
 *
 * Estructura (la que acepta Hacienda):
 *   ds:Signature
 *     ds:SignedInfo      C14N, RSA-SHA256 y tres referencias SHA-256:
 *                        el documento (URI="", enveloped-signature), KeyInfo y SignedProperties
 *     ds:SignatureValue
 *     ds:KeyInfo         certificado X.509 y llave pública RSA
 *     ds:Object          xades:QualifyingProperties → SignedProperties (hora de firma,
 *                        certificado firmante, política de Hacienda, rol «Emisor»)
 *
 * Los digest se calculan sobre el documento ya serializado y vuelto a leer: así el
 * contexto de espacios de nombres es exactamente el que verá Hacienda.
 */
final class Firmador
{
    private const DS = 'http://www.w3.org/2000/09/xmldsig#';
    private const XADES = 'http://uri.etsi.org/01903/v1.3.2#';
    private const C14N = 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315';
    private const RSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    private const SHA256 = 'http://www.w3.org/2001/04/xmlenc#sha256';
    private const ENVELOPED = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';
    private const TIPO_SIGNED_PROPERTIES = 'http://uri.etsi.org/01903#SignedProperties';

    /**
     * Lee la llave .p12. Devuelve la llave privada, el certificado y sus datos legibles.
     *
     * @return array{llave: string, certificado: string, titular: string, vence: \DateTimeImmutable, emisor: string}
     */
    public static function leerLlave(string $p12, string $pin): array
    {
        $partes = [];

        if (! openssl_pkcs12_read($p12, $partes, $pin)) {
            // Llaves de Hacienda antiguas usan algoritmos «legacy» que OpenSSL 3 no lee sin
            // el proveedor legacy: el mensaje es el mismo que un PIN incorrecto
            throw new RuntimeException('No se pudo abrir la llave criptográfica: el PIN no es correcto o el archivo no es una llave .p12 válida.');
        }

        $datos = openssl_x509_parse($partes['cert']);

        if ($datos === false) {
            throw new RuntimeException('La llave criptográfica no trae un certificado legible.');
        }

        return [
            'llave' => $partes['pkey'],
            'certificado' => $partes['cert'],
            'titular' => (string) ($datos['subject']['CN'] ?? $datos['name'] ?? ''),
            'vence' => (new \DateTimeImmutable('@' . $datos['validTo_time_t']))->setTimezone(new \DateTimeZone('America/Costa_Rica')),
            'emisor' => self::nombreEmisor($datos),
        ];
    }

    /** Firma el XML y devuelve el documento firmado (UTF-8, con declaración XML). */
    public static function firmar(string $xml, string $p12, string $pin): string
    {
        $llave = self::leerLlave($p12, $pin);

        if ($llave['vence'] < new \DateTimeImmutable()) {
            throw new RuntimeException('La llave criptográfica venció el ' . $llave['vence']->format('d/m/Y') . '. Descargue una nueva en el ATV de Hacienda.');
        }

        $id = 'Signature-' . bin2hex(random_bytes(8));
        $ids = [
            'firma' => $id,
            'ref_documento' => $id . '-ref0',
            'keyinfo' => $id . '-KeyInfo',
            'signed_properties' => $id . '-SignedProperties',
            'objeto' => $id . '-Object',
            'qualifying' => $id . '-QualifyingProperties',
        ];

        // 1. Documento sin firma: su forma canónica es lo que cubre la referencia URI=""
        $doc = self::cargar($xml);
        $digestDocumento = self::digest($doc->documentElement->C14N(false, false));

        // 2. Se agrega la firma con los digest vacíos y se relee el documento
        $doc->documentElement->appendChild(self::estructuraFirma($doc, $ids, $llave));
        $doc = self::cargar((string) $doc->saveXML());

        $xp = new DOMXPath($doc);
        $xp->registerNamespace('ds', self::DS);
        $xp->registerNamespace('xades', self::XADES);

        $firma = $xp->query('//ds:Signature[@Id="' . $id . '"]')->item(0);
        $keyInfo = $xp->query('.//ds:KeyInfo', $firma)->item(0);
        $signedProperties = $xp->query('.//xades:SignedProperties', $firma)->item(0);
        $signedInfo = $xp->query('./ds:SignedInfo', $firma)->item(0);
        $digests = $xp->query('./ds:Reference/ds:DigestValue', $signedInfo);

        // 3. Digest de cada referencia, en el orden de SignedInfo
        $digests->item(0)->nodeValue = $digestDocumento;
        $digests->item(1)->nodeValue = self::digest($keyInfo->C14N(false, false));
        $digests->item(2)->nodeValue = self::digest($signedProperties->C14N(false, false));

        // 4. Firma RSA-SHA256 de SignedInfo canónico
        if (! openssl_sign($signedInfo->C14N(false, false), $valor, $llave['llave'], OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('No se pudo firmar el comprobante: ' . openssl_error_string());
        }

        $xp->query('./ds:SignatureValue', $firma)->item(0)->nodeValue = base64_encode($valor);

        return (string) $doc->saveXML();
    }

    /**
     * Verifica una firma hecha por firmar(): los tres digest y el valor RSA con el
     * certificado incluido. Sirve de control antes de enviar y en las pruebas.
     */
    public static function verificar(string $xmlFirmado): bool
    {
        $doc = self::cargar($xmlFirmado);
        $xp = new DOMXPath($doc);
        $xp->registerNamespace('ds', self::DS);

        $firma = $xp->query('/*/ds:Signature')->item(0);

        if (! $firma instanceof DOMElement) {
            return false;
        }

        $signedInfo = $xp->query('./ds:SignedInfo', $firma)->item(0);

        foreach ($xp->query('./ds:Reference', $signedInfo) as $referencia) {
            $uri = $referencia->getAttribute('URI');

            if ($uri === '') {
                $copia = self::cargar($xmlFirmado);
                $xpc = new DOMXPath($copia);
                $xpc->registerNamespace('ds', self::DS);
                $f = $xpc->query('/*/ds:Signature')->item(0);
                $f->parentNode->removeChild($f);
                $canonico = $copia->documentElement->C14N(false, false);
            } else {
                $nodo = $xp->query('//*[@Id="' . substr($uri, 1) . '"]')->item(0);

                if (! $nodo) {
                    return false;
                }

                $canonico = $nodo->C14N(false, false);
            }

            $esperado = trim($xp->query('./ds:DigestValue', $referencia)->item(0)->nodeValue);

            if (! hash_equals($esperado, self::digest($canonico))) {
                return false;
            }
        }

        $certificado = "-----BEGIN CERTIFICATE-----\n"
            . chunk_split(trim($xp->query('.//ds:X509Certificate', $firma)->item(0)->nodeValue), 64, "\n")
            . "-----END CERTIFICATE-----\n";
        $valor = base64_decode(trim($xp->query('./ds:SignatureValue', $firma)->item(0)->nodeValue), true);

        return openssl_verify($signedInfo->C14N(false, false), (string) $valor, $certificado, OPENSSL_ALGO_SHA256) === 1;
    }

    private static function estructuraFirma(DOMDocument $doc, array $ids, array $llave): DOMElement
    {
        $ds = fn (string $nombre, ?string $valor = null) => $valor === null
            ? $doc->createElementNS(self::DS, 'ds:' . $nombre)
            : self::conTexto($doc->createElementNS(self::DS, 'ds:' . $nombre), $valor);
        $xades = fn (string $nombre, ?string $valor = null) => $valor === null
            ? $doc->createElementNS(self::XADES, 'xades:' . $nombre)
            : self::conTexto($doc->createElementNS(self::XADES, 'xades:' . $nombre), $valor);
        $metodo = function (string $nombre, string $algoritmo) use ($ds) {
            $n = $ds($nombre);
            $n->setAttribute('Algorithm', $algoritmo);

            return $n;
        };

        $firma = $ds('Signature');
        $firma->setAttribute('Id', $ids['firma']);

        // SignedInfo
        $signedInfo = $firma->appendChild($ds('SignedInfo'));
        $signedInfo->appendChild($metodo('CanonicalizationMethod', self::C14N));
        $signedInfo->appendChild($metodo('SignatureMethod', self::RSA_SHA256));

        $refDocumento = $signedInfo->appendChild($ds('Reference'));
        $refDocumento->setAttribute('Id', $ids['ref_documento']);
        $refDocumento->setAttribute('URI', '');
        $transforms = $refDocumento->appendChild($ds('Transforms'));
        $transforms->appendChild($metodo('Transform', self::ENVELOPED));
        $refDocumento->appendChild($metodo('DigestMethod', self::SHA256));
        $refDocumento->appendChild($ds('DigestValue', ''));

        $refKeyInfo = $signedInfo->appendChild($ds('Reference'));
        $refKeyInfo->setAttribute('URI', '#' . $ids['keyinfo']);
        $refKeyInfo->appendChild($metodo('DigestMethod', self::SHA256));
        $refKeyInfo->appendChild($ds('DigestValue', ''));

        $refPropiedades = $signedInfo->appendChild($ds('Reference'));
        $refPropiedades->setAttribute('Type', self::TIPO_SIGNED_PROPERTIES);
        $refPropiedades->setAttribute('URI', '#' . $ids['signed_properties']);
        $refPropiedades->appendChild($metodo('DigestMethod', self::SHA256));
        $refPropiedades->appendChild($ds('DigestValue', ''));

        $firma->appendChild($ds('SignatureValue', ''));

        // KeyInfo: certificado y llave pública
        $keyInfo = $firma->appendChild($ds('KeyInfo'));
        $keyInfo->setAttribute('Id', $ids['keyinfo']);
        $x509 = $keyInfo->appendChild($ds('X509Data'));
        $x509->appendChild($ds('X509Certificate', self::certificadoBase64($llave['certificado'])));

        $publica = openssl_pkey_get_details(openssl_pkey_get_public($llave['certificado']));

        if (! isset($publica['rsa'])) {
            throw new RuntimeException('La llave criptográfica no es RSA.');
        }

        $rsa = $keyInfo->appendChild($ds('KeyValue'))->appendChild($ds('RSAKeyValue'));
        $rsa->appendChild($ds('Modulus', base64_encode($publica['rsa']['n'])));
        $rsa->appendChild($ds('Exponent', base64_encode($publica['rsa']['e'])));

        // Object → QualifyingProperties → SignedProperties
        $objeto = $firma->appendChild($ds('Object'));
        $objeto->setAttribute('Id', $ids['objeto']);
        $qualifying = $objeto->appendChild($xades('QualifyingProperties'));
        $qualifying->setAttribute('Id', $ids['qualifying']);
        $qualifying->setAttribute('Target', '#' . $ids['firma']);

        $signedProperties = $qualifying->appendChild($xades('SignedProperties'));
        $signedProperties->setAttribute('Id', $ids['signed_properties']);
        $ssp = $signedProperties->appendChild($xades('SignedSignatureProperties'));

        $ssp->appendChild($xades('SigningTime', (new \DateTimeImmutable('now', new \DateTimeZone('America/Costa_Rica')))->format('Y-m-d\TH:i:sP')));

        $cert = $ssp->appendChild($xades('SigningCertificate'))->appendChild($xades('Cert'));
        $certDigest = $cert->appendChild($xades('CertDigest'));
        $certDigest->appendChild($metodo('DigestMethod', self::SHA256));
        $certDigest->appendChild($ds('DigestValue', base64_encode(openssl_x509_fingerprint($llave['certificado'], 'sha256', true))));
        $serie = $cert->appendChild($xades('IssuerSerial'));
        $serie->appendChild($ds('X509IssuerName', $llave['emisor']));
        $serie->appendChild($ds('X509SerialNumber', self::numeroSerie($llave['certificado'])));

        $politica = $ssp->appendChild($xades('SignaturePolicyIdentifier'))->appendChild($xades('SignaturePolicyId'));
        $sigPolicyId = $politica->appendChild($xades('SigPolicyId'));
        $sigPolicyId->appendChild($xades('Identifier', (string) config('factura_electronica.politica_firma.url')));
        $sigPolicyId->appendChild($xades('Description'));
        $hash = $politica->appendChild($xades('SigPolicyHash'));
        $hash->appendChild($metodo('DigestMethod', self::SHA256));
        $hash->appendChild($ds('DigestValue', (string) config('factura_electronica.politica_firma.digest_sha256')));

        $ssp->appendChild($xades('SignerRole'))->appendChild($xades('ClaimedRoles'))->appendChild($xades('ClaimedRole', 'Emisor'));

        $formato = $signedProperties->appendChild($xades('SignedDataObjectProperties'))->appendChild($xades('DataObjectFormat'));
        $formato->setAttribute('ObjectReference', '#' . $ids['ref_documento']);
        $formato->appendChild($xades('MimeType', 'text/xml'));
        $formato->appendChild($xades('Encoding', 'UTF-8'));

        return $firma;
    }

    private static function cargar(string $xml): DOMDocument
    {
        $doc = new DOMDocument();
        $doc->preserveWhiteSpace = true;

        // LIBXML_NONET: nunca se resuelven entidades ni recursos externos
        if (! $doc->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException('El XML del comprobante no es válido.');
        }

        return $doc;
    }

    private static function conTexto(DOMElement $nodo, string $valor): DOMElement
    {
        $nodo->appendChild($nodo->ownerDocument->createTextNode($valor));

        return $nodo;
    }

    private static function digest(string $canonico): string
    {
        return base64_encode(hash('sha256', $canonico, true));
    }

    private static function certificadoBase64(string $pem): string
    {
        return preg_replace('/-----(BEGIN|END) CERTIFICATE-----|\s+/', '', $pem);
    }

    /** Nombre del emisor del certificado en orden RFC 2253 (del atributo más específico al país). */
    private static function nombreEmisor(array $datos): string
    {
        $partes = [];

        foreach ($datos['issuer'] ?? [] as $clave => $valor) {
            foreach ((array) $valor as $v) {
                $partes[] = $clave . '=' . $v;
            }
        }

        return implode(', ', array_reverse($partes));
    }

    private static function numeroSerie(string $pem): string
    {
        $datos = openssl_x509_parse($pem);
        $hex = ltrim((string) ($datos['serialNumberHex'] ?? ''), '0');

        if ($hex === '') {
            return (string) ($datos['serialNumber'] ?? '0');
        }

        $decimal = '0';
        foreach (str_split($hex) as $c) {
            $decimal = bcadd(bcmul($decimal, '16'), (string) hexdec($c));
        }

        return $decimal;
    }
}

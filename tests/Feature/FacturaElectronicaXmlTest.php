<?php

namespace Tests\Feature;

use App\Support\Fe\Clave;
use App\Support\Fe\Documento;
use App\Support\Fe\Firmador;
use App\Support\Fe\XmlComprobante;
use DOMDocument;
use Tests\Concerns\LlavePrueba;
use Tests\TestCase;

/** Factura electrónica: clave, XML v4.4 contra el XSD oficial y firma XAdES-EPES. */
class FacturaElectronicaXmlTest extends TestCase
{
    use LlavePrueba;

    private function fecha(): \DateTimeImmutable
    {
        return new \DateTimeImmutable('2026-12-01 13:45:10', new \DateTimeZone('America/Costa_Rica'));
    }

    private function datos(string $tipo = Documento::TIQUETE, array $cambios = []): array
    {
        $consecutivo = Clave::consecutivo('001', '00001', $tipo, 7);

        return array_replace([
            'tipo' => $tipo,
            'clave' => Clave::generar($this->fecha(), '3101123456', $consecutivo, Clave::SITUACION_NORMAL, '12345678'),
            'consecutivo' => $consecutivo,
            'fecha' => $this->fecha(),
            'proveedor_sistemas' => '3101999999',
            'actividad' => '561001',
            'emisor' => [
                'nombre' => 'La Cuchara de Luisón S.A.',
                'tipo_identificacion' => '02',
                'identificacion' => '3-101-123456',
                'nombre_comercial' => 'La Cuchara de Luisón',
                'provincia' => '7',
                'canton' => '01',
                'distrito' => '01',
                'otras_senas' => '200 m norte del parque',
                'telefono' => '2758-1234',
                'correo' => 'facturas@cuchara.cr',
            ],
            'receptor' => null,
            'lineas' => [
                ['cabys' => '6331000000000', 'detalle' => 'Casado con pollo', 'cantidad' => 2, 'precio_unitario' => '3500.00', 'descuento' => '0', 'tarifa_iva' => 13],
                ['cabys' => '2399300000000', 'detalle' => 'Refresco natural', 'cantidad' => 1, 'precio_unitario' => '1250.00', 'descuento' => '0', 'tarifa_iva' => 13],
            ],
            'servicio' => ['porcentaje' => '10', 'monto' => '825.00'],
            'medios_pago' => [['codigo' => '01', 'monto' => '10000.00']],
            'referencia' => null,
        ], $cambios);
    }

    private static ?string $p12 = null;

    /** El XSD exige la firma: se firma con una llave de prueba antes de validar. */
    private function validarXsd(string $xml, string $tipo): void
    {
        if (! str_contains($xml, '<ds:Signature')) {
            self::$p12 ??= $this->crearLlaveP12('4321');
            $xml = Firmador::firmar($xml, self::$p12, '4321');
        }

        $archivo = ['01' => 'facturaElectronica', '03' => 'notaCreditoElectronica', '04' => 'tiqueteElectronico'][$tipo];
        $doc = new DOMDocument();
        $doc->loadXML($xml);

        // v4.4: revisión con los códigos agregados después; v4.4-atv: la publicada en el ATV
        // (docs/esquemas/2024/v4.4), más estricta en algunos campos. Tiene que cumplir ambas.
        foreach (['v4.4', 'v4.4-atv'] as $carpeta) {
            libxml_use_internal_errors(true);
            libxml_clear_errors();
            $valido = $doc->schemaValidate(resource_path("xsd/{$carpeta}/{$archivo}.xsd"));
            $errores = array_map(fn ($e) => trim($e->message) . ' (línea ' . $e->line . ')', libxml_get_errors());
            libxml_clear_errors();

            $this->assertTrue($valido, "El XML no cumple el XSD {$carpeta}:\n" . implode("\n", $errores));
        }
    }

    public function test_la_clave_tiene_50_digitos_en_el_orden_de_hacienda(): void
    {
        $consecutivo = Clave::consecutivo('001', '00001', Documento::TIQUETE, 42);
        $clave = Clave::generar($this->fecha(), '3-101-123456', $consecutivo, '1', '87654321');

        $this->assertSame('00100001040000000042', $consecutivo);
        $this->assertSame(50, strlen($clave));
        $this->assertSame('506' . '011226' . '003101123456' . $consecutivo . '1' . '87654321', $clave);
    }

    public function test_tipo_de_identificacion_y_medio_de_pago(): void
    {
        $this->assertSame('01', Documento::tipoIdentificacionPorNumero('1-1234-0567'));
        $this->assertSame('02', Documento::tipoIdentificacionPorNumero('3101123456'));
        $this->assertSame('02', Documento::tipoIdentificacionPorNumero('4-000-042139'), 'Institución autónoma (ICE)');
        $this->assertSame('02', Documento::tipoIdentificacionPorNumero('2100042005'), 'Gobierno Central');
        $this->assertSame('03', Documento::tipoIdentificacionPorNumero('155812345678'));
        $this->assertNull(Documento::tipoIdentificacionPorNumero('123'));

        $this->assertSame('01', Documento::medioPago('Efectivo'));
        $this->assertSame('06', Documento::medioPago('SINPE Móvil'));
        $this->assertSame('02', Documento::medioPago('Tarjeta'));
        $this->assertSame('99', Documento::medioPago('Vale de regalo'));
    }

    public function test_el_tiquete_cumple_el_xsd_y_cuadra_los_totales(): void
    {
        $xml = XmlComprobante::construir($this->datos());

        $this->validarXsd($xml->xml(), Documento::TIQUETE);

        // 2 × 3500 + 1250 = 8250; IVA 13 % = 1072.5; servicio 825 → 10147.5
        $this->assertSame([
            'total_venta' => '8250.00000',
            'total_descuentos' => '0.00000',
            'total_impuesto' => '1072.50000',
            'total_otros_cargos' => '825.00000',
            'total_comprobante' => '10147.50000',
        ], $xml->resumen());

        // El vuelto sale del efectivo: el medio de pago suma exactamente el total
        $this->assertStringContainsString('<TotalMedioPago>10147.50000</TotalMedioPago>', $xml->xml());
        // Comida (CABYS sección 6) es servicio y el refresco (sección 2) mercancía
        $this->assertStringContainsString('<TotalServGravados>7000.00000</TotalServGravados>', $xml->xml());
        $this->assertStringContainsString('<TotalMercanciasGravadas>1250.00000</TotalMercanciasGravadas>', $xml->xml());
    }

    public function test_factura_con_receptor_descuento_y_pago_mixto_cumple_el_xsd(): void
    {
        $datos = $this->datos(Documento::FACTURA, [
            'receptor' => ['nombre' => 'Ana Mora Solís', 'tipo_identificacion' => '01', 'identificacion' => '112340567', 'correo' => 'ana@example.com'],
            'medios_pago' => [['codigo' => '02', 'monto' => '5000'], ['codigo' => '06', 'monto' => '4000'], ['codigo' => '01', 'monto' => '1000']],
        ]);
        $datos['lineas'][0]['descuento'] = '700.00';

        $xml = XmlComprobante::construir($datos);
        $this->validarXsd($xml->xml(), Documento::FACTURA);

        // (7000 − 700) + 1250 = 7550; IVA 981.5; servicio 825 → 9356.5
        $this->assertSame('9356.50000', $xml->resumen()['total_comprobante']);
        $this->assertStringContainsString('<CodigoDescuento>07</CodigoDescuento>', $xml->xml());
        $this->assertSame(3, substr_count($xml->xml(), '<MedioPago>'));
    }

    public function test_nota_de_credito_referencia_el_comprobante_anulado(): void
    {
        $datos = $this->datos(Documento::NOTA_CREDITO, [
            'referencia' => [
                'tipo' => Documento::TIQUETE,
                'numero' => str_repeat('5', 50),
                'fecha' => $this->fecha(),
                'codigo' => Documento::REFERENCIA_ANULA,
                'razon' => 'Cobro duplicado',
            ],
        ]);

        $xml = XmlComprobante::construir($datos)->xml();

        $this->validarXsd($xml, Documento::NOTA_CREDITO);
        $this->assertStringContainsString('<TipoDocIR>04</TipoDocIR>', $xml);
    }

    public function test_una_linea_sin_cabys_no_genera_comprobante(): void
    {
        $datos = $this->datos();
        $datos['lineas'][1]['cabys'] = null;

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('Refresco natural');

        XmlComprobante::construir($datos);
    }

    public function test_la_firma_xades_es_verificable_y_el_xml_firmado_cumple_el_xsd(): void
    {
        $p12 = $this->crearLlaveP12('4321');
        $xml = XmlComprobante::construir($this->datos())->xml();

        $firmado = Firmador::firmar($xml, $p12, '4321');

        $this->assertTrue(Firmador::verificar($firmado));
        $this->validarXsd($firmado, Documento::TIQUETE);
        $this->assertStringContainsString('<xades:SigPolicyHash>', $firmado);
        $this->assertStringContainsString('Type="http://uri.etsi.org/01903#SignedProperties"', $firmado);

        // Cualquier cambio en el contenido invalida la firma
        $alterado = str_replace('<TotalComprobante>10147.50000</TotalComprobante>', '<TotalComprobante>1.00000</TotalComprobante>', $firmado);
        $this->assertFalse(Firmador::verificar($alterado));
    }

    public function test_un_pin_incorrecto_da_un_mensaje_claro(): void
    {
        $p12 = $this->crearLlaveP12('4321');

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('el PIN no es correcto');

        Firmador::firmar(XmlComprobante::construir($this->datos())->xml(), $p12, '0000');
    }
}

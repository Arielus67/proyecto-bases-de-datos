<?php

namespace App\Support\Fe;

use DOMDocument;
use DOMElement;
use InvalidArgumentException;

/**
 * Arma el XML v4.4 (sin firmar) de un tiquete, factura o nota de crédito electrónica.
 *
 * Recibe los datos ya resueltos (ver Emisor::datosVenta) y calcula aquí todos los montos de
 * línea y del resumen con 5 decimales, de modo que cada total sea la suma exacta de lo que
 * aparece en el documento: es lo primero que valida Hacienda.
 *
 * $datos = [
 *   'tipo' => '04', 'clave' => '506…', 'consecutivo' => '001…', 'fecha' => DateTimeInterface,
 *   'proveedor_sistemas' => '3101…', 'actividad' => '561001',
 *   'emisor' => ['nombre', 'tipo_identificacion' (01–04), 'identificacion', 'nombre_comercial'?,
 *                'provincia' (1 díg), 'canton' (2), 'distrito' (2), 'otras_senas', 'telefono'?, 'correo'],
 *   'receptor' => null | ['nombre', 'tipo_identificacion', 'identificacion', 'correo'?],
 *   'lineas' => [['cabys', 'detalle', 'cantidad', 'precio_unitario', 'descuento', 'tarifa_iva'], …],
 *   'servicio' => ['porcentaje' => '10', 'monto' => '…'] | null,
 *   'medios_pago' => [['codigo' => '01', 'monto' => '…'], …],
 *   'referencia' => null | ['tipo', 'numero', 'fecha' => DateTimeInterface, 'codigo', 'razon'],
 * ]
 */
final class XmlComprobante
{
    private DOMDocument $doc;

    private string $ns;

    /** Totales calculados del último documento armado. */
    private array $resumen = [];

    public static function construir(array $datos): self
    {
        $xml = new self();
        $xml->armar($datos);

        return $xml;
    }

    public function documento(): DOMDocument
    {
        return $this->doc;
    }

    public function xml(): string
    {
        return (string) $this->doc->saveXML();
    }

    /** @return array{total_venta: string, total_descuentos: string, total_impuesto: string, total_otros_cargos: string, total_comprobante: string} */
    public function resumen(): array
    {
        return $this->resumen;
    }

    private function armar(array $d): void
    {
        $tipo = $d['tipo'] ?? null;

        if (! in_array($tipo, Documento::TIPOS, true)) {
            throw new InvalidArgumentException('Tipo de comprobante no válido.');
        }
        if ($tipo === Documento::FACTURA && empty($d['receptor'])) {
            throw new InvalidArgumentException('La factura electrónica requiere los datos del receptor.');
        }
        if ($tipo === Documento::NOTA_CREDITO && empty($d['referencia'])) {
            throw new InvalidArgumentException('La nota de crédito requiere el documento de referencia.');
        }
        if (empty($d['lineas'])) {
            throw new InvalidArgumentException('El comprobante no tiene líneas.');
        }

        $this->ns = Documento::espacioNombres($tipo);
        $this->doc = new DOMDocument('1.0', 'UTF-8');
        $this->doc->formatOutput = false;

        $raiz = $this->doc->createElementNS($this->ns, Documento::raiz($tipo));
        $raiz->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:ds', 'http://www.w3.org/2000/09/xmldsig#');
        $raiz->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $this->doc->appendChild($raiz);

        $this->hijo($raiz, 'Clave', $d['clave']);
        $this->hijo($raiz, 'ProveedorSistemas', $this->recortar(preg_replace('/\D/', '', (string) $d['proveedor_sistemas']), 20));
        $this->hijo($raiz, 'CodigoActividadEmisor', $d['actividad']);
        $this->hijo($raiz, 'NumeroConsecutivo', $d['consecutivo']);
        $this->hijo($raiz, 'FechaEmision', $d['fecha']->format('Y-m-d\TH:i:sP'));

        $this->emisor($raiz, $d['emisor']);

        if (! empty($d['receptor'])) {
            $this->receptor($raiz, $d['receptor']);
        }

        $this->hijo($raiz, 'CondicionVenta', '01'); // contado

        $lineas = $this->detalle($raiz, $d['lineas']);
        $otrosCargos = $this->otrosCargos($raiz, $d['servicio'] ?? null);
        $this->resumenFactura($raiz, $lineas, $otrosCargos, $d['medios_pago'] ?? []);

        if (! empty($d['referencia'])) {
            $this->referencia($raiz, $d['referencia']);
        }
    }

    private function emisor(DOMElement $raiz, array $e): void
    {
        $nodo = $this->hijo($raiz, 'Emisor');
        $this->hijo($nodo, 'Nombre', $this->recortar($e['nombre'], 100));
        $this->identificacion($nodo, $e['tipo_identificacion'], $e['identificacion']);

        if (filled($e['nombre_comercial'] ?? null) && mb_strlen($e['nombre_comercial']) >= 3) {
            $this->hijo($nodo, 'NombreComercial', $this->recortar($e['nombre_comercial'], 80));
        }

        $ubicacion = $this->hijo($nodo, 'Ubicacion');
        $this->hijo($ubicacion, 'Provincia', $e['provincia']);
        $this->hijo($ubicacion, 'Canton', $e['canton']);
        $this->hijo($ubicacion, 'Distrito', $e['distrito']);
        $this->hijo($ubicacion, 'OtrasSenas', $this->recortar($e['otras_senas'], 250));

        $this->telefono($nodo, $e['telefono'] ?? null);
        $this->hijo($nodo, 'CorreoElectronico', $this->recortar($e['correo'], 160));
    }

    private function receptor(DOMElement $raiz, array $r): void
    {
        $nodo = $this->hijo($raiz, 'Receptor');
        $this->hijo($nodo, 'Nombre', $this->recortar($r['nombre'], 100));
        $this->identificacion($nodo, $r['tipo_identificacion'], $r['identificacion']);

        if (filled($r['correo'] ?? null)) {
            $this->hijo($nodo, 'CorreoElectronico', $this->recortar($r['correo'], 160));
        }
    }

    private function identificacion(DOMElement $padre, string $tipo, string $numero): void
    {
        $nodo = $this->hijo($padre, 'Identificacion');
        $this->hijo($nodo, 'Tipo', $tipo);
        $this->hijo($nodo, 'Numero', preg_replace('/\D/', '', $numero));
    }

    private function telefono(DOMElement $padre, ?string $telefono): void
    {
        // Sin ceros a la izquierda: Hacienda exige NumTelefono ≥ 10000000
        $digitos = ltrim((string) preg_replace('/\D/', '', (string) $telefono), '0');

        // Se quita el 506 inicial si viene con código de país
        if (strlen($digitos) === 11 && str_starts_with($digitos, '506')) {
            $digitos = substr($digitos, 3);
        }

        if (strlen($digitos) < 8 || strlen($digitos) > 20) {
            return;
        }

        $nodo = $this->hijo($padre, 'Telefono');
        $this->hijo($nodo, 'CodigoPais', '506');
        $this->hijo($nodo, 'NumTelefono', $digitos);
    }

    /** @return list<array{servicio: bool, monto_total: string, descuento: string, codigo_tarifa: string, impuesto: string}> */
    private function detalle(DOMElement $raiz, array $lineas): array
    {
        $detalle = $this->hijo($raiz, 'DetalleServicio');
        $calculadas = [];
        $numero = 0;

        foreach ($lineas as $l) {
            $numero++;

            if (! preg_match('/^\d{13}$/', (string) ($l['cabys'] ?? ''))) {
                throw new InvalidArgumentException("La línea {$numero} ({$l['detalle']}) no tiene un código CABYS válido.");
            }

            $tarifa = Decimal::de($l['tarifa_iva']);
            $codigoTarifa = Documento::codigoTarifaIva((float) $tarifa);

            if ($codigoTarifa === null) {
                throw new InvalidArgumentException("La tarifa de IVA {$tarifa} % de la línea {$numero} no está en el catálogo de Hacienda.");
            }

            $cantidad = Decimal::de($l['cantidad']);
            $precio = Decimal::redondear(Decimal::de($l['precio_unitario']));
            $montoTotal = Decimal::redondear(Decimal::multiplicar($cantidad, $precio));
            $descuento = Decimal::redondear(Decimal::de($l['descuento'] ?? 0));
            $subTotal = Decimal::restar($montoTotal, $descuento);
            $impuesto = Decimal::redondear(Decimal::porcentaje($subTotal, $tarifa));
            $totalLinea = Decimal::sumar($subTotal, $impuesto);

            $nodo = $this->hijo($detalle, 'LineaDetalle');
            $this->hijo($nodo, 'NumeroLinea', (string) $numero);
            $this->hijo($nodo, 'CodigoCABYS', $l['cabys']);
            $this->hijo($nodo, 'Cantidad', Decimal::xml($cantidad, 3));
            $this->hijo($nodo, 'UnidadMedida', (string) config('factura_electronica.unidad_medida', 'Unid'));
            $this->hijo($nodo, 'Detalle', $this->recortar($this->detalleMinimo($l['detalle']), 200));
            $this->hijo($nodo, 'PrecioUnitario', Decimal::xml($precio));
            $this->hijo($nodo, 'MontoTotal', Decimal::xml($montoTotal));

            if (! Decimal::esCero($descuento)) {
                $desc = $this->hijo($nodo, 'Descuento');
                $this->hijo($desc, 'MontoDescuento', Decimal::xml($descuento));
                $this->hijo($desc, 'CodigoDescuento', Documento::DESCUENTO_COMERCIAL);
            }

            $this->hijo($nodo, 'SubTotal', Decimal::xml($subTotal));
            $this->hijo($nodo, 'BaseImponible', Decimal::xml($subTotal));

            $imp = $this->hijo($nodo, 'Impuesto');
            $this->hijo($imp, 'Codigo', Documento::IMPUESTO_IVA);
            $this->hijo($imp, 'CodigoTarifaIVA', $codigoTarifa);
            $this->hijo($imp, 'Tarifa', Decimal::xml($tarifa, 2));
            $this->hijo($imp, 'Monto', Decimal::xml($impuesto));

            $this->hijo($nodo, 'ImpuestoAsumidoEmisorFabrica', Decimal::xml('0'));
            $this->hijo($nodo, 'ImpuestoNeto', Decimal::xml($impuesto));
            $this->hijo($nodo, 'MontoTotalLinea', Decimal::xml($totalLinea));

            $calculadas[] = [
                'servicio' => Documento::esServicio($l['cabys']),
                'monto_total' => $montoTotal,
                'descuento' => $descuento,
                'codigo_tarifa' => $codigoTarifa,
                'impuesto' => $impuesto,
            ];
        }

        return $calculadas;
    }

    private function otrosCargos(DOMElement $raiz, ?array $servicio): string
    {
        if (! $servicio || Decimal::esCero(Decimal::de($servicio['monto']))) {
            return '0';
        }

        $monto = Decimal::redondear(Decimal::de($servicio['monto']));

        $nodo = $this->hijo($raiz, 'OtrosCargos');
        $this->hijo($nodo, 'TipoDocumentoOC', Documento::CARGO_SERVICIO);
        $this->hijo($nodo, 'Detalle', 'Impuesto de servicio');
        $this->hijo($nodo, 'PorcentajeOC', Decimal::xml(Decimal::de($servicio['porcentaje'])));
        $this->hijo($nodo, 'MontoCargo', Decimal::xml($monto));

        return $monto;
    }

    private function resumenFactura(DOMElement $raiz, array $lineas, string $otrosCargos, array $mediosPago): void
    {
        $servGravados = $mercGravadas = $descuentos = $impuesto = '0';
        $desglose = [];

        foreach ($lineas as $l) {
            if ($l['servicio']) {
                $servGravados = Decimal::sumar($servGravados, $l['monto_total']);
            } else {
                $mercGravadas = Decimal::sumar($mercGravadas, $l['monto_total']);
            }

            $descuentos = Decimal::sumar($descuentos, $l['descuento']);
            $impuesto = Decimal::sumar($impuesto, $l['impuesto']);
            $desglose[$l['codigo_tarifa']] = Decimal::sumar($desglose[$l['codigo_tarifa']] ?? '0', $l['impuesto']);
        }

        $totalGravado = Decimal::sumar($servGravados, $mercGravadas);
        $totalVenta = $totalGravado;
        $ventaNeta = Decimal::restar($totalVenta, $descuentos);
        $totalComprobante = Decimal::sumar($ventaNeta, $impuesto, $otrosCargos);

        $nodo = $this->hijo($raiz, 'ResumenFactura');
        $moneda = $this->hijo($nodo, 'CodigoTipoMoneda');
        $this->hijo($moneda, 'CodigoMoneda', 'CRC');
        $this->hijo($moneda, 'TipoCambio', Decimal::xml('1'));

        $this->hijo($nodo, 'TotalServGravados', Decimal::xml($servGravados));
        $this->hijo($nodo, 'TotalMercanciasGravadas', Decimal::xml($mercGravadas));
        $this->hijo($nodo, 'TotalGravado', Decimal::xml($totalGravado));
        $this->hijo($nodo, 'TotalVenta', Decimal::xml($totalVenta));

        if (! Decimal::esCero($descuentos)) {
            $this->hijo($nodo, 'TotalDescuentos', Decimal::xml($descuentos));
        }

        $this->hijo($nodo, 'TotalVentaNeta', Decimal::xml($ventaNeta));

        ksort($desglose);
        foreach ($desglose as $codigoTarifa => $monto) {
            $d = $this->hijo($nodo, 'TotalDesgloseImpuesto');
            $this->hijo($d, 'Codigo', Documento::IMPUESTO_IVA);
            $this->hijo($d, 'CodigoTarifaIVA', $codigoTarifa);
            $this->hijo($d, 'TotalMontoImpuesto', Decimal::xml($monto));
        }

        $this->hijo($nodo, 'TotalImpuesto', Decimal::xml($impuesto));

        if (! Decimal::esCero($otrosCargos)) {
            $this->hijo($nodo, 'TotalOtrosCargos', Decimal::xml($otrosCargos));
        }

        foreach ($this->mediosPago($mediosPago, $totalComprobante) as $codigo => $monto) {
            $m = $this->hijo($nodo, 'MedioPago');
            $this->hijo($m, 'TipoMedioPago', $codigo);

            if ($codigo === Documento::MEDIO_OTROS) {
                $this->hijo($m, 'MedioPagoOtros', 'Otro medio de pago');
            }

            $this->hijo($m, 'TotalMedioPago', Decimal::xml($monto));
        }

        $this->hijo($nodo, 'TotalComprobante', Decimal::xml($totalComprobante));

        $this->resumen = [
            'total_venta' => Decimal::xml($totalVenta),
            'total_descuentos' => Decimal::xml($descuentos),
            'total_impuesto' => Decimal::xml($impuesto),
            'total_otros_cargos' => Decimal::xml($otrosCargos),
            'total_comprobante' => Decimal::xml($totalComprobante),
        ];
    }

    /**
     * Agrupa los pagos por medio (máximo 4 en v4.4) y los ajusta para que sumen el total del
     * comprobante: el vuelto se descuenta del efectivo y cualquier diferencia de redondeo se
     * aplica al medio con mayor monto.
     *
     * @return array<string, string>
     */
    private function mediosPago(array $pagos, string $total): array
    {
        $porMedio = [];

        foreach ($pagos as $p) {
            $codigo = (string) $p['codigo'];
            $porMedio[$codigo] = Decimal::sumar($porMedio[$codigo] ?? '0', Decimal::de($p['monto']));
        }

        if ($porMedio === []) {
            return [Documento::MEDIO_EFECTIVO => $total];
        }

        arsort($porMedio, SORT_NUMERIC);

        // Más de 4 medios: los menores se juntan en «otros»
        if (count($porMedio) > 4) {
            $primeros = array_slice($porMedio, 0, 3, true);
            $resto = Decimal::sumar(...array_values(array_slice($porMedio, 3, null, true)));
            $primeros[Documento::MEDIO_OTROS] = Decimal::sumar($primeros[Documento::MEDIO_OTROS] ?? '0', $resto);
            $porMedio = $primeros;
        }

        $exceso = Decimal::restar(Decimal::sumar(...array_values($porMedio)), $total);

        if (Decimal::comparar($exceso, '0') > 0 && isset($porMedio[Documento::MEDIO_EFECTIVO])) {
            $quitar = Decimal::comparar($exceso, $porMedio[Documento::MEDIO_EFECTIVO]) > 0 ? $porMedio[Documento::MEDIO_EFECTIVO] : $exceso;
            $porMedio[Documento::MEDIO_EFECTIVO] = Decimal::restar($porMedio[Documento::MEDIO_EFECTIVO], $quitar);
        }

        $porMedio = array_filter($porMedio, fn ($m) => Decimal::comparar($m, '0') > 0);

        if ($porMedio === []) {
            return [Documento::MEDIO_EFECTIVO => $total];
        }

        $diferencia = Decimal::restar($total, Decimal::sumar(...array_values($porMedio)));
        $mayor = array_keys($porMedio, max($porMedio))[0];
        $porMedio[$mayor] = Decimal::sumar($porMedio[$mayor], $diferencia);

        return $porMedio;
    }

    private function referencia(DOMElement $raiz, array $r): void
    {
        $nodo = $this->hijo($raiz, 'InformacionReferencia');
        $this->hijo($nodo, 'TipoDocIR', $r['tipo']);
        $this->hijo($nodo, 'Numero', $r['numero']);
        $this->hijo($nodo, 'FechaEmisionIR', $r['fecha']->format('Y-m-d\TH:i:sP'));
        $this->hijo($nodo, 'Codigo', $r['codigo'] ?? Documento::REFERENCIA_ANULA);
        $this->hijo($nodo, 'Razon', $this->recortar($r['razon'] ?: 'Anulación del comprobante', 180));
    }

    private function hijo(DOMElement $padre, string $nombre, ?string $valor = null): DOMElement
    {
        $nodo = $this->doc->createElementNS($this->ns, $nombre);

        if ($valor !== null) {
            $nodo->appendChild($this->doc->createTextNode($valor));
        }

        $padre->appendChild($nodo);

        return $nodo;
    }

    private function recortar(string $texto, int $maximo): string
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', $texto)), 0, $maximo);
    }

    /** Detalle tiene mínimo 3 caracteres. */
    private function detalleMinimo(string $detalle): string
    {
        $detalle = trim($detalle);

        return mb_strlen($detalle) >= 3 ? $detalle : str_pad($detalle, 3, '.');
    }
}

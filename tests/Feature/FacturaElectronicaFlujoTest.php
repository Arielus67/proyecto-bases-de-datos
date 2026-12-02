<?php

namespace Tests\Feature;

use App\Support\Empresa;
use App\Support\Fe\Configuracion;
use App\Support\Fe\Emisor;
use App\Support\Fe\Firmador;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\EsquemaSqlite;
use Tests\Concerns\LlavePrueba;
use Tests\TestCase;

/** Factura electrónica de punta a punta: emisión, envío, respuesta de Hacienda y nota de crédito. */
class FacturaElectronicaFlujoTest extends TestCase
{
    use EsquemaSqlite;
    use LlavePrueba;

    private int $admin;

    private static ?string $p12 = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();

        $bd = DB::connection('mysql');
        $bd->statement('ALTER TABLE PRODUCTO ADD COLUMN cabys TEXT');
        $bd->statement("CREATE TABLE EMPRESA (id_empresa INTEGER PRIMARY KEY, nombre_comercial TEXT NOT NULL, razon_social TEXT, tipo_identificacion TEXT NOT NULL DEFAULT 'JURIDICA', identificacion TEXT, actividad_economica TEXT, telefono TEXT, correo TEXT, sitio_web TEXT, pais TEXT NOT NULL DEFAULT 'CR', provincia TEXT, canton TEXT, distrito TEXT, direccion TEXT, logo TEXT, moneda TEXT NOT NULL DEFAULT 'CRC', tasa_iva REAL NOT NULL DEFAULT 13, tasa_servicio REAL NOT NULL DEFAULT 10, mensaje_ticket TEXT, responsable_datos TEXT, correo_privacidad TEXT, dias_retencion_bitacora INTEGER NOT NULL DEFAULT 365)");
        $bd->statement("CREATE TABLE FE_CONFIGURACION (id_configuracion INTEGER PRIMARY KEY, activa INTEGER NOT NULL DEFAULT 0, ambiente TEXT NOT NULL DEFAULT 'sandbox', usuario_atv TEXT, clave_atv TEXT, llave_p12 TEXT, pin_p12 TEXT, certificado_titular TEXT, certificado_vence TEXT, sucursal TEXT NOT NULL DEFAULT '001', terminal TEXT NOT NULL DEFAULT '00001', fecha_actualizacion TEXT)");
        $bd->statement('CREATE TABLE CONSECUTIVO_FE (tipo TEXT NOT NULL, sucursal TEXT NOT NULL, terminal TEXT NOT NULL, ultimo INTEGER NOT NULL DEFAULT 0, PRIMARY KEY (tipo, sucursal, terminal))');
        $bd->statement("CREATE TABLE COMPROBANTE_ELECTRONICO (id_comprobante INTEGER PRIMARY KEY AUTOINCREMENT, id_factura INTEGER NOT NULL, tipo TEXT NOT NULL, clave TEXT NOT NULL UNIQUE, consecutivo TEXT NOT NULL UNIQUE, fecha_emision TEXT NOT NULL, ambiente TEXT NOT NULL, estado TEXT NOT NULL DEFAULT 'PENDIENTE', total REAL NOT NULL DEFAULT 0, receptor_nombre TEXT, receptor_correo TEXT, correo_enviado TEXT, xml_firmado TEXT, xml_respuesta TEXT, detalle_estado TEXT, intentos INTEGER NOT NULL DEFAULT 0, proximo_intento TEXT, id_referencia INTEGER, fecha_creacion TEXT DEFAULT CURRENT_TIMESTAMP, fecha_actualizacion TEXT, UNIQUE (id_factura, tipo))");

        $bd->table('EMPRESA')->insert([
            'id_empresa' => 1,
            'nombre_comercial' => 'La Cuchara de Luisón',
            'razon_social' => 'Inversiones La Cuchara S.A.',
            'tipo_identificacion' => 'JURIDICA',
            'identificacion' => '3-101-123456',
            'actividad_economica' => '5610.01',
            'telefono' => '2758-1234',
            'correo' => 'facturas@cuchara.cr',
            'provincia' => 'Limón',
            'canton' => 'Limón',
            'distrito' => 'Limón',
            'direccion' => '200 m norte del parque Vargas',
        ]);
        $bd->table('PRODUCTO')->where('nombre_producto', 'Casado')->update(['cabys' => '6331000000000']);
        $bd->table('PRODUCTO')->where('nombre_producto', 'Refresco natural')->update(['cabys' => '2399300000000']);
        $bd->table('METODO_PAGO')->insert(['nombre_metodo' => 'SINPE Móvil']);

        Empresa::olvidar();
        Cache::flush();

        self::$p12 ??= $this->crearLlaveP12('2468');

        Configuracion::guardar([
            'activa' => 1,
            'ambiente' => 'sandbox',
            'usuario_atv' => 'cpj-3-101-123456@stag.comprobanteselectronicos.go.cr',
            'clave_atv' => 'clave-del-atv',
            'llave_p12' => self::$p12,
            'pin_p12' => '2468',
            'sucursal' => '001',
            'terminal' => '00001',
        ]);

        $this->admin = $this->crearEmpleado('Administrador', 'admin@cuchara.cr');
    }

    protected function tearDown(): void
    {
        Empresa::olvidar();
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    /** Pedido con 2 casados y 1 refresco, cobrado: subtotal 10 500, IVA 1 365, servicio 1 050. */
    private function facturaCobrada(?int $idCliente = null, string $estadoPedido = 'FACTURADO'): int
    {
        $bd = DB::connection('mysql');
        $turno = $bd->table('TURNO_CAJA')->insertGetId(['id_empleado' => $this->admin, 'monto_inicial' => 0], 'id_turno');
        $pedido = $bd->table('PEDIDO')->insertGetId(['token_idempotencia' => uniqid('t', true), 'id_mesa' => 1, 'id_empleado' => $this->admin, 'estado' => $estadoPedido, 'subtotal' => 10500], 'id_pedido');
        $bd->table('DETALLE_PEDIDO')->insert([
            ['id_pedido' => $pedido, 'num_linea' => 1, 'id_producto' => 1, 'cantidad' => 2, 'precio_unitario' => 4500],
            ['id_pedido' => $pedido, 'num_linea' => 2, 'id_producto' => 2, 'cantidad' => 1, 'precio_unitario' => 1500],
        ]);

        $factura = $bd->table('FACTURA')->insertGetId([
            'numero_factura' => 'FAC-' . str_pad((string) $pedido, 8, '0', STR_PAD_LEFT),
            'id_pedido' => $pedido, 'id_cliente' => $idCliente, 'id_empleado' => $this->admin, 'id_turno' => $turno,
            'subtotal' => 10500, 'descuento' => 0, 'impuesto_ventas' => 1365, 'servicio' => 1050, 'total' => 12915, 'vuelto' => 85,
        ], 'id_factura');
        $bd->table('PAGO')->insert(['id_factura' => $factura, 'id_metodo_pago' => 1, 'monto' => 13000]);

        return $factura;
    }

    private function fingirHacienda(string $estadoFinal = 'aceptado'): void
    {
        $mensaje = '<?xml version="1.0" encoding="UTF-8"?><MensajeHacienda><DetalleMensaje>' . ($estadoFinal === 'aceptado' ? 'Comprobante aceptado' : 'El código CABYS no existe') . '</DetalleMensaje></MensajeHacienda>';

        Http::fake([
            'idp.comprobanteselectronicos.go.cr/*' => Http::response(['access_token' => 'token-prueba', 'expires_in' => 300]),
            'api-sandbox.comprobanteselectronicos.go.cr/recepcion/v1/recepcion/' => Http::response('', 202),
            'api-sandbox.comprobanteselectronicos.go.cr/recepcion/v1/recepcion/*' => Http::response(['ind-estado' => $estadoFinal, 'respuesta-xml' => base64_encode($mensaje)]),
        ]);
    }

    public function test_el_cobro_genera_un_tiquete_firmado_y_hacienda_lo_acepta(): void
    {
        $this->fingirHacienda();
        $factura = $this->facturaCobrada();

        $id = Emisor::emitirVenta($factura);
        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();

        $this->assertSame('04', $c->tipo);
        $this->assertSame('00100001040000000001', $c->consecutivo);
        $this->assertSame(50, strlen($c->clave));
        $this->assertStringContainsString('003101123456', $c->clave);
        $this->assertSame(Emisor::PENDIENTE, $c->estado);
        $this->assertTrue(Firmador::verificar($c->xml_firmado));
        // Ubicación por nombre → códigos de Hacienda (Limón 7-01-01) y actividad sin puntos
        $this->assertStringContainsString('<Provincia>7</Provincia><Canton>01</Canton><Distrito>01</Distrito>', $c->xml_firmado);
        $this->assertStringContainsString('<CodigoActividadEmisor>561001</CodigoActividadEmisor>', $c->xml_firmado);
        $this->assertStringContainsString('<TotalComprobante>12915.00000</TotalComprobante>', $c->xml_firmado);
        $this->assertEquals(12915, (float) $c->total);

        // Envío (202) y, en la consulta siguiente, la aceptación
        $this->assertSame(Emisor::ENVIADO, Emisor::procesar($id));
        $this->assertSame(Emisor::ACEPTADO, Emisor::procesar($id));

        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();
        $this->assertStringContainsString('MensajeHacienda', $c->xml_respuesta);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recepcion/')
            && $r['clave'] === $c->clave
            && $r['emisor']['numeroIdentificacion'] === '3101123456'
            && base64_decode($r['comprobanteXml']) === $c->xml_firmado);

        // Un segundo intento sobre la misma factura no duplica el comprobante
        $this->assertSame($id, Emisor::emitirVenta($factura));
    }

    public function test_con_cliente_con_cedula_se_emite_factura_electronica(): void
    {
        $this->fingirHacienda();
        $cliente = DB::connection('mysql')->table('CLIENTE')->insertGetId(['cedula' => '1-1234-0567', 'nombre' => 'Ana', 'apellido' => 'Mora', 'correo' => 'ana@example.com'], 'id_cliente');

        $id = Emisor::emitirVenta($this->facturaCobrada($cliente));
        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();

        $this->assertSame('01', $c->tipo);
        $this->assertSame('Ana Mora', $c->receptor_nombre);
        $this->assertStringContainsString('<Receptor><Nombre>Ana Mora</Nombre><Identificacion><Tipo>01</Tipo><Numero>112340567</Numero>', $c->xml_firmado);

        Emisor::procesar($id);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/recepcion/') && ($r['receptor']['numeroIdentificacion'] ?? null) === '112340567');
    }

    public function test_al_aceptarse_la_factura_el_cliente_la_recibe_por_correo_con_el_xml(): void
    {
        $this->fingirHacienda();
        $cliente = DB::connection('mysql')->table('CLIENTE')->insertGetId(['cedula' => '112340567', 'nombre' => 'Ana', 'apellido' => 'Mora', 'correo' => 'ana@example.com'], 'id_cliente');
        $id = Emisor::emitirVenta($this->facturaCobrada($cliente));

        Emisor::procesar($id);
        $this->assertSame(Emisor::ACEPTADO, Emisor::procesar($id));

        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();
        $this->assertNotNull($c->correo_enviado);

        $correos = Mail::getSymfonyTransport()->messages();
        $this->assertCount(1, $correos);
        $mensaje = $correos[0]->getOriginalMessage();
        $this->assertSame('ana@example.com', $mensaje->getTo()[0]->getAddress());
        $this->assertStringContainsString('Factura electrónica ' . $c->consecutivo, $mensaje->getSubject());
        $this->assertStringContainsString($c->clave, $mensaje->getHtmlBody());
        $this->assertStringContainsString('₡12.915,00', $mensaje->getHtmlBody());
        $adjuntos = array_map(fn ($a) => $a->getFilename(), $mensaje->getAttachments());
        $this->assertSame([$c->clave . '.xml', $c->clave . '-respuesta.xml'], $adjuntos);

        // Reenvío manual desde el panel
        $this->iniciarSesionComo($this->admin)->post(route('admin.fe.correo', $id))->assertSessionHas('success', 'Comprobante enviado a ana@example.com.');
        $this->assertCount(2, Mail::getSymfonyTransport()->messages());
    }

    public function test_sin_conexion_con_hacienda_la_clave_lleva_la_situacion_3(): void
    {
        $sinRed = true;
        Http::fake(function ($peticion) use (&$sinRed) {
            if ($sinRed) {
                throw new \Illuminate\Http\Client\ConnectionException('Could not resolve host');
            }

            return str_contains($peticion->url(), 'idp.') ? Http::response(['access_token' => 't', 'expires_in' => 300]) : Http::response('', 202);
        });

        $primero = Emisor::emitirVenta($this->facturaCobrada());
        Emisor::procesar($primero); // falla la conexión

        $segundo = Emisor::emitirVenta($this->facturaCobrada());
        $claves = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->whereIn('id_comprobante', [$primero, $segundo])->orderBy('id_comprobante')->pluck('clave');

        $this->assertSame('1', $claves[0][41], 'Antes del corte: situación normal');
        $this->assertSame('3', $claves[1][41], 'Durante el corte: sin internet');

        // Vuelve la conexión: los siguientes salen normales
        $sinRed = false;
        $this->assertSame(Emisor::ENVIADO, Emisor::procesar($segundo));
        $tercero = Emisor::emitirVenta($this->facturaCobrada());
        $this->assertSame('1', DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $tercero)->value('clave')[41]);
    }

    public function test_los_consecutivos_avanzan_por_tipo_de_documento(): void
    {
        $this->fingirHacienda();

        $a = Emisor::emitirVenta($this->facturaCobrada());
        $b = Emisor::emitirVenta($this->facturaCobrada());

        $consecutivos = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->whereIn('id_comprobante', [$a, $b])->orderBy('id_comprobante')->pluck('consecutivo')->all();

        $this->assertSame(['00100001040000000001', '00100001040000000002'], $consecutivos);
    }

    public function test_si_hacienda_no_responde_se_reintenta_mas_tarde(): void
    {
        Http::fake([
            'idp.comprobanteselectronicos.go.cr/*' => Http::response(['access_token' => 'token-prueba', 'expires_in' => 300]),
            'api-sandbox.comprobanteselectronicos.go.cr/*' => Http::response('Servicio no disponible', 503),
        ]);

        $id = Emisor::emitirVenta($this->facturaCobrada());

        $this->assertSame(Emisor::PENDIENTE, Emisor::procesar($id));

        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();
        $this->assertSame(1, (int) $c->intentos);
        $this->assertNotNull($c->proximo_intento);
        // Ya no está en la cola de esta corrida: espera su turno
        $this->assertNotContains($id, Emisor::porProcesar());
    }

    public function test_el_rechazo_de_hacienda_queda_registrado_con_su_motivo(): void
    {
        $this->fingirHacienda('rechazado');
        $id = Emisor::emitirVenta($this->facturaCobrada());

        Emisor::procesar($id);
        $this->assertSame(Emisor::RECHAZADO, Emisor::procesar($id));
        $this->assertSame('El código CABYS no existe', DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->value('detalle_estado'));
    }

    public function test_un_pin_equivocado_deja_el_comprobante_en_error_sin_frenar_la_caja(): void
    {
        DB::connection('mysql')->table('FE_CONFIGURACION')->update(['pin_p12' => \Illuminate\Support\Facades\Crypt::encryptString('9999')]);

        $id = Emisor::emitirVenta($this->facturaCobrada());
        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();

        $this->assertSame(Emisor::ERROR, $c->estado);
        $this->assertStringContainsString('PIN', $c->detalle_estado);
        $this->assertNotContains($id, Emisor::porProcesar());
    }

    public function test_la_caja_no_cobra_productos_sin_cabys_con_la_emision_activa(): void
    {
        $bd = DB::connection('mysql');
        $pedido = $bd->table('PEDIDO')->insertGetId(['token_idempotencia' => 'sin-cabys', 'id_mesa' => 1, 'id_empleado' => $this->admin, 'estado' => 'LISTO', 'subtotal' => 7800], 'id_pedido');
        $bd->table('DETALLE_PEDIDO')->insert(['id_pedido' => $pedido, 'num_linea' => 1, 'id_producto' => 3, 'cantidad' => 1, 'precio_unitario' => 7800]);
        $bd->table('CAJERO')->insert(['id_empleado' => $this->admin, 'codigo_caja' => 'CAJA-1']);

        $this->iniciarSesionComo($this->admin)
            ->postJson(route('caja.cobrar', $pedido), ['id_cajero' => $this->admin, 'pagos' => [['id_metodo_pago' => 1, 'monto' => 10000]]])
            ->assertStatus(422)
            ->assertJsonFragment(['error' => 'No se puede emitir el comprobante electrónico: Pargo frito no tiene código CABYS. Un administrador debe agregarlo en Productos.']);
    }

    public function test_anular_una_factura_emite_la_nota_de_credito(): void
    {
        $this->fingirHacienda();
        $factura = $this->facturaCobrada();
        $venta = Emisor::emitirVenta($factura);
        Emisor::procesar($venta);
        Emisor::procesar($venta);

        $this->iniciarSesionComo($this->admin)
            ->patch(route('admin.facturas.anular', $factura), ['motivo_anulacion' => 'Cobro duplicado'])
            ->assertSessionHas('success', 'Factura anulada. Se emitió la nota de crédito electrónica y se enviará a Hacienda.');

        $nota = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_factura', $factura)->where('tipo', '03')->first();
        $clave = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $venta)->value('clave');

        $this->assertNotNull($nota);
        $this->assertSame('00100001030000000001', $nota->consecutivo);
        // Sin PHP-FPM el envío no se hace en la petición: lo toma fe:procesar
        $this->assertSame(Emisor::PENDIENTE, $nota->estado);
        $this->artisan('fe:procesar')->assertSuccessful();
        $this->assertSame(Emisor::ENVIADO, DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $nota->id_comprobante)->value('estado'));
        $this->assertStringContainsString('<InformacionReferencia><TipoDocIR>04</TipoDocIR><Numero>' . $clave . '</Numero>', $nota->xml_firmado);
        $this->assertStringContainsString('<Razon>Cobro duplicado</Razon>', $nota->xml_firmado);
    }

    public function test_sin_comprobante_aceptable_la_anulacion_no_emite_nota_de_credito(): void
    {
        DB::connection('mysql')->table('FE_CONFIGURACION')->update(['pin_p12' => \Illuminate\Support\Facades\Crypt::encryptString('9999')]);
        $factura = $this->facturaCobrada();
        Emisor::emitirVenta($factura); // queda en ERROR

        $this->iniciarSesionComo($this->admin)
            ->patch(route('admin.facturas.anular', $factura), ['motivo_anulacion' => 'Prueba'])
            ->assertSessionHas('success', 'Factura anulada correctamente.');

        $this->assertSame(0, DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('tipo', '03')->count());
    }

    public function test_el_ticket_muestra_la_clave_y_el_consecutivo(): void
    {
        $this->fingirHacienda();
        $factura = $this->facturaCobrada();
        $id = Emisor::emitirVenta($factura);
        $c = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->first();
        $numero = DB::connection('mysql')->table('FACTURA')->where('id_factura', $factura)->value('numero_factura');

        $this->iniciarSesionComo($this->admin)
            ->get(route('caja.ticket', $numero))
            ->assertOk()
            ->assertSee('TIQUETE ELECTRÓNICO')
            ->assertSee('PRUEBAS · SIN VALIDEZ FISCAL')
            ->assertSee($c->clave)
            ->assertSee($c->consecutivo)
            ->assertDontSee('COMPROBANTE INTERNO');
    }

    public function test_el_panel_lista_los_comprobantes_y_descarga_el_xml(): void
    {
        $this->fingirHacienda();
        $id = Emisor::emitirVenta($this->facturaCobrada());
        $consecutivo = DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->value('consecutivo');

        $this->iniciarSesionComo($this->admin);

        $this->get(route('admin.fe.index'))->assertOk()->assertSee($consecutivo)->assertSee('Pendiente de envío');
        $this->get(route('admin.fe.show', $id))->assertOk()->assertSee('Procesar ahora');
        $this->get(route('admin.fe.xml', [$id, 'firmado']))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8');
        $this->get(route('admin.fe.xml', [$id, 'respuesta']))->assertNotFound();

        $this->post(route('admin.fe.reintentar', $id))->assertSessionHas('success');
        $this->assertSame(Emisor::ENVIADO, DB::connection('mysql')->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $id)->value('estado'));
    }

    public function test_la_configuracion_valida_la_llave_y_guarda_los_secretos_cifrados(): void
    {
        $this->iniciarSesionComo($this->admin);
        $this->get(route('admin.fe.edit'))->assertOk()->assertSee('Emisión activa');

        $archivo = UploadedFile::fake()->createWithContent('llave.p12', $this->crearLlaveP12('1357', 365, 'NUEVO TITULAR'));

        // PIN equivocado: no se guarda
        $this->put(route('admin.fe.update'), [
            'activa' => 1, 'ambiente' => 'sandbox', 'usuario_atv' => 'usuario', 'sucursal' => '1', 'terminal' => '2',
            'llave_p12' => $archivo, 'pin_p12' => '0000',
        ])->assertSessionHasErrors('llave_p12');

        $archivo = UploadedFile::fake()->createWithContent('llave.p12', $this->crearLlaveP12('1357', 365, 'NUEVO TITULAR'));
        $this->put(route('admin.fe.update'), [
            'activa' => 1, 'ambiente' => 'sandbox', 'usuario_atv' => 'usuario', 'sucursal' => '1', 'terminal' => '2',
            'llave_p12' => $archivo, 'pin_p12' => '1357',
        ])->assertSessionHas('success');

        $fila = DB::connection('mysql')->table('FE_CONFIGURACION')->first();
        $this->assertSame('001', $fila->sucursal);
        $this->assertSame('00002', $fila->terminal);
        $this->assertSame('NUEVO TITULAR', $fila->certificado_titular);
        $this->assertStringNotContainsString('1357', $fila->pin_p12);
        // La contraseña del ATV vacía conserva la guardada
        $this->assertSame('clave-del-atv', Configuracion::actual()->claveAtv());
        $this->assertSame('1357', Configuracion::actual()->pinP12());
    }

    public function test_no_se_activa_la_emision_con_datos_incompletos(): void
    {
        DB::connection('mysql')->table('EMPRESA')->update(['actividad_economica' => null]);
        Empresa::olvidar();

        $this->iniciarSesionComo($this->admin)
            ->put(route('admin.fe.update'), ['activa' => 1, 'ambiente' => 'sandbox', 'usuario_atv' => 'usuario', 'sucursal' => '1', 'terminal' => '1'])
            ->assertSessionHas('error');

        $this->assertFalse(Configuracion::emisionActiva());
    }

    public function test_el_buscador_cabys_consulta_el_catalogo_de_hacienda(): void
    {
        Http::fake(['api.hacienda.go.cr/fe/cabys*' => Http::response(['total' => 1, 'cantidad' => 1, 'cabys' => [
            ['codigo' => '6331000000000', 'descripcion' => 'Suministro de comida, servicio de restaurante con mesero', 'impuesto' => 13],
            ['codigo' => 'no-valido', 'descripcion' => 'Se descarta'],
        ]])]);

        $this->iniciarSesionComo($this->admin)
            ->getJson(route('api.cabys', ['q' => 'restaurante']))
            ->assertOk()
            ->assertExactJson(['resultados' => [['codigo' => '6331000000000', 'descripcion' => 'Suministro de comida, servicio de restaurante con mesero', 'impuesto' => 13]]]);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'q=restaurante'));

        // Un cajero no administra productos
        $cajero = $this->crearEmpleado('Cajero', 'cajero@cuchara.cr');
        $this->iniciarSesionComo($cajero)->getJson(route('api.cabys', ['q' => 'restaurante']))->assertForbidden();
    }

    public function test_probar_conexion_informa_credenciales_rechazadas(): void
    {
        Http::fake(['idp.comprobanteselectronicos.go.cr/*' => Http::response(['error' => 'invalid_grant'], 401)]);

        $this->iniciarSesionComo($this->admin)
            ->post(route('admin.fe.probar'))
            ->assertSessionHas('error', 'Hacienda rechazó el usuario o la contraseña del ATV (sandbox).');
    }
}

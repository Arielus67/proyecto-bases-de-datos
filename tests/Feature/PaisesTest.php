<?php

namespace Tests\Feature;

use App\Support\Empresa;
use App\Support\Fe\Configuracion;
use App\Support\Formato;
use App\Support\Modalidad;
use App\Support\Pais;
use App\Support\TipoCambio;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/**
 * El restaurante trabaja en su país de Centroamérica (actualización 012): moneda y formato de
 * cifras, impuestos, formas de pago, tipo de cambio para recibir dólares, y la factura electrónica
 * y SINPE Móvil solo en Costa Rica.
 */
class PaisesTest extends TestCase
{
    use EsquemaSqlite;

    private string $archivoCambio;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        $this->bd()->statement('CREATE TABLE IF NOT EXISTS EMPRESA (id_empresa INTEGER PRIMARY KEY, nombre_comercial TEXT NOT NULL, pais TEXT NOT NULL DEFAULT \'CR\', moneda TEXT NOT NULL DEFAULT \'CRC\', tasa_iva REAL NOT NULL DEFAULT 13, tasa_servicio REAL NOT NULL DEFAULT 10, tipo_cambio REAL NULL, modo_operacion TEXT NOT NULL DEFAULT \'RESTAURANTE\', modo_cocina TEXT NOT NULL DEFAULT \'PANTALLA\', venta_rapida INTEGER NOT NULL DEFAULT 0)');
        $this->bd()->table('EMPRESA')->updateOrInsert(['id_empresa' => 1], ['nombre_comercial' => 'Soda de prueba']);
        $this->bd()->table('METODO_PAGO')->insert(['nombre_metodo' => 'SINPE Móvil']);

        // El tipo de cambio automático va a un archivo propio de cada prueba
        $this->archivoCambio = storage_path('app/tipos-cambio.json');
        File::move($this->archivoCambio, $this->archivoCambio . '.respaldo-prueba') ?: null;
        Empresa::olvidar();
        TipoCambio::reiniciar();
    }

    protected function tearDown(): void
    {
        File::delete($this->archivoCambio);
        if (is_file($this->archivoCambio . '.respaldo-prueba')) {
            File::move($this->archivoCambio . '.respaldo-prueba', $this->archivoCambio);
        }
        Empresa::olvidar();
        TipoCambio::reiniciar();
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function bd()
    {
        return DB::connection('mysql');
    }

    private function metodos(): array
    {
        return $this->bd()->table('METODO_PAGO')->orderBy('nombre_metodo')->pluck('nombre_metodo')->all();
    }

    private function fingirTiposDeCambio(): void
    {
        Http::fake([TipoCambio::FUENTE => Http::response(['result' => 'success', 'rates' => [
            'USD' => 1, 'CRC' => 505.123, 'NIO' => 36.81, 'HNL' => 26.9, 'GTQ' => 7.65, 'EUR' => 0.9,
        ]])]);
    }

    public function test_costa_rica_es_el_pais_por_defecto_con_colones_y_su_formato(): void
    {
        $this->assertSame('CR', Pais::codigo());
        $this->assertSame("₡4\u{00A0}200,50", Formato::dinero(4200.5));
        $this->assertSame('IVA', Pais::impuesto());
        $this->assertTrue(Pais::facturacionElectronica());
    }

    public function test_elegir_guatemala_configura_moneda_impuestos_y_formas_de_pago(): void
    {
        Pais::configurar('GT');

        $empresa = Empresa::datos();
        $this->assertSame('GT', $empresa->pais);
        $this->assertSame('GTQ', $empresa->moneda);
        $this->assertEquals(12, $empresa->tasa_iva);
        $this->assertSame('Q4,200.50', Formato::dinero(4200.5));
        $this->assertSame('-Q15.00', Pais::dinero(-15));

        // Sus formas de pago, y sin SINPE Móvil (no tenía pagos)
        $this->assertSame(['Efectivo', 'Tarjeta', 'Transferencia'], $this->metodos());
    }

    public function test_cada_pais_tiene_su_moneda_y_simbolo(): void
    {
        $esperado = ['CR' => '₡1 000,00', 'PA' => '$1,000.00', 'NI' => 'C$1,000.00', 'HN' => 'L1,000.00', 'SV' => '$1,000.00', 'GT' => 'Q1,000.00'];

        foreach ($esperado as $codigo => $monto) {
            Pais::configurar($codigo);
            $this->assertSame($monto, str_replace("\u{00A0}", ' ', Formato::dinero(1000)), $codigo);
        }

        $this->assertSame('ITBMS', Pais::datos('PA')['impuesto']);
        $this->assertSame('ISV', Pais::datos('HN')['impuesto']);
    }

    public function test_sinpe_y_la_factura_electronica_solo_existen_en_costa_rica(): void
    {
        Pais::configurar('CR');
        $this->assertContains('SINPE Móvil', $this->metodos());
        $this->assertTrue(Modalidad::pantallaVisible('admin.fe.edit'));

        Pais::configurar('PA');
        $this->assertNotContains('SINPE Móvil', $this->metodos());
        $this->assertContains('Yappy', $this->metodos());
        $this->assertFalse(Pais::facturacionElectronica());
        $this->assertFalse(Configuracion::emisionActiva());
        $this->assertFalse(Modalidad::pantallaVisible('admin.fe.edit'));
        $this->assertFalse(Modalidad::pantallaVisible('admin.fe.index'));

    }

    public function test_fuera_de_costa_rica_no_se_crea_un_metodo_sinpe(): void
    {
        Pais::configurar('HN');
        $admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');

        $this->iniciarSesionComo($admin)
            ->post(route('admin.metodos-pago.store'), ['nombre_metodo' => 'Sinpe movil'])
            ->assertSessionHasErrors('nombre_metodo');
    }

    public function test_la_factura_electronica_responde_404_fuera_de_costa_rica(): void
    {
        Pais::configurar('SV');
        $admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');

        $this->iniciarSesionComo($admin)->get(route('admin.fe.edit'))->assertNotFound();
        $this->iniciarSesionComo($admin)->get(route('api.cabys', ['q' => 'cafe']))->assertNotFound();
    }

    public function test_el_tipo_de_cambio_se_baja_cada_dia_y_el_del_administrador_manda(): void
    {
        $this->fingirTiposDeCambio();

        $this->artisan('tipo-cambio:actualizar')->assertSuccessful();

        $guardado = json_decode(File::get($this->archivoCambio), true);
        $this->assertSame(['CRC' => 505.123, 'NIO' => 36.81, 'HNL' => 26.9, 'GTQ' => 7.65], $guardado['tasas']);

        $this->assertSame(505.12, TipoCambio::actual());
        $this->assertTrue(Pais::aceptaDolares());

        // El administrador fija el suyo
        $this->bd()->table('EMPRESA')->update(['tipo_cambio' => 500]);
        Empresa::olvidar();
        $this->assertSame(500.0, TipoCambio::actual());

        // Cambiar de país olvida el tipo propio (era de otra moneda)... en Panamá ya se cobra en dólares
        Pais::configurar('PA');
        $this->assertSame(1.0, TipoCambio::actual());
        $this->assertFalse(Pais::aceptaDolares());
    }

    public function test_si_el_servicio_falla_se_conserva_el_ultimo_tipo_de_cambio(): void
    {
        Http::fake([TipoCambio::FUENTE => Http::sequence()
            ->push(['result' => 'success', 'rates' => ['CRC' => 505.123, 'NIO' => 36.81, 'HNL' => 26.9, 'GTQ' => 7.65]])
            ->whenEmpty(Http::response('caído', 503))]);
        $this->artisan('tipo-cambio:actualizar')->assertSuccessful();
        $this->artisan('tipo-cambio:actualizar')->assertFailed();

        TipoCambio::reiniciar();
        $this->assertSame(505.12, TipoCambio::actual());

        // Un tipo automático de hace más de una semana ya no se usa
        $this->travel(8)->days();
        $this->assertNull(TipoCambio::actual());
        $this->assertFalse(Pais::aceptaDolares());
    }

    public function test_los_dolares_recibidos_se_convierten_con_el_tipo_del_servidor(): void
    {
        $this->bd()->table('EMPRESA')->update(['tipo_cambio' => 500]);
        Empresa::olvidar();

        $pagos = TipoCambio::convertirPagos([
            ['id_metodo_pago' => 1, 'monto' => 1.0, 'referencia' => null, 'dolares' => 20.5],
            ['id_metodo_pago' => 2, 'monto' => 3000.0, 'referencia' => '1234', 'dolares' => null],
        ]);

        $this->assertSame(10250.0, $pagos[0]['monto']);
        $this->assertSame("US$20.50 × 500,00", $pagos[0]['referencia']);
        $this->assertArrayNotHasKey('dolares', $pagos[0]);
        $this->assertSame(['id_metodo_pago' => 2, 'monto' => 3000.0, 'referencia' => '1234'], $pagos[1]);

        // Sin tipo de cambio, los dólares no se convierten
        $this->bd()->table('EMPRESA')->update(['tipo_cambio' => null]);
        Empresa::olvidar();
        $this->assertSame(1.0, TipoCambio::convertirPagos([['id_metodo_pago' => 1, 'monto' => 1.0, 'referencia' => null, 'dolares' => 5]])[0]['monto']);
    }

    public function test_la_bienvenida_pregunta_el_pais_antes_de_empezar(): void
    {
        $empresa = new \App\Models\EmpresaCliente(['nombre' => 'Soda', 'plan' => 'esencial']);

        $html = view('auth.bienvenida', ['empresaCliente' => $empresa, 'nombre' => 'Soda', 'paises' => Pais::lista(), 'pais' => 'CR', 'errors' => new \Illuminate\Support\ViewErrorBag()])->render();

        $this->assertStringContainsString('¿En qué país está su restaurante?', $html);
        foreach (['Costa Rica', 'Panamá', 'Nicaragua', 'Honduras', 'El Salvador', 'Guatemala'] as $nombre) {
            $this->assertStringContainsString($nombre, $html);
        }
        $this->assertStringContainsString('Q quetzales · IVA 12 %', $html);
        $this->assertStringContainsString('value="CR" required checked', $html);
    }

    public function test_las_pantallas_reciben_la_moneda_del_pais(): void
    {
        Pais::configurar('NI');
        $this->bd()->table('EMPRESA')->update(['tipo_cambio' => 36.5]);
        Empresa::olvidar();

        $this->assertSame(['pais' => 'NI', 'moneda' => 'NIO', 'simbolo' => 'C$', 'decimal' => '.', 'miles' => ',', 'impuesto' => 'IVA', 'tipoCambio' => 36.5], Pais::paraJs());

        $admin = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $this->iniciarSesionComo($admin)->get(route('admin.productos.index'))->assertOk()
            ->assertSee('id="datos-moneda"', false)
            ->assertSee('"simbolo":"C$"', false);
    }
}

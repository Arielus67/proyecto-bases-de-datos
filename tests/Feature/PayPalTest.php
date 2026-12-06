<?php

namespace Tests\Feature;

use App\Models\Contratacion;
use App\Support\Cotizacion;
use App\Support\VerificadorCorreo;
use Illuminate\Http\Client\Request as PeticionHttp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Contratar en dólares con PayPal: orden, aprobación, captura verificada en el servidor. */
class PayPalTest extends TestCase
{
    use EsquemaSqlite;

    private const API = 'https://api-m.sandbox.paypal.com';

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        config([
            'services.onvo.activo' => true, 'services.onvo.secret_key' => null, 'services.onvo.public_key' => null, 'services.onvo.simular' => false,
            'services.paypal.activo' => true, 'services.paypal.client_id' => 'cliente-prueba', 'services.paypal.secret' => 'secreto-prueba',
            'services.paypal.modo' => 'sandbox', 'services.paypal.simular' => false,
        ]);

        $this->app->instance(VerificadorCorreo::class, new class extends VerificadorCorreo {
            protected function consultarDns(string $dominio): bool
            {
                return $dominio === 'sodalaesquina.cr';
            }
        });
        Cache::flush();
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'plan' => 'profesional', 'periodo' => 'anual', 'usuarios_extra' => 2, 'moneda' => 'USD',
            'nombre_restaurante' => 'Soda La Esquina', 'nombre_contacto' => 'María', 'apellido_contacto' => 'Rojas Mora',
            'correo' => 'maria@sodalaesquina.cr', 'telefono' => '8888 1234', 'provincia' => 'CR-H',
            'direccion' => 'Barva, 100 m norte de la iglesia', 'acepto' => '1',
        ], $cambios);
    }

    private function total(): string
    {
        return number_format(Cotizacion::calcular('profesional', 'anual', 2, 'USD')->total, 2, '.', '');
    }

    /** PayPal falso: token, crear la orden, consultarla (APPROVED) y capturarla con el monto dado. */
    private function fingirPayPal(string $montoCapturado, string $moneda = 'USD', string $estado = 'COMPLETED'): void
    {
        $captura = ['id' => 'ORDEN123', 'status' => $estado, 'payer' => ['email_address' => 'maria@ejemplo.com'],
            'purchase_units' => [['payments' => ['captures' => [['id' => 'CAPTURA9', 'status' => $estado, 'amount' => ['value' => $montoCapturado, 'currency_code' => $moneda]]]]]]];

        Http::fake([
            self::API . '/v1/oauth2/token' => Http::response(['access_token' => 'token-prueba']),
            self::API . '/v2/checkout/orders/ORDEN123/capture' => Http::response($captura, 201),
            self::API . '/v2/checkout/orders/ORDEN123' => Http::response(['id' => 'ORDEN123', 'status' => 'APPROVED']),
            self::API . '/v2/checkout/orders' => Http::response(['id' => 'ORDEN123', 'status' => 'PAYER_ACTION_REQUIRED', 'links' => [
                ['rel' => 'self', 'href' => self::API . '/v2/checkout/orders/ORDEN123'],
                ['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=ORDEN123'],
            ]], 201),
        ]);
    }

    public function test_en_dolares_se_crea_la_orden_en_paypal_con_el_monto_del_servidor(): void
    {
        $this->fingirPayPal($this->total());

        $this->post('/contratar', $this->datos(['total' => '1.00']))
            ->assertRedirect('https://www.sandbox.paypal.com/checkoutnow?token=ORDEN123');

        $contratacion = Contratacion::sole();
        $this->assertSame(Contratacion::PAYPAL, $contratacion->pasarela);
        $this->assertSame('USD', $contratacion->moneda);
        $this->assertSame('ORDEN123', $contratacion->sesion_pasarela);
        $this->assertSame(Contratacion::PENDIENTE, $contratacion->estado);

        Http::assertSent(fn (PeticionHttp $p) => $p->url() === self::API . '/v2/checkout/orders'
            && $p['purchase_units'][0]['amount'] === ['currency_code' => 'USD', 'value' => $this->total()]
            && $p['purchase_units'][0]['invoice_id'] === $contratacion->numero_orden
            && $p->hasHeader('PayPal-Request-Id', 'orden-' . $contratacion->numero_orden));
    }

    public function test_al_volver_de_paypal_se_captura_y_queda_pagada(): void
    {
        $this->fingirPayPal($this->total());
        $this->post('/contratar', $this->datos());

        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/paypal/retorno?token=ORDEN123&PayerID=XYZ')->assertRedirect(route('contratar.resultado', $orden));

        $contratacion = Contratacion::sole();
        $this->assertSame(Contratacion::PAGADA, $contratacion->estado);
        $this->assertSame('CAPTURA9', $contratacion->id_transaccion);
        $this->assertNull($contratacion->ultimos_digitos);
        Http::assertSent(fn (PeticionHttp $p) => $p->url() === self::API . '/v2/checkout/orders/ORDEN123/capture');
    }

    public function test_una_captura_por_otro_monto_o_moneda_no_se_da_por_pagada(): void
    {
        foreach ([['1.00', 'USD'], [$this->total(), 'EUR']] as [$monto, $moneda]) {
            Contratacion::query()->delete();
            $this->fingirPayPal($monto, $moneda);
            $this->post('/contratar', $this->datos());
            $this->get('/contratar/paypal/retorno?token=ORDEN123');

            $this->assertNotSame(Contratacion::PAGADA, Contratacion::sole()->estado, "{$monto} {$moneda}");
        }
    }

    public function test_cancelar_en_paypal_deja_la_contratacion_rechazada(): void
    {
        $this->fingirPayPal($this->total());
        $this->post('/contratar', $this->datos());

        $this->get('/contratar/paypal/cancelado?token=ORDEN123')->assertRedirect();
        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);

        // Un token que no es de ninguna contratación no sirve
        $this->get('/contratar/paypal/retorno?token=OTRA999999')->assertNotFound();
        $this->get('/contratar/paypal/retorno?token=<script>')->assertNotFound();
    }

    public function test_en_colones_sigue_siendo_con_tarjeta_y_sin_paypal_no_se_cobra_en_dolares(): void
    {
        config(['services.paypal.client_id' => null]);
        Http::fake();

        $this->from('/contratar')->post('/contratar', $this->datos())->assertRedirect('/contratar')->assertSessionHas('pago_error');
        $this->assertSame(0, Contratacion::count());
        Http::assertNothingSent();
    }

    public function test_paypal_simulado_completa_el_flujo_en_dolares(): void
    {
        config(['services.paypal.client_id' => null, 'services.paypal.simular' => true]);

        $this->post('/contratar', $this->datos())->assertRedirect();
        $orden = Contratacion::sole()->numero_orden;
        $this->get(route('contratar.simulador', $orden))->assertOk();
        $this->get(route('contratar.retorno', ['order' => $orden, 'code' => 1]));

        $this->assertSame(Contratacion::PAGADA, Contratacion::sole()->estado);
        $this->assertSame('USD', Contratacion::sole()->moneda);
    }

    public function test_la_csp_deja_ir_a_paypal_solo_si_esta_configurado(): void
    {
        $this->assertStringContainsString("form-action 'self' https://www.sandbox.paypal.com;", $this->get('/contratar')->headers->get('Content-Security-Policy'));

        config(['services.paypal.modo' => 'live']);
        $this->assertStringContainsString("form-action 'self' https://www.paypal.com;", $this->get('/contratar')->headers->get('Content-Security-Policy'));

        config(['services.paypal.client_id' => null]);
        $this->assertStringContainsString("form-action 'self';", $this->get('/contratar')->headers->get('Content-Security-Policy'));
    }

    public function test_la_ventana_en_dolares_ofrece_paypal_y_en_ingles(): void
    {
        $this->get('/contratar?moneda=USD&idioma=en')->assertOk()
            ->assertSee('name="moneda" value="USD"', false)
            ->assertSee('PayPal')
            ->assertSee('$49');

        $this->get('/contratar?moneda=CRC&idioma=es')->assertOk()
            ->assertSee('name="moneda" value="CRC"', false)
            ->assertSee('Pagar en dólares con PayPal');
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\ContratacionController;
use App\Models\Contratacion;
use App\Support\Cotizacion;
use App\Support\VerificadorCorreo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Ventana de pago: contratación de un plan con tarjeta (Tilopay). */
class ContratacionTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        Cache::forget('tilopay.token');
        config([
            'services.tilopay.api_user' => null,
            'services.tilopay.api_password' => null,
            'services.tilopay.key' => null,
            'services.tilopay.simular' => false,
            'services.tilopay.url' => 'https://app.tilopay.com/api/v1',
        ]);

        // Sin red en las pruebas: el DNS se responde con una lista fija de dominios
        $this->app->instance(VerificadorCorreo::class, new class extends VerificadorCorreo {
            public array $consultados = [];

            protected function consultarDns(string $dominio): bool
            {
                $this->consultados[] = $dominio;

                return in_array($dominio, ['sodalaesquina.cr', 'gmail.com', 'hotmial.com'], true);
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
            'plan' => 'profesional',
            'periodo' => 'anual',
            'usuarios_extra' => 2,
            'nombre_restaurante' => 'Soda La Esquina',
            'nombre_contacto' => 'María',
            'apellido_contacto' => 'Rojas Mora',
            'correo' => 'maria@sodalaesquina.cr',
            'telefono' => '8888 1234',
            'provincia' => 'CR-H',
            'direccion' => 'Barva, 100 m norte de la iglesia',
            'acepto' => '1',
        ], $cambios);
    }

    private function configurarTilopay(): void
    {
        config([
            'services.tilopay.api_user' => 'usuario',
            'services.tilopay.api_password' => 'clave',
            'services.tilopay.key' => 'llave-prueba',
        ]);
    }

    public function test_la_cotizacion_se_calcula_solo_con_la_configuracion(): void
    {
        $plan = config('planes.lista.profesional');
        $iva = (float) config('planes.iva_porcentaje');

        $mensual = Cotizacion::calcular('profesional', 'mensual', 3);
        $this->assertEqualsWithDelta($plan['mensual'] + 3 * $plan['usuario_extra'], $mensual->subtotal, 0.001);
        $this->assertEqualsWithDelta(round($mensual->subtotal * $iva / 100, 2), $mensual->iva, 0.001);
        $this->assertEqualsWithDelta($mensual->subtotal + $mensual->iva, $mensual->total, 0.001);

        $anual = Cotizacion::calcular('profesional', 'anual', 2);
        $this->assertEqualsWithDelta($plan['anual'] + 2 * $plan['usuario_extra'] * 12, $anual->subtotal, 0.001);

        $this->assertSame(2, Cotizacion::usuariosExtraPara('esencial', ['mesero' => 2, 'cajero' => 1, 'cocina' => 2]));
        $this->assertSame(0, Cotizacion::usuariosExtraPara('premium', ['mesero' => 1, 'cajero' => 1, 'cocina' => 1]));
    }

    public function test_la_pagina_de_contratar_funciona_sin_javascript_y_calcula_los_extras_del_equipo(): void
    {
        $this->get('/contratar?plan=esencial&periodo=anual&mesero=3&cajero=1&cocina=2')
            ->assertOk()
            ->assertSee('Datos del restaurante')
            ->assertSee('value="esencial" checked', false)
            ->assertSee('name="usuarios_extra"', false)
            ->assertSee('value="3"', false); // 2 meseros + 1 cocina por encima de lo incluido

        $this->get('/contratar?plan=no-existe')->assertOk()->assertSee('value="profesional" checked', false);
    }

    public function test_sin_pasarela_configurada_no_se_crea_la_contratacion(): void
    {
        $this->from('/contratar')->post('/contratar', $this->datos())
            ->assertRedirect('/contratar')
            ->assertSessionHas('pago_error');

        $this->assertSame(0, Contratacion::count());
    }

    public function test_valida_los_datos_y_los_terminos(): void
    {
        config(['services.tilopay.simular' => true]);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'no-es-correo', 'acepto' => null, 'plan' => 'gratis', 'usuarios_extra' => 999]))
            ->assertRedirect('/contratar')
            ->assertSessionHasErrors(['correo', 'acepto', 'plan', 'usuarios_extra']);

        $this->assertSame(0, Contratacion::count());
    }

    public function test_el_monto_lo_calcula_el_servidor_y_tilopay_recibe_la_orden(): void
    {
        $this->configurarTilopay();
        Http::fake([
            'app.tilopay.com/api/v1/login' => Http::response(['access_token' => 'token-prueba', 'token_type' => 'bearer', 'expires_in' => 86400]),
            'app.tilopay.com/api/v1/processPayment' => Http::response(['type' => '100', 'html' => 'Use url redirect', 'url' => 'https://secure.tilopay.com/htmls/prueba.html']),
        ]);

        // Un total inventado en el formulario se ignora
        $respuesta = $this->post('/contratar', $this->datos(['total' => '1.00']));
        $respuesta->assertRedirect('https://secure.tilopay.com/htmls/prueba.html');

        $contratacion = Contratacion::sole();
        $esperado = Cotizacion::calcular('profesional', 'anual', 2);
        $this->assertSame(Contratacion::PENDIENTE, $contratacion->estado);
        $this->assertEqualsWithDelta($esperado->total, (float) $contratacion->total, 0.001);
        $this->assertMatchesRegularExpression('/^ARQ-\d{6}-[A-Z0-9]{8}$/', $contratacion->numero_orden);

        Http::assertSent(function ($peticion) use ($contratacion, $esperado) {
            return str_ends_with($peticion->url(), '/processPayment')
                && $peticion->hasHeader('Authorization', 'Bearer token-prueba')
                && $peticion['amount'] === Cotizacion::monto($esperado->total)
                && $peticion['orderNumber'] === $contratacion->numero_orden
                && $peticion['key'] === 'llave-prueba'
                && $peticion['currency'] === 'USD'
                && $peticion['billToState'] === 'CR-H'
                && $peticion['redirect'] === route('contratar.retorno');
        });
    }

    public function test_el_retorno_se_confirma_consultando_a_tilopay_y_no_por_los_parametros(): void
    {
        $this->configurarTilopay();
        Http::fake([
            'app.tilopay.com/api/v1/login' => Http::response(['access_token' => 'token-prueba']),
            'app.tilopay.com/api/v1/processPayment' => Http::response(['type' => '100', 'url' => 'https://secure.tilopay.com/htmls/prueba.html']),
            'app.tilopay.com/api/v1/consult' => Http::sequence()
                ->push(['type' => '200', 'response' => [['code' => '0', 'response' => 'Declinada', 'amount' => '0.00']]]),
        ]);

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;

        // El navegador dice «aprobada» (code=1), pero Tilopay dice que no: queda rechazada
        $this->get('/contratar/retorno?order=' . $orden . '&code=1&auth=123456')
            ->assertRedirect(route('contratar.resultado', $orden));

        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);
        $this->get(route('contratar.resultado', $orden))->assertOk()->assertSee('El pago no se aprobó');
    }

    public function test_un_pago_aprobado_por_el_monto_correcto_queda_pagado(): void
    {
        $this->configurarTilopay();
        $total = Cotizacion::monto(Cotizacion::calcular('profesional', 'anual', 2)->total);
        Http::fake([
            'app.tilopay.com/api/v1/login' => Http::response(['access_token' => 'token-prueba']),
            'app.tilopay.com/api/v1/processPayment' => Http::response(['type' => '100', 'url' => 'https://secure.tilopay.com/htmls/prueba.html']),
            'app.tilopay.com/api/v1/consult' => Http::response(['type' => '200', 'response' => [[
                'id_tilopay' => 734312, 'code' => '1', 'response' => 'Transacción aprobada', 'auth' => '654321',
                'amount' => $total, 'currency' => 'USD', 'last' => '5221', 'environment' => 'Test',
            ]]]),
        ]);

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/retorno?order=' . $orden);

        $contratacion = Contratacion::sole();
        $this->assertSame(Contratacion::PAGADA, $contratacion->estado);
        $this->assertSame('654321', $contratacion->autorizacion);
        $this->assertSame('5221', $contratacion->ultimos_digitos);
        $this->assertNotNull($contratacion->fecha_pago);

        $this->get(route('contratar.resultado', $orden))->assertOk()
            ->assertSee('Pago recibido')
            ->assertSee('•••• 5221')
            ->assertDontSee('8888 1234');
    }

    public function test_un_monto_aprobado_distinto_no_se_da_por_pagado(): void
    {
        $this->configurarTilopay();
        Http::fake([
            'app.tilopay.com/api/v1/login' => Http::response(['access_token' => 'token-prueba']),
            'app.tilopay.com/api/v1/processPayment' => Http::response(['type' => '100', 'url' => 'https://secure.tilopay.com/htmls/prueba.html']),
            'app.tilopay.com/api/v1/consult' => Http::response(['type' => '200', 'response' => [['code' => '1', 'amount' => '1.00', 'currency' => 'USD', 'auth' => '1']]]),
        ]);

        $this->post('/contratar', $this->datos());
        $this->get('/contratar/retorno?order=' . Contratacion::sole()->numero_orden);

        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);
    }

    public function test_el_resultado_solo_lo_ve_quien_inicio_la_contratacion(): void
    {
        config(['services.tilopay.simular' => true]);

        $this->post('/contratar', $this->datos())->assertRedirect();
        $orden = Contratacion::sole()->numero_orden;

        $this->flushSession();
        $this->get(route('contratar.resultado', $orden))->assertNotFound();
        $this->get(route('contratar.simulador', $orden))->assertNotFound();
        $this->get('/contratar/retorno?order=ARQ-000000-NOEXISTE')->assertNotFound();
    }

    public function test_la_pasarela_simulada_completa_el_flujo_y_nunca_en_produccion(): void
    {
        config(['services.tilopay.simular' => true]);

        $this->post('/contratar', $this->datos())->assertRedirect();
        $orden = Contratacion::sole()->numero_orden;
        $this->get(route('contratar.simulador', $orden))->assertOk()->assertSee('Aprobar el pago');
        $this->get('/contratar/retorno?order=' . $orden . '&code=1')->assertRedirect(route('contratar.resultado', $orden));
        $this->assertSame(Contratacion::PAGADA, Contratacion::sole()->estado);

        $this->app['env'] = 'production';
        $this->assertFalse(\App\Support\Tilopay::simulada());
        $this->app['env'] = 'testing';
    }

    public function test_la_csp_permite_enviar_el_formulario_a_tilopay(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("form-action 'self' https://app.tilopay.com https://secure.tilopay.com", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
    }

    public function test_un_correo_cuyo_dominio_no_recibe_mensajes_no_llega_a_la_pasarela(): void
    {
        config(['services.tilopay.simular' => true]);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'maria@gmial.com']))
            ->assertRedirect('/contratar')
            ->assertSessionHasErrors(['correo' => 'Ese correo no puede recibir mensajes. ¿Quiso escribir maria@gmail.com?']);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'maria@dominio-que-no-existe.cr']))
            ->assertSessionHasErrors(['correo' => 'Ese correo no puede recibir mensajes: revise lo que va después de la @.']);

        $this->assertSame(0, Contratacion::count());
    }

    public function test_al_pagar_el_cliente_recibe_un_comprobante_personalizado(): void
    {
        config(['services.tilopay.simular' => true, 'restaurante.marca.correo' => 'ventas@ejemplo.test']);
        Mail::fake();

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/retorno?order=' . $orden . '&code=1');

        $html = view('correos.contratacion-pagada', [
            'contratacion' => Contratacion::sole(),
            'plan' => config('planes.lista.profesional') + ['nombre' => 'Profesional'],
            'marca' => 'Arqenta System',
            'whatsapp' => '50688887777',
            'correoVentas' => 'ventas@ejemplo.test',
        ])->render();

        $this->assertStringContainsString('¡Gracias, María! Soda La Esquina ya tiene su plan Profesional.', $html);
        $this->assertStringContainsString($orden, $html);
        $this->assertStringContainsString('terminada en 1111', $html);
        $this->assertStringContainsString(Cotizacion::monto((float) Contratacion::sole()->total), $html);
        $this->assertStringContainsString('2 usuarios extra', $html);
    }

    public function test_el_comprobante_va_al_correo_ingresado_y_no_se_envia_si_el_pago_se_rechaza(): void
    {
        config(['services.tilopay.simular' => true]);
        $enviados = [];
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Mail\Events\MessageSending::class, function ($evento) use (&$enviados) {
            $enviados[] = ['para' => array_map(fn ($d) => $d->getAddress(), $evento->message->getTo()), 'asunto' => $evento->message->getSubject()];
        });

        $this->post('/contratar', $this->datos(['correo' => 'Maria@SodaLaEsquina.cr']));
        $this->get('/contratar/retorno?order=' . Contratacion::sole()->numero_orden . '&code=1');

        $cliente = collect($enviados)->first(fn ($e) => $e['para'] === ['maria@sodalaesquina.cr']);
        $this->assertNotNull($cliente, 'El cliente debe recibir el comprobante');
        $this->assertSame('Soda La Esquina: su plan Profesional está activo · Arqenta System', $cliente['asunto']);

        $enviados = [];
        $this->flushSession();
        $this->post('/contratar', $this->datos(['nombre_restaurante' => 'Otro']));
        $otra = Contratacion::where('nombre_restaurante', 'Otro')->sole();
        $this->get('/contratar/retorno?order=' . $otra->numero_orden . '&code=0');
        $this->assertSame([], $enviados);
    }

    public function test_un_correo_parecido_a_uno_comun_se_confirma_una_vez(): void
    {
        config(['services.tilopay.simular' => true]);

        // hotmial.com existe y recibe correo, pero casi siempre es un error de tipeo
        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'maria@hotmial.com']))
            ->assertSessionHasErrors(['correo' => '¿Quiso escribir maria@hotmail.com? Si su correo sí es maria@hotmial.com, presione Pagar de nuevo.']);
        $this->assertSame(0, Contratacion::count());

        $this->post('/contratar', $this->datos(['correo' => 'maria@hotmial.com']))->assertSessionHasNoErrors();
        $this->assertSame('maria@hotmial.com', Contratacion::sole()->correo);
    }

    private function pagarSimulado(): Contratacion
    {
        config(['services.tilopay.simular' => true, 'restaurante.pagina_comercial' => true]);
        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/retorno?order=' . $orden . '&code=1');

        return Contratacion::sole();
    }

    public function test_quien_ya_pago_ve_su_plan_y_los_planes_solo_si_los_pide(): void
    {
        $contratacion = $this->pagarSimulado();

        $respuesta = $this->get(route('contratar.resultado', $contratacion->numero_orden))->assertOk()->assertSee('Ver mi plan');
        $cookie = $respuesta->getCookie(ContratacionController::COOKIE_CLIENTE, false);
        $this->assertNotNull($cookie, 'El dispositivo debe recordar al cliente');
        $this->assertTrue($cookie->isHttpOnly());
        $this->assertNotSame($contratacion->numero_orden, $cookie->getValue(), 'La cookie va cifrada');

        $this->flushSession();
        $this->withCookie(ContratacionController::COOKIE_CLIENTE, $contratacion->numero_orden);

        $this->get('/')->assertRedirect(route('mi-plan'));
        $this->get(route('mi-plan'))->assertOk()
            ->assertSee('Hola, María. Soda La Esquina tiene el plan Profesional.')
            ->assertSee('María Rojas Mora')
            ->assertSee('•••• 1111')
            ->assertSee(route('inicio', ['planes' => 1]), false);

        // Solo si lo pide, ve la página de planes, con el acceso a su plan en el encabezado
        $this->get('/?planes=1')->assertOk()->assertSee('Planes con su')->assertSee(route('mi-plan'), false);
    }

    public function test_una_contratacion_no_pagada_o_una_cookie_inventada_no_reconocen_al_cliente(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $this->withCookie(ContratacionController::COOKIE_CLIENTE, 'ARQ-000000-INVENTAD')->get('/')->assertOk()->assertSee('Planes con su');
        $this->withCookie(ContratacionController::COOKIE_CLIENTE, 'ARQ-000000-INVENTAD')->get(route('mi-plan'))->assertRedirect(route('inicio'));
    }

    public function test_el_enlace_firmado_del_comprobante_reconoce_al_cliente_en_otro_dispositivo(): void
    {
        $contratacion = $this->pagarSimulado();
        $this->flushSession();

        $this->get(route('mi-plan.acceso', $contratacion->numero_orden))->assertForbidden();

        $this->get(ContratacionController::enlaceMiPlan($contratacion))
            ->assertRedirect(route('mi-plan'))
            ->assertCookie(ContratacionController::COOKIE_CLIENTE);
    }

    public function test_el_cliente_puede_pedir_que_el_dispositivo_lo_olvide(): void
    {
        $contratacion = $this->pagarSimulado();

        $this->withCookie(ContratacionController::COOKIE_CLIENTE, $contratacion->numero_orden)
            ->post(route('mi-plan.olvidar'))
            ->assertRedirect(route('inicio'))
            ->assertCookieExpired(ContratacionController::COOKIE_CLIENTE);
    }
}

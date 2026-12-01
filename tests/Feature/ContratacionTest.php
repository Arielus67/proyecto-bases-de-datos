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

/** Ventana de pago: contratación de un plan con tarjeta (ONVO Pay). */
class ContratacionTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        config([
            'services.onvo.secret_key' => null,
            'services.onvo.webhook_secret' => null,
            'services.onvo.simular' => false,
            'services.onvo.url' => 'https://api.onvopay.com/v1',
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

    private function configurarOnvo(): void
    {
        config(['services.onvo.secret_key' => 'onvo_test_secret_key_prueba', 'services.onvo.webhook_secret' => 'whsec_prueba']);
    }

    /** ONVO falso: crea la sesión y responde la consulta con el estado indicado. */
    private function fingirOnvo(array $sesion = [], ?array $intento = null): void
    {
        Http::fake([
            'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'cs_prueba123', 'url' => 'https://checkout.onvopay.com/pay/cs_prueba123', 'status' => 'open', 'paymentStatus' => 'unpaid']),
            'api.onvopay.com/v1/checkout/sessions/cs_prueba123' => Http::response($sesion + ['id' => 'cs_prueba123', 'status' => 'open', 'paymentStatus' => 'unpaid', 'mode' => 'test']),
            'api.onvopay.com/v1/payment-intents/*' => Http::response($intento ?? [], $intento === null ? 404 : 200),
        ]);
    }

    private function totalEnCentavos(): int
    {
        return (int) round(Cotizacion::calcular('profesional', 'anual', 2)->total * 100);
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
        config(['services.onvo.simular' => true]);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'no-es-correo', 'acepto' => null, 'plan' => 'gratis', 'usuarios_extra' => 999]))
            ->assertRedirect('/contratar')
            ->assertSessionHasErrors(['correo', 'acepto', 'plan', 'usuarios_extra']);

        $this->assertSame(0, Contratacion::count());
    }

    public function test_el_monto_lo_calcula_el_servidor_y_onvo_recibe_la_orden(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo();

        // Un total inventado en el formulario se ignora
        $this->post('/contratar', $this->datos(['total' => '1.00']))
            ->assertRedirect('https://checkout.onvopay.com/pay/cs_prueba123');

        $contratacion = Contratacion::sole();
        $esperado = Cotizacion::calcular('profesional', 'anual', 2);
        $this->assertSame(Contratacion::PENDIENTE, $contratacion->estado);
        $this->assertSame('cs_prueba123', $contratacion->sesion_pasarela);
        $this->assertEqualsWithDelta($esperado->total, (float) $contratacion->total, 0.001);

        Http::assertSent(function ($peticion) use ($contratacion) {
            $linea = $peticion['lineItems'][0] ?? [];

            return str_ends_with($peticion->url(), '/checkout/sessions/one-time-link')
                && $peticion->hasHeader('Authorization', 'Bearer onvo_test_secret_key_prueba')
                && $linea['unitAmount'] === $this->totalEnCentavos()
                && $linea['currency'] === 'USD'
                && $linea['quantity'] === 1
                && str_contains($linea['description'], $contratacion->numero_orden)
                && $peticion['customerEmail'] === 'maria@sodalaesquina.cr'
                && $peticion['metadata'] === ['orden' => $contratacion->numero_orden]
                && $peticion['redirectUrl'] === route('contratar.retorno', ['order' => $contratacion->numero_orden])
                && str_contains($peticion['cancelUrl'], 'cancelado=1');
        });
    }

    public function test_si_onvo_falla_no_se_redirige_y_se_avisa(): void
    {
        $this->configurarOnvo();
        Http::fake(['api.onvopay.com/*' => Http::response(['message' => ['unitAmount must be positive']], 400)]);

        $this->from('/contratar')->post('/contratar', $this->datos())
            ->assertRedirect('/contratar')
            ->assertSessionHas('pago_error');
    }

    public function test_el_retorno_se_confirma_consultando_a_onvo_y_no_por_los_parametros(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo(); // La sesión sigue abierta y sin pagar

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;

        // El navegador vuelve con parámetros de «aprobado», pero ONVO dice que no se ha pagado
        $this->get('/contratar/retorno?order=' . $orden . '&code=1&status=succeeded')
            ->assertRedirect(route('contratar.resultado', $orden));
        $this->assertSame(Contratacion::PENDIENTE, Contratacion::sole()->estado);
        $this->get(route('contratar.resultado', $orden))->assertSee('Estamos confirmando su pago');

        // Si canceló en ONVO, queda rechazada
        $this->get('/contratar/retorno?order=' . $orden . '&cancelado=1');
        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);
        $this->get(route('contratar.resultado', $orden))->assertSee('El pago no se aprobó');
    }

    public function test_un_pago_aprobado_por_el_monto_correcto_queda_pagado(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo(
            ['status' => 'complete', 'paymentStatus' => 'paid', 'paymentIntentId' => 'pi_prueba9', 'amountTotal' => $this->totalEnCentavos(), 'currency' => 'USD'],
            ['id' => 'pi_prueba9', 'status' => 'succeeded', 'amount' => $this->totalEnCentavos(), 'currency' => 'USD', 'paymentMethod' => ['card' => ['last4' => '4242', 'brand' => 'visa']]],
        );

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/retorno?order=' . $orden);

        $contratacion = Contratacion::sole();
        $this->assertSame(Contratacion::PAGADA, $contratacion->estado);
        $this->assertSame('pi_prueba9', $contratacion->id_transaccion);
        $this->assertSame('4242', $contratacion->ultimos_digitos);
        $this->assertSame('test', $contratacion->entorno_pasarela);
        $this->assertNotNull($contratacion->fecha_pago);

        $this->get(route('contratar.resultado', $orden))->assertOk()
            ->assertSee('Pago recibido')
            ->assertSee('•••• 4242')
            ->assertDontSee('8888 1234');
    }

    public function test_un_monto_cobrado_distinto_no_se_da_por_pagado(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo(
            ['status' => 'complete', 'paymentStatus' => 'paid', 'paymentIntentId' => 'pi_prueba9', 'amountTotal' => 100, 'currency' => 'USD'],
            ['id' => 'pi_prueba9', 'status' => 'succeeded', 'amount' => 100, 'currency' => 'USD'],
        );

        $this->post('/contratar', $this->datos());
        $this->get('/contratar/retorno?order=' . Contratacion::sole()->numero_orden);

        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);
    }

    private function webhook(array $cuerpo, ?string $secreto = 'whsec_prueba', ?int $tiempo = null): \Illuminate\Testing\TestResponse
    {
        $json = json_encode($cuerpo);
        $tiempo ??= time();
        $firma = 't=' . $tiempo . ',v1=' . hash_hmac('sha256', $tiempo . '.' . $json, (string) $secreto);

        return $this->call('POST', '/contratar/webhook/onvo', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_ONVO_SIGNATURE' => $firma,
        ], $json);
    }

    public function test_el_webhook_firmado_confirma_el_pago_aunque_el_cliente_no_vuelva(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo(
            ['status' => 'complete', 'paymentStatus' => 'paid', 'paymentIntentId' => 'pi_prueba9', 'amountTotal' => $this->totalEnCentavos(), 'currency' => 'USD'],
            ['id' => 'pi_prueba9', 'status' => 'succeeded', 'amount' => $this->totalEnCentavos(), 'currency' => 'USD', 'paymentMethod' => ['card' => ['last4' => '4242']]],
        );
        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;

        $evento = ['id' => 'evt_1', 'object' => 'event', 'type' => 'checkout_session.succeeded', 'data' => ['object' => ['object' => 'checkout_session', 'id' => 'cs_prueba123', 'metadata' => ['orden' => $orden]]]];

        // Firma inválida o vencida: no se toca nada
        $this->webhook($evento, 'whsec_otro')->assertStatus(401);
        $this->webhook($evento, 'whsec_prueba', time() - 600)->assertStatus(401);
        $this->assertSame(Contratacion::PENDIENTE, Contratacion::sole()->estado);

        $this->webhook($evento)->assertOk();
        $this->assertSame(Contratacion::PAGADA, Contratacion::sole()->estado);

        // Llega repetido: no pasa nada más
        $this->webhook($evento)->assertOk();
        $this->assertSame(Contratacion::PAGADA, Contratacion::sole()->estado);
    }

    public function test_si_cancelo_y_despues_pago_en_la_misma_sesion_queda_pagada(): void
    {
        $this->configurarOnvo();
        Http::fake([
            'api.onvopay.com/v1/checkout/sessions/one-time-link' => Http::response(['id' => 'cs_prueba123', 'url' => 'https://checkout.onvopay.com/pay/cs_prueba123']),
            'api.onvopay.com/v1/checkout/sessions/cs_prueba123' => Http::sequence()
                ->push(['id' => 'cs_prueba123', 'status' => 'open', 'paymentStatus' => 'unpaid'])
                ->push(['id' => 'cs_prueba123', 'status' => 'complete', 'paymentStatus' => 'paid', 'paymentIntentId' => 'pi_prueba9', 'amountTotal' => $this->totalEnCentavos(), 'currency' => 'USD']),
            'api.onvopay.com/v1/payment-intents/*' => Http::response(['id' => 'pi_prueba9', 'status' => 'succeeded', 'amount' => $this->totalEnCentavos(), 'currency' => 'USD']),
        ]);
        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/retorno?order=' . $orden . '&cancelado=1');
        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);

        $this->get('/contratar/retorno?order=' . $orden);
        $this->assertSame(Contratacion::PAGADA, Contratacion::sole()->estado);
    }

    public function test_el_resultado_solo_lo_ve_quien_inicio_la_contratacion(): void
    {
        config(['services.onvo.simular' => true]);

        $this->post('/contratar', $this->datos())->assertRedirect();
        $orden = Contratacion::sole()->numero_orden;

        $this->flushSession();
        $this->get(route('contratar.resultado', $orden))->assertNotFound();
        $this->get(route('contratar.simulador', $orden))->assertNotFound();
        $this->get('/contratar/retorno?order=ARQ-000000-NOEXISTE')->assertNotFound();
    }

    public function test_la_pasarela_simulada_completa_el_flujo_y_nunca_en_produccion(): void
    {
        config(['services.onvo.simular' => true]);

        $this->post('/contratar', $this->datos())->assertRedirect();
        $orden = Contratacion::sole()->numero_orden;
        $this->get(route('contratar.simulador', $orden))->assertOk()->assertSee('Aprobar el pago');
        $this->get('/contratar/retorno?order=' . $orden . '&code=1')->assertRedirect(route('contratar.resultado', $orden));
        $this->assertSame(Contratacion::PAGADA, Contratacion::sole()->estado);

        $this->app['env'] = 'production';
        $this->assertFalse(\App\Support\Onvo::simulada());
        $this->app['env'] = 'testing';
    }

    public function test_la_csp_permite_ir_al_formulario_de_onvo(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("form-action 'self' https://*.onvopay.com", $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);
    }

    public function test_un_correo_cuyo_dominio_no_recibe_mensajes_no_llega_a_la_pasarela(): void
    {
        config(['services.onvo.simular' => true]);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'maria@gmial.com']))
            ->assertRedirect('/contratar')
            ->assertSessionHasErrors(['correo' => 'Ese correo no puede recibir mensajes. ¿Quiso escribir maria@gmail.com?']);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'maria@dominio-que-no-existe.cr']))
            ->assertSessionHasErrors(['correo' => 'Ese correo no puede recibir mensajes: revise lo que va después de la @.']);

        $this->assertSame(0, Contratacion::count());
    }

    public function test_al_pagar_el_cliente_recibe_un_comprobante_personalizado(): void
    {
        config(['services.onvo.simular' => true, 'restaurante.marca.correo' => 'ventas@ejemplo.test']);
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
        config(['services.onvo.simular' => true]);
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
        config(['services.onvo.simular' => true]);

        // hotmial.com existe y recibe correo, pero casi siempre es un error de tipeo
        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'maria@hotmial.com']))
            ->assertSessionHasErrors(['correo' => '¿Quiso escribir maria@hotmail.com? Si su correo sí es maria@hotmial.com, presione Pagar de nuevo.']);
        $this->assertSame(0, Contratacion::count());

        $this->post('/contratar', $this->datos(['correo' => 'maria@hotmial.com']))->assertSessionHasNoErrors();
        $this->assertSame('maria@hotmial.com', Contratacion::sole()->correo);
    }

    private function pagarSimulado(): Contratacion
    {
        config(['services.onvo.simular' => true, 'restaurante.pagina_comercial' => true]);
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

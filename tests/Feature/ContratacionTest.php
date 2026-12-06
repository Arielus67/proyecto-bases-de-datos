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
            // Explícito: el .env de desarrollo puede tener ONVO_ACTIVO=false
            'services.onvo.activo' => true,
            'services.onvo.secret_key' => null,
            'services.onvo.public_key' => null,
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
        config(['services.onvo.secret_key' => 'onvo_test_secret_key_prueba', 'services.onvo.public_key' => 'onvo_test_publishable_key_prueba', 'services.onvo.webhook_secret' => 'whsec_prueba']);
    }

    /** ONVO falso: crea el cobro y responde su consulta con el estado indicado. */
    private function fingirOnvo(array $intento = []): void
    {
        Http::fake([
            'api.onvopay.com/v1/payment-intents/pi_prueba9' => Http::response($intento + ['id' => 'pi_prueba9', 'status' => 'requires_payment_method', 'mode' => 'test']),
            'api.onvopay.com/v1/payment-intents' => Http::response(['id' => 'pi_prueba9', 'status' => 'requires_payment_method'], 201),
        ]);
    }

    private function cobrado(int $centavos, string $last4 = '4242'): array
    {
        return ['status' => 'succeeded', 'amount' => $centavos, 'currency' => 'CRC', 'paymentMethod' => ['card' => ['last4' => $last4, 'brand' => 'visa']]];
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
        config(['services.onvo.simular' => true]);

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

    public function test_con_onvo_apagado_se_contrata_por_whatsapp_con_el_plan_elegido(): void
    {
        // Aunque haya llaves (y simulación), ONVO_ACTIVO=false quita el pago con tarjeta
        $this->configurarOnvo();
        config(['services.onvo.activo' => false, 'services.onvo.simular' => true, 'restaurante.marca.whatsapp' => '50686913917', 'restaurante.marca.correo' => 'ventas@arqenta.test']);

        $mensaje = implode("\n", [
            '¡Hola, equipo de ' . (config('restaurante.marca.nombre') ?: 'Arqenta System') . '! 👋',
            'Quiero contratar el sistema para mi restaurante.',
            '',
            '*Plan:* ' . config('planes.lista.profesional.nombre'),
            '*Pago:* anual (12 meses)',
            '*Usuarios extra:* 2',
            '*Total:* ' . \App\Support\Formato::monto(Cotizacion::calcular('profesional', 'anual', 2)->total) . ' CRC (IVA incluido)',
            '',
            '*Mi restaurante:* ',
            '*Mi nombre:* ',
        ]);

        $this->get('/contratar?plan=profesional&periodo=anual&extra=2')
            ->assertOk()
            ->assertSee('Contrate con nuestro equipo')
            ->assertSee('https://wa.me/50686913917?text=' . rawurlencode($mensaje), false)
            ->assertSee('&amp;body=' . rawurlencode(str_replace('*', '', $mensaje)), false)
            ->assertDontSee('Datos del restaurante')
            ->assertDontSee('con tarjeta</span>', false)
            ->assertDontSee('sdk.onvopay.com', false);

        // Sin usuarios extra, el mensaje no los menciona
        $this->get('/contratar?plan=esencial&periodo=mensual&extra=0')
            ->assertOk()
            ->assertSee(rawurlencode('*Plan:* ' . config('planes.lista.esencial.nombre') . "\n*Pago:* mensual"), false)
            ->assertDontSee(rawurlencode('Usuarios extra'), false);

        // La página de planes y las condiciones no prometen el pago con tarjeta
        $this->get('/')->assertOk()->assertDontSee('formulario seguro de ONVO')->assertDontSee('Pagar con tarjeta');
        $this->get('/condiciones-de-contratacion')->assertOk()->assertDontSee('por medio de ONVO Pay')->assertSee('por WhatsApp o correo');

        // Un envío directo del formulario no guarda nada ni llama a ONVO
        Http::fake();
        $this->from('/contratar')->post('/contratar', $this->datos())->assertRedirect('/contratar')->assertSessionHas('pago_error');
        $this->assertSame(0, Contratacion::count());
        Http::assertNothingSent();
    }

    public function test_valida_los_datos_y_los_terminos(): void
    {
        config(['services.onvo.simular' => true]);

        $this->from('/contratar')->post('/contratar', $this->datos(['correo' => 'no-es-correo', 'acepto' => null, 'plan' => 'gratis', 'usuarios_extra' => 999]))
            ->assertRedirect('/contratar')
            ->assertSessionHasErrors(['correo', 'acepto', 'plan', 'usuarios_extra']);

        $this->assertSame(0, Contratacion::count());
    }

    public function test_se_contrata_desde_otro_pais_con_su_departamento(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo();

        $this->post('/contratar', $this->datos(['pais' => 'GT', 'provincia' => 'GT-01']))->assertRedirect();

        $contratacion = Contratacion::sole();
        $this->assertSame('GT', $contratacion->pais);
        $this->assertSame('GT-01', $contratacion->provincia);
    }

    public function test_la_provincia_debe_ser_del_pais_elegido(): void
    {
        $this->configurarOnvo();

        $this->from('/contratar')->post('/contratar', $this->datos(['pais' => 'PA', 'provincia' => 'CR-H']))
            ->assertRedirect('/contratar')
            ->assertSessionHasErrors(['provincia' => 'Elija una provincia o departamento de Panamá.']);
        $this->from('/contratar')->post('/contratar', $this->datos(['pais' => 'MX', 'provincia' => 'CR-H']))
            ->assertSessionHasErrors('pais');
        $this->assertSame(0, Contratacion::count());
    }

    public function test_el_formulario_ofrece_los_seis_paises_con_sus_divisiones(): void
    {
        $this->configurarOnvo();

        $this->get('/contratar')->assertOk()
            ->assertSee('name="pais"', false)
            ->assertSee('<option value="CR" selected>Costa Rica</option>', false)
            ->assertSee('data-pais="GT" data-division="Departamento"', false)
            ->assertSee('<option value="PA-10" >Panamá Oeste</option>', false)
            ->assertSee('Francisco Morazán');
    }

    public function test_el_monto_lo_calcula_el_servidor_y_se_muestra_el_formulario_de_onvo(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo();

        // Un total inventado en el formulario se ignora
        $respuesta = $this->post('/contratar', $this->datos(['total' => '1.00']));
        $contratacion = Contratacion::sole();
        $respuesta->assertRedirect(route('contratar.pagar', $contratacion->numero_orden));

        $esperado = Cotizacion::calcular('profesional', 'anual', 2);
        $this->assertSame(Contratacion::PENDIENTE, $contratacion->estado);
        $this->assertSame('pi_prueba9', $contratacion->sesion_pasarela);
        $this->assertEqualsWithDelta($esperado->total, (float) $contratacion->total, 0.001);

        Http::assertSent(fn ($peticion) => $peticion->method() === 'POST'
            && str_ends_with($peticion->url(), '/v1/payment-intents')
            && $peticion->hasHeader('Authorization', 'Bearer onvo_test_secret_key_prueba')
            && $peticion['amount'] === $this->totalEnCentavos()
            && $peticion['currency'] === 'CRC'
            && str_contains($peticion['description'], $contratacion->numero_orden)
            && $peticion['metadata'] === ['orden' => $contratacion->numero_orden]);

        $pagina = $this->get(route('contratar.pagar', $contratacion->numero_orden))->assertOk()
            ->assertSee('https://sdk.onvopay.com/sdk.js', false)
            ->assertSee('js/paginas/onvo-pago.js', false)
            ->assertSee('data-llave="onvo_test_publishable_key_prueba"', false)
            ->assertSee('data-intento="pi_prueba9"', false)
            ->assertSee('Modo de prueba de ONVO')
            ->assertDontSee('onvo_test_secret_key_prueba');

        // Solo esta página permite el script y el iframe de ONVO; los scripts siguen estrictos
        $csp = $pagina->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self' https://sdk.onvopay.com;", $csp);
        $this->assertStringContainsString('frame-src https://sdk.onvopay.com', $csp);
        $this->assertStringNotContainsString("'unsafe-eval'", $csp);
        $this->assertStringContainsString("frame-src 'none'", $this->get('/contratar')->headers->get('Content-Security-Policy'));
    }

    public function test_si_onvo_falla_no_se_sigue_y_se_avisa(): void
    {
        $this->configurarOnvo();
        Http::fake(['api.onvopay.com/*' => Http::response(['message' => ['amount must be positive']], 400)]);

        $this->from('/contratar')->post('/contratar', $this->datos())
            ->assertRedirect('/contratar')
            ->assertSessionHas('pago_error');
    }

    public function test_el_retorno_se_confirma_consultando_a_onvo_y_no_por_los_parametros(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo(); // El cobro sigue sin pagar

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;

        // El navegador vuelve diciendo «aprobado», pero ONVO dice que no se ha cobrado
        $this->get('/contratar/retorno?order=' . $orden . '&status=succeeded')
            ->assertRedirect(route('contratar.resultado', $orden));
        $this->assertSame(Contratacion::PENDIENTE, Contratacion::sole()->estado);
        $this->get(route('contratar.resultado', $orden))->assertSee('Estamos confirmando su pago');
    }

    public function test_un_cobro_cancelado_en_onvo_queda_rechazado(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo(['status' => 'canceled']);

        $this->post('/contratar', $this->datos());
        $orden = Contratacion::sole()->numero_orden;
        $this->get('/contratar/retorno?order=' . $orden);

        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);
        $this->get(route('contratar.resultado', $orden))->assertSee('El pago no se aprobó');
    }

    public function test_un_pago_aprobado_por_el_monto_correcto_queda_pagado(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo($this->cobrado($this->totalEnCentavos()));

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

        // Ya pagada, la página de pago lleva al resultado
        $this->get(route('contratar.pagar', $orden))->assertRedirect(route('contratar.resultado', $orden));
    }

    public function test_un_monto_cobrado_distinto_no_se_da_por_pagado(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo($this->cobrado(100));

        $this->post('/contratar', $this->datos());
        $this->get('/contratar/retorno?order=' . Contratacion::sole()->numero_orden);

        $this->assertSame(Contratacion::RECHAZADA, Contratacion::sole()->estado);
    }

    /** Auditoría AUD-10: si ONVO no informa el monto o la moneda, no se da por pagado. */
    public function test_un_cobro_sin_monto_o_sin_moneda_no_se_da_por_pagado(): void
    {
        foreach (['amount', 'currency'] as $falta) {
            Contratacion::query()->delete();
            $respuesta = $this->cobrado($this->totalEnCentavos());
            unset($respuesta[$falta]);

            $this->configurarOnvo();
            $this->fingirOnvo($respuesta);
            $this->flushSession();

            $this->post('/contratar', $this->datos());
            $this->get('/contratar/retorno?order=' . Contratacion::sole()->numero_orden);

            $this->assertNotSame(Contratacion::PAGADA, Contratacion::sole()->estado, "sin {$falta}");
        }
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
        $this->fingirOnvo($this->cobrado($this->totalEnCentavos()));
        $this->post('/contratar', $this->datos());

        $evento = ['id' => 'evt_1', 'object' => 'event', 'type' => 'payment_intent.succeeded', 'data' => ['object' => ['object' => 'payment_intent', 'id' => 'pi_prueba9', 'status' => 'succeeded']]];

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

    public function test_fuera_de_la_pagina_de_pago_la_csp_sigue_estricta(): void
    {
        config(['restaurante.pagina_comercial' => true]);

        $csp = $this->get('/')->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self';", $csp);
        $this->assertStringContainsString("style-src 'self';", $csp);
        $this->assertStringContainsString("form-action 'self';", $csp);
        $this->assertStringNotContainsString('onvopay', $csp);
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
        $this->assertStringContainsString(e(\App\Support\Formato::monto(Contratacion::sole()->total, 'CRC')), $html);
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

    public function test_llaves_de_modos_distintos_no_habilitan_el_pago(): void
    {
        config(['services.onvo.secret_key' => 'onvo_live_secret_key_prueba', 'services.onvo.public_key' => 'onvo_test_publishable_key_prueba']);

        $this->assertFalse(\App\Support\Onvo::configurado());
        $this->assertFalse(\App\Support\Onvo::disponible());
        $this->post('/contratar', $this->datos())->assertSessionHas('pago_error');
        $this->assertSame(0, Contratacion::count());

        config(['services.onvo.public_key' => 'onvo_live_publishable_key_prueba']);
        $this->assertTrue(\App\Support\Onvo::enVivo());
    }

    public function test_en_vivo_no_se_muestra_el_aviso_de_modo_de_prueba(): void
    {
        config(['services.onvo.secret_key' => 'onvo_live_secret_key_prueba', 'services.onvo.public_key' => 'onvo_live_publishable_key_prueba']);
        $this->fingirOnvo();

        $this->post('/contratar', $this->datos());
        $this->get(route('contratar.pagar', Contratacion::sole()->numero_orden))->assertOk()
            ->assertSee('data-llave="onvo_live_publishable_key_prueba"', false)
            ->assertDontSee('Modo de prueba de ONVO')
            ->assertDontSee('4242 4242');
    }

    public function test_la_conciliacion_confirma_un_pago_cuyo_aviso_no_llego(): void
    {
        $this->configurarOnvo();
        $this->fingirOnvo($this->cobrado($this->totalEnCentavos()));
        Mail::fake();

        $this->post('/contratar', $this->datos());
        $reciente = Contratacion::sole();

        // Recién creada: se le da tiempo al cliente para terminar
        $this->artisan('onvo:conciliar')->assertSuccessful();
        $this->assertSame(Contratacion::PENDIENTE, $reciente->refresh()->estado);

        Contratacion::whereKey($reciente->getKey())->update(['fecha_creacion' => now()->subMinutes(10)]);
        $this->artisan('onvo:conciliar')->expectsOutputToContain($reciente->numero_orden . ': PAGADA')->assertSuccessful();
        $this->assertSame(Contratacion::PAGADA, $reciente->refresh()->estado);
    }

    public function test_verificar_avisa_lo_que_falta_para_cobrar(): void
    {
        // Http::fake acumula reglas: un interruptor decide si ONVO acepta la llave
        $llaveValida = true;
        Http::fake(function () use (&$llaveValida) {
            return $llaveValida
                ? Http::response(['message' => 'not found'], 404)
                : Http::response(['message' => 'Unauthorized'], 401);
        });

        config(['services.onvo.secret_key' => 'onvo_live_secret_key_prueba', 'services.onvo.public_key' => 'onvo_test_publishable_key_prueba']);
        $this->artisan('onvo:verificar')->expectsOutputToContain('Una llave es de pruebas y la otra en vivo')->assertFailed();

        config([
            'services.onvo.public_key' => 'onvo_live_publishable_key_prueba', 'services.onvo.webhook_secret' => 'whsec_prueba',
            'app.debug' => false, 'app.url' => 'https://restaurante.example', 'mail.default' => 'smtp',
        ]);
        $this->artisan('onvo:verificar')
            ->expectsOutputToContain('ONVO aceptó la llave secreta')
            ->expectsOutputToContain('Listo para cobrar de verdad')
            ->assertSuccessful();

        $llaveValida = false;
        $this->artisan('onvo:verificar')->expectsOutputToContain('ONVO rechazó la llave secreta')->assertFailed();
    }

    public function test_las_condiciones_de_contratacion_dicen_quien_vende_y_que_no_hay_cobro_automatico(): void
    {
        config(['restaurante.marca.razon_social' => 'Arqenta Sociedad Anónima', 'restaurante.marca.cedula' => '3-101-000000']);

        $this->get(route('legal.contratacion'))->assertOk()
            ->assertSee('Arqenta Sociedad Anónima')
            ->assertSee('3-101-000000')
            ->assertSee('No hay cobros automáticos')
            ->assertSee('ocho días hábiles');

        $this->get('/contratar')->assertOk()->assertSee(route('legal.contratacion'), false);
    }
}

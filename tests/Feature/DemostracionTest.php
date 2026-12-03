<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Formulario «Pedir una demostración» de la página comercial. */
class DemostracionTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'restaurante.pagina_comercial' => true,
            'restaurante.marca.correo' => 'ventas@prueba.test',
            'restaurante.marca.whatsapp' => '50688889999',
            'mail.default' => 'array',
        ]);
    }

    private function datos(array $cambios = []): array
    {
        return array_merge([
            'nombre' => 'María Solano',
            'restaurante' => 'Soda La Esquina',
            'negocio' => 'Soda',
            'provincia' => 'Heredia',
            'telefono' => '8888 7777',
            'correo' => 'maria@soda.test',
            'horario' => 'Tarde',
            'mensaje' => 'Tenemos 8 mesas',
            'acepta' => '1',
        ], $cambios);
    }

    /** @return list<\Symfony\Component\Mailer\SentMessage> */
    private function correos(): array
    {
        return iterator_to_array(Mail::mailer('array')->getSymfonyTransport()->messages());
    }

    public function test_la_solicitud_llega_a_ventas_y_se_confirma(): void
    {
        $this->post(route('demostracion.enviar'), $this->datos())->assertRedirect(route('demostracion'));

        $correos = $this->correos();
        $this->assertCount(1, $correos);
        $mensaje = $correos[0]->getOriginalMessage();
        $this->assertSame('ventas@prueba.test', $mensaje->getTo()[0]->getAddress());
        $this->assertSame('maria@soda.test', $mensaje->getReplyTo()[0]->getAddress());
        $this->assertStringContainsString('Soda La Esquina', $mensaje->getSubject());
        $this->assertStringContainsString('Teléfono: 8888 7777', $mensaje->getTextBody());

        $this->followingRedirects()->post(route('demostracion.enviar'), $this->datos())
            ->assertSee('¡Recibimos su solicitud!')
            ->assertSee('data-evento-al-cargar="solicitud_demostracion"', false);
    }

    public function test_valida_los_datos_con_mensajes_claros(): void
    {
        $this->from(route('demostracion'))
            ->post(route('demostracion.enviar'), $this->datos(['nombre' => '', 'telefono' => 'abc', 'provincia' => 'Panamá', 'acepta' => null]))
            ->assertRedirect(route('demostracion'))
            ->assertSessionHasErrors([
                'nombre' => 'Escriba su nombre.',
                'telefono' => 'Escriba el teléfono solo con números (por ejemplo 8888 8888).',
                'provincia' => 'Elija su provincia de la lista.',
                'acepta' => 'Necesitamos su permiso para usar estos datos y contactarle.',
            ]);

        $this->assertCount(0, $this->correos());
    }

    public function test_los_robots_que_llenan_el_campo_trampa_no_envian_nada(): void
    {
        $this->post(route('demostracion.enviar'), $this->datos(['sitio_web' => 'https://spam.test']))
            ->assertRedirect(route('demostracion'))
            ->assertSessionHas('demostracion_enviada');

        $this->assertCount(0, $this->correos());
    }

    public function test_si_el_correo_falla_ofrece_whatsapp_con_los_datos(): void
    {
        config(['restaurante.marca.correo' => null]);

        $this->from(route('demostracion'))
            ->post(route('demostracion.enviar'), $this->datos())
            ->assertRedirect(route('demostracion'))
            ->assertSessionHasInput('restaurante', 'Soda La Esquina');

        $html = $this->get(route('demostracion'))->assertOk()->assertSee('No pudimos enviar su solicitud')->getContent();
        $this->assertStringContainsString('https://wa.me/50688889999?text=', $html);
        $this->assertStringContainsString(rawurlencode('Soda La Esquina'), $html);
    }

    public function test_el_formulario_tiene_etiquetas_y_permiso_de_privacidad(): void
    {
        $html = $this->get(route('demostracion'))->assertOk()
            ->assertSee('href="' . route('legal.sitio') . '"', false)
            ->getContent();

        foreach (['demo-nombre', 'demo-restaurante', 'demo-negocio', 'demo-provincia', 'demo-telefono', 'demo-correo', 'demo-acepta'] as $id) {
            $this->assertStringContainsString('<label for="' . $id . '"', $html);
        }
        foreach (['San José', 'Alajuela', 'Cartago', 'Heredia', 'Guanacaste', 'Puntarenas', 'Limón'] as $provincia) {
            $this->assertStringContainsString('<option value="' . $provincia . '"', $html);
        }
    }

    public function test_limita_los_envios_seguidos(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('demostracion.enviar'), $this->datos())->assertRedirect();
        }

        $this->post(route('demostracion.enviar'), $this->datos())->assertStatus(429);
    }
}

<?php

namespace Tests\Feature;

use App\Http\Controllers\PaginaInicialController;
use App\Models\Empleado;
use App\Support\Empresa;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Página comercial «/» con los planes de suscripción. */
class PaginaInicialTest extends TestCase
{
    use EsquemaSqlite;

    protected function setUp(): void
    {
        parent::setUp();

        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        Empresa::olvidar();
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    public function test_un_visitante_ve_los_tres_planes_con_precio_mensual_y_anual(): void
    {
        // El correo de contacto sale de la configuración, no del .env de quien corre las pruebas
        config(['restaurante.pagina_comercial' => true, 'restaurante.marca.correo' => 'arqentasystem@gmail.com']);

        $respuesta = $this->get('/')->assertOk();

        foreach (config('planes.lista') as $plan) {
            $respuesta->assertSee($plan['nombre']);
            $respuesta->assertSee('₡' . \App\Support\Formato::cifra($plan['mensual']));
        }
        $respuesta->assertSee('Mensual')->assertSee('Anual')
            ->assertSee('Meseros')->assertSee('Cajeros')->assertSee('Cocina')
            ->assertSee('Usuario extra, cualquier rol')
            ->assertSee(route('login'), false)
            ->assertSee('img/marca/arqenta-system-logo.svg', false)
            ->assertSee('mailto:arqentasystem@gmail.com', false);
    }

    public function test_el_plan_anual_siempre_es_mas_barato_y_los_planes_crecen_en_usuarios(): void
    {
        $planes = array_values(PaginaInicialController::planes());

        $this->assertCount(3, $planes);
        foreach ($planes as $i => $plan) {
            $this->assertGreaterThan(0, $plan['ahorro_anual'], "{$plan['nombre']}: el plan anual debe ahorrar");
            $this->assertLessThan($plan['mensual'], $plan['anual_por_mes']);
            $this->assertSame(['administrador', 'mesero', 'cajero', 'cocina'], array_keys($plan['usuarios']));

            if ($i > 0) {
                $anterior = $planes[$i - 1];
                $this->assertGreaterThan($anterior['mensual'], $plan['mensual']);
                $this->assertGreaterThan($anterior['total_usuarios'], $plan['total_usuarios']);
                $this->assertLessThanOrEqual($anterior['usuario_extra'], $plan['usuario_extra']);
                // Por usuario, cada plan superior sale más barato
                $this->assertLessThan($anterior['mensual'] / $anterior['total_usuarios'], $plan['mensual'] / $plan['total_usuarios']);
            }
        }
        $this->assertSame(1, collect($planes)->where('destacado', true)->count(), 'Debe haber exactamente un plan recomendado');
    }

    public function test_la_tabla_comparativa_tiene_un_valor_por_plan(): void
    {
        foreach (config('planes.comparacion') as $fila) {
            $this->assertCount(4, $fila, "Fila «{$fila[0]}» incompleta");
        }
    }

    public function test_con_sesion_lleva_al_modulo_del_empleado(): void
    {
        $id = $this->crearEmpleado('Administrador', 'admin-inicio@prueba.test');

        $this->actingAs(Empleado::find($id))->get('/')->assertRedirect();
    }

    public function test_si_la_pagina_comercial_esta_apagada_lleva_al_inicio_de_sesion(): void
    {
        config(['restaurante.pagina_comercial' => false]);

        $this->get('/')->assertRedirect(route('login'));
    }

    public function test_los_botones_de_contratar_abren_la_ventana_de_pago_y_tienen_respaldo_sin_javascript(): void
    {
        // Con el pago con tarjeta disponible (sin depender de las llaves del .env de desarrollo)
        config([
            'restaurante.pagina_comercial' => true,
            'services.onvo.activo' => true,
            'services.onvo.secret_key' => 'onvo_test_secret_key_prueba',
            'services.onvo.public_key' => 'onvo_test_publishable_key_prueba',
        ]);

        $this->get('/')->assertOk()
            ->assertSee('<dialog class="dialogo-pago"', false)
            ->assertSee('action="' . route('contratar.crear') . '"', false)
            ->assertSee('data-abrir-pago data-plan="profesional" data-periodo="anual"', false)
            ->assertSee(e(route('contratar.formulario', ['plan' => 'profesional', 'periodo' => 'anual', 'extra' => 0])), false)
            ->assertSee('Pago seguro con ONVO');
    }

    public function test_la_pagina_ofrece_whatsapp_el_armador_de_equipo_y_pantallas_completas(): void
    {
        config(['restaurante.pagina_comercial' => true, 'restaurante.marca.whatsapp' => '50688887777']);

        $respuesta = $this->get('/')->assertOk()
            ->assertSee('https://wa.me/50688887777?text=', false)
            ->assertSee('¿Qué plan le alcanza?')
            ->assertSee('data-planes=', false)
            ->assertSee('Precios en colones');

        foreach (['salon', 'caja', 'menu', 'inventario', 'reportes'] as $pantalla) {
            $respuesta->assertSee('img/sistema/' . $pantalla . '.jpg', false);
            $this->assertFileExists(public_path('img/sistema/' . $pantalla . '.jpg'));
        }

        // Funciones por puesto, factura electrónica, acompañamiento y contacto rápido por WhatsApp
        $respuesta->assertSee('Lo que hace cada quien')
            ->assertSee('Factura electrónica de Hacienda: en certificación')
            ->assertSee('Le ayudamos a arrancar')
            ->assertSee('¿Emite factura electrónica?')
            ->assertSee('data-contacto-rapido data-numero="50688887777"', false)
            ->assertSee('class="contenedor pie__rejilla pie__rejilla--cinco"', false);

        config(['restaurante.marca.whatsapp' => '']);
        $this->get('/')->assertOk()
            ->assertDontSee('wa.me', false)
            ->assertDontSee('data-contacto-rapido', false);
    }
}

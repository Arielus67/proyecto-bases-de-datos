<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

class ClientesCajaTest extends TestCase
{
    use EsquemaSqlite;

    private int $cajero;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararBaseDeDatos();
        $this->sembrarDatosBase();
        Cache::flush();

        $this->cajero = $this->crearEmpleado('Cajero', 'cajero@prueba.test');
        DB::table('CLIENTE')->insert([
            ['cedula' => '112340567', 'nombre' => 'Ana', 'apellido' => 'Mora Solís', 'correo' => 'ana.mora@example.com'],
            ['cedula' => '205550111', 'nombre' => 'Luis', 'apellido' => 'Vargas', 'correo' => null],
        ]);
    }

    protected function tearDown(): void
    {
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    public function test_la_caja_muestra_el_buscador_de_clientes(): void
    {
        $this->iniciarSesionComo($this->cajero)->get(route('caja.index'))
            ->assertOk()
            ->assertSee('data-cliente-caja', false)
            ->assertSee('id="cobro-cliente"', false)
            // La plantilla operativa no tiene <meta name="csrf-token">: el componente lleva el token
            // (las pruebas no verifican CSRF, así que sin esto el alta fallaría solo en el navegador)
            ->assertSee('data-csrf="' . csrf_token() . '"', false)
            ->assertDontSee('Ana Mora');
    }

    public function test_busca_clientes_por_nombre_sin_mostrar_el_correo_completo(): void
    {
        $this->iniciarSesionComo($this->cajero)
            ->getJson(route('caja.clientes.buscar', ['q' => 'mora']))
            ->assertOk()
            ->assertExactJson(['resultados' => [['id' => 1, 'nombre' => 'Ana Mora Solís', 'cedula' => null, 'correo' => 'an•••@example.com']]]);

        $this->getJson(route('caja.clientes.buscar', ['q' => 'xx']))->assertUnprocessable();
    }

    public function test_un_mesero_no_usa_la_busqueda_de_la_caja(): void
    {
        $mesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');

        $this->iniciarSesionComo($mesero)->getJson(route('caja.clientes.buscar', ['q' => 'mora']))->assertForbidden();
    }

    public function test_consulta_la_cedula_en_el_padron_y_separa_nombre_y_apellidos(): void
    {
        Http::fake(['apis.gometa.org/*' => Http::response(['resultcount' => 1, 'results' => [
            ['cedula' => '114350123', 'firstname' => 'MARÍA JOSÉ', 'lastname' => 'RODRÍGUEZ ARAYA', 'fullname' => 'MARÍA JOSÉ RODRÍGUEZ ARAYA'],
        ]])]);

        $this->iniciarSesionComo($this->cajero)
            ->getJson(route('caja.clientes.padron', '1-1435-0123'))
            ->assertOk()
            ->assertJsonPath('padron.cedula', '114350123')
            ->assertJsonPath('padron.nombre', 'María José')
            ->assertJsonPath('padron.apellido', 'Rodríguez Araya')
            ->assertJsonPath('padron.tipo', 'FISICA');

        // Segunda consulta: de la caché, sin volver a llamar
        $this->getJson(route('caja.clientes.padron', '114350123'))->assertOk();
        Http::assertSentCount(1);
    }

    public function test_si_gometa_falla_consulta_a_hacienda(): void
    {
        Http::fake([
            'apis.gometa.org/*' => Http::response('', 500),
            'api.hacienda.go.cr/*' => Http::response(['nombre' => 'RESTAURANTE LA CUCHARA SOCIEDAD ANONIMA', 'tipoIdentificacion' => '02']),
        ]);

        $this->iniciarSesionComo($this->cajero)
            ->getJson(route('caja.clientes.padron', '3101123456'))
            ->assertOk()
            ->assertJsonPath('padron.nombre', 'RESTAURANTE LA CUCHARA SOCIEDAD')
            ->assertJsonPath('padron.apellido', 'ANONIMA')
            ->assertJsonPath('padron.tipo', 'JURIDICA')
            ->assertJsonPath('padron.fuente', 'Hacienda (contribuyentes)');
    }

    public function test_cedula_inexistente_o_mal_escrita(): void
    {
        Http::fake([
            'apis.gometa.org/*' => Http::response(['resultcount' => 0, 'results' => []]),
            'api.hacienda.go.cr/*' => Http::response(['code' => 404], 404),
        ]);

        $this->iniciarSesionComo($this->cajero);
        $this->getJson(route('caja.clientes.padron', '100000001'))->assertNotFound()->assertJsonPath('error', 'La cédula no aparece en el padrón. Revise el número o escriba el nombre a mano.');
        $this->getJson(route('caja.clientes.padron', '12345'))->assertUnprocessable();
    }

    public function test_sin_conexion_al_padron_se_escribe_a_mano(): void
    {
        Http::fake(fn () => throw new \Illuminate\Http\Client\ConnectionException('sin red'));

        $this->iniciarSesionComo($this->cajero)
            ->getJson(route('caja.clientes.padron', '114350123'))
            ->assertStatus(503)
            ->assertJsonPath('error', 'No se pudo consultar el padrón en este momento. Escriba el nombre a mano.');
    }

    public function test_registra_un_cliente_desde_la_caja(): void
    {
        $this->iniciarSesionComo($this->cajero)
            ->postJson(route('caja.clientes.store'), [
                'cedula' => '1-1435-0123', 'nombre' => 'María José', 'apellido' => 'Rodríguez Araya',
                'correo' => 'maria@example.com', 'acepta_privacidad' => true,
            ])
            ->assertCreated()
            ->assertJsonPath('cliente.nombre', 'María José Rodríguez Araya')
            ->assertJsonPath('cliente.cedula', '•••0123')
            ->assertJsonPath('cliente.correo', 'ma•••@example.com');

        $this->assertDatabaseHas('CLIENTE', ['cedula' => '114350123', 'correo' => 'maria@example.com']);

        $this->postJson(route('caja.clientes.store'), ['cedula' => '12', 'nombre' => 'X', 'apellido' => 'Y'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('cedula');
    }
}

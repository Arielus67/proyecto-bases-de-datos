<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Support\ArchivoEntorno;
use App\Support\CifradoArchivo;
use App\Support\Empresa;
use App\Support\Formato;
use App\Support\Restauracion;
use App\Support\Ubicaciones;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Tests\Concerns\EsquemaSqlite;
use Tests\TestCase;

/** Correcciones de la auditoría comercial (docs/audit). */
class CorreccionesAuditoriaTest extends TestCase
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
        Restauracion::terminar();
        $this->eliminarBaseDeDatos();

        parent::tearDown();
    }

    public function test_las_respuestas_llevan_cabeceras_de_seguridad(): void
    {
        $respuesta = $this->get(route('login'))->assertOk();

        $respuesta->assertHeader('X-Frame-Options', 'DENY');
        $respuesta->assertHeader('X-Content-Type-Options', 'nosniff');
        $respuesta->assertHeader('Referrer-Policy', 'same-origin');
        $this->assertStringContainsString("frame-ancestors 'none'", $respuesta->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("default-src 'self'", $respuesta->headers->get('Content-Security-Policy'));
    }

    public function test_el_login_no_depende_de_cdn_ni_muestra_contenido_simulado(): void
    {
        $html = $this->get(route('login'))->assertOk()->getContent();

        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('cdn.jsdelivr.net', $html);
        $this->assertStringNotContainsString('foto__estado', $html);
        $this->assertStringContainsString(route('legal.privacidad'), $html);
        $this->assertStringContainsString(route('legal.terminos'), $html);
        $this->assertStringContainsString(route('contrasena.solicitar'), $html);
    }

    public function test_las_paginas_legales_son_publicas_y_usan_el_nombre_de_la_empresa(): void
    {
        $this->get(route('legal.privacidad'))->assertOk()->assertSee('Ley 8968')->assertSee(config('app.name'));
        $this->get(route('legal.terminos'))->assertOk()->assertSee('comprobantes internos');
    }

    public function test_la_pantalla_de_empresa_exige_su_permiso(): void
    {
        $this->get(route('admin.empresa.edit'))->assertRedirect(route('login'));

        $this->iniciarSesionComo($this->crearEmpleado('Mesero', 'mesero@prueba.test'))
            ->get(route('admin.empresa.edit'))->assertForbidden();

        $this->iniciarSesionComo($this->crearEmpleado('Administrador', 'admin@prueba.test'))
            ->get(route('admin.empresa.edit'))->assertOk()->assertSee('Datos de la empresa')->assertSee('restaurante:actualizar');
    }

    public function test_sin_tabla_empresa_se_usan_valores_por_defecto(): void
    {
        $this->assertSame(13.0, Empresa::tasaIva());
        $this->assertSame(10.0, Empresa::tasaServicio());
        $this->assertSame(config('app.name'), Empresa::nombre());
        $this->assertSame('13', Formato::porcentaje(13));
        $this->assertSame('13,5', Formato::porcentaje(13.5));
    }

    public function test_la_recuperacion_de_contrasena_envia_un_enlace_firmado_de_un_solo_uso(): void
    {
        Mail::fake();
        $id = $this->crearEmpleado('Cajero', 'cajero@prueba.test');

        // La respuesta no revela si el correo existe
        $this->post(route('contrasena.enviar'), ['correo' => 'nadie@prueba.test'])->assertRedirect(route('login'));
        $this->post(route('contrasena.enviar'), ['correo' => 'cajero@prueba.test'])->assertRedirect(route('login'));

        $empleado = Empleado::findOrFail($id);
        $huella = substr(hash_hmac('sha256', (string) $empleado->contrasena_hash, (string) config('app.key')), 0, 32);
        $parametros = ['empleado' => $id, 'huella' => $huella];

        // Sin firma no sirve
        $this->get(route('contrasena.restablecer', $parametros))->assertForbidden();

        $enlace = URL::temporarySignedRoute('contrasena.restablecer', now()->addMinutes(30), $parametros);
        $this->get($enlace)->assertOk()->assertSee('Nueva contraseña');

        $guardar = URL::temporarySignedRoute('contrasena.guardar', now()->addMinutes(30), $parametros);

        // La política exige 12 caracteres con mayúsculas, minúsculas y números
        $this->post($guardar, ['contrasena' => 'corta', 'contrasena_confirmation' => 'corta'])->assertSessionHasErrors('contrasena');

        $this->post($guardar, ['contrasena' => 'NuevaClave2026x', 'contrasena_confirmation' => 'NuevaClave2026x'])
            ->assertRedirect(route('login'));

        $this->assertTrue(Hash::check('NuevaClave2026x', Empleado::findOrFail($id)->contrasena_hash));

        // El mismo enlace ya no sirve: la huella cambió con la contraseña
        $this->post($guardar, ['contrasena' => 'OtraClave2026xx', 'contrasena_confirmation' => 'OtraClave2026xx'])->assertForbidden();
    }

    public function test_durante_una_restauracion_los_demas_usuarios_reciben_503(): void
    {
        $administrador = $this->crearEmpleado('Administrador', 'admin@prueba.test');
        $mesero = $this->crearEmpleado('Mesero', 'mesero@prueba.test');

        Restauracion::iniciar($administrador);

        $this->iniciarSesionComo($mesero)->get(route('mesero.index'))->assertStatus(503);
        $this->iniciarSesionComo($administrador)->get(route('admin.dashboard'))->assertOk();

        Restauracion::terminar();
        $this->iniciarSesionComo($mesero)->get(route('mesero.index'))->assertOk();
    }

    public function test_sin_acceso_a_la_base_el_sistema_arranca_con_valores_por_defecto(): void
    {
        // Servidor recién instalado: composer install y artisan corren antes de crear la base
        config([
            'database.connections.inaccesible' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x'],
            'cache.stores.inaccesible' => ['driver' => 'database', 'connection' => 'inaccesible', 'table' => 'cache'],
            'cache.default' => 'inaccesible',
        ]);
        Empresa::olvidar();

        $this->assertSame(config('app.name'), Empresa::nombre());
        $this->assertSame(13.0, Empresa::tasaIva());
    }

    public function test_el_cifrado_de_copias_externas_se_puede_revertir_solo_con_la_frase(): void
    {
        $origen = tempnam(sys_get_temp_dir(), 'orig');
        $cifrado = $origen . '.enc';
        $destino = $origen . '.out';
        file_put_contents($origen, "-- respaldo de prueba con tildes: Luisón\n-- Dump completed");

        try {
            CifradoArchivo::cifrar($origen, $cifrado, 'frase-de-prueba-larga');
            $this->assertStringNotContainsString('Luisón', file_get_contents($cifrado));

            CifradoArchivo::descifrar($cifrado, $destino, 'frase-de-prueba-larga');
            $this->assertSame(file_get_contents($origen), file_get_contents($destino));

            $this->expectException(\RuntimeException::class);
            CifradoArchivo::descifrar($cifrado, $destino, 'frase-equivocada-x');
        } finally {
            @unlink($origen);
            @unlink($cifrado);
            @unlink($destino);
        }
    }

    public function test_el_archivo_de_entorno_se_actualiza_sin_perder_otras_lineas(): void
    {
        $ruta = tempnam(sys_get_temp_dir(), 'env');
        file_put_contents($ruta, "# comentario\nAPP_NAME=Viejo\nDB_PASSWORD=\n");

        try {
            ArchivoEntorno::establecer(['APP_NAME' => 'La Cuchara de Luisón', 'DB_PASSWORD' => 'abc$123', 'NUEVA' => 'x'], $ruta);
            $contenido = file_get_contents($ruta);

            $this->assertStringContainsString('# comentario', $contenido);
            $this->assertStringContainsString('APP_NAME="La Cuchara de Luisón"', $contenido);
            $this->assertStringContainsString('DB_PASSWORD="abc\$123"', $contenido);
            $this->assertStringContainsString('NUEVA=x', $contenido);
        } finally {
            @unlink($ruta);
        }
    }

    public function test_no_quedan_archivos_internos_en_la_carpeta_publica(): void
    {
        foreach (['theme', 'tailwindadmin-v1.0.0.zip', 'package.json', 'gulpfile.js', 'README.md'] as $archivo) {
            $this->assertFileDoesNotExist(public_path($archivo));
        }

        $this->assertSame([], glob(public_path('**/*.sql')) ?: []);
    }

    public function test_un_hash_danado_no_provoca_error_500_al_iniciar_sesion(): void
    {
        $id = $this->crearEmpleado('Cajero', 'cajero@prueba.test');
        Empleado::whereKey($id)->update(['contrasena_hash' => 'hash-que-no-es-bcrypt']);

        $this->post(route('login.store'), ['correo' => 'cajero@prueba.test', 'contrasena' => 'Cualquiera2026'])
            ->assertRedirect()
            ->assertSessionHasErrors('correo');

        $this->assertGuest();
    }

    public function test_la_asignacion_de_permisos_agrupa_por_seccion_y_marca_los_sensibles(): void
    {
        $html = $this->iniciarSesionComo($this->crearEmpleado('Administrador', 'admin@prueba.test'))
            ->get(route('admin.roles.create'))->assertOk()->getContent();

        $this->assertStringContainsString('data-buscar', $html);
        $this->assertStringContainsString('data-marcar-todo', $html);
        $this->assertStringContainsString('permisos__seccion-titulo">Ventas y caja', $html);
        $this->assertMatchesRegularExpression('/permiso--sensible[^>]*title="facturas\.anular"/', $html);
        $this->assertDoesNotMatchRegularExpression('/permiso--sensible[^>]*title="facturas\.ver"/', $html);
    }

    public function test_el_menu_lateral_conserva_su_posicion_entre_paginas(): void
    {
        $html = $this->iniciarSesionComo($this->crearEmpleado('Administrador', 'admin@prueba.test'))
            ->get(route('admin.dashboard'))->assertOk()->getContent();

        $this->assertStringContainsString('js/sistema/menu-posicion.js', $html);
        $this->assertStringContainsString("'menu-lateral-posicion'", file_get_contents(public_path('js/sistema/menu-posicion.js')));
    }

    public function test_la_csp_no_permite_codigo_en_linea_y_las_vistas_no_lo_usan(): void
    {
        $csp = $this->get(route('login'))->headers->get('Content-Security-Policy');
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringNotContainsString('unsafe-eval', $csp);
        $this->assertStringContainsString("script-src 'self'", $csp);

        $vistas = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(resource_path('views')));
        foreach ($vistas as $archivo) {
            $ruta = $archivo->getPathname();
            // Los correos no pasan por el navegador del sistema: ahí los estilos en línea son obligatorios
            if (! str_ends_with($ruta, '.blade.php') || str_contains($ruta, DIRECTORY_SEPARATOR . 'correos' . DIRECTORY_SEPARATOR)) {
                continue;
            }

            $html = file_get_contents($ruta);
            $relativa = str_replace(resource_path('views'), '', $ruta);
            $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\b(src|type="application\/(ld\+)?json")=?)[^>]*>/', $html, "Script en línea en $relativa");
            $this->assertDoesNotMatchRegularExpression('/<style\b/', $html, "Bloque <style> en $relativa");
            $this->assertDoesNotMatchRegularExpression('/\sstyle="/', $html, "Atributo style en $relativa");
            $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/', $html, "Manejador on…= en $relativa");
            $this->assertStringNotContainsString('javascript:', $html, "URL javascript: en $relativa");
        }
    }

    public function test_la_marca_del_sistema_firma_las_pantallas_y_se_puede_ocultar(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('Hecho con')->assertSee('Arqenta System');

        $html = $this->iniciarSesionComo($this->crearEmpleado('Administrador', 'admin@prueba.test'))
            ->get(route('admin.dashboard'))->assertOk()->getContent();
        $this->assertStringContainsString('Arqenta System', $html);
        $this->assertStringNotContainsString('lateral__pie', $html);

        config(['restaurante.marca.nombre' => '']);
        $this->get(route('legal.terminos'))->assertOk()->assertDontSee('Hecho con');
    }

    public function test_la_api_de_ubicaciones_entrega_la_cascada_de_costa_rica(): void
    {
        $this->getJson(route('api.ubicaciones.paises'))->assertUnauthorized();

        $this->iniciarSesionComo($this->crearEmpleado('Mesero', 'mesero@prueba.test'));
        $this->getJson(route('api.ubicaciones.paises'))->assertForbidden();

        $this->iniciarSesionComo($this->crearEmpleado('Administrador', 'admin@prueba.test'));

        $paises = $this->getJson(route('api.ubicaciones.paises'))->assertOk()->json('paises');
        $this->assertGreaterThan(200, count($paises));
        $this->assertContains(['codigo' => 'CR', 'nombre' => 'Costa Rica', 'division' => true], $paises);

        $this->getJson(route('api.ubicaciones.provincias', 'CR'))->assertOk()
            ->assertJsonPath('niveles', ['Provincia', 'Cantón', 'Distrito'])
            ->assertJsonCount(7, 'provincias')
            ->assertJsonPath('provincias.0', ['codigo' => '1', 'nombre' => 'San José']);

        $this->getJson(route('api.ubicaciones.cantones', ['CR', '1']))->assertOk()
            ->assertJsonCount(20, 'cantones')
            ->assertJsonPath('cantones.1', ['codigo' => '102', 'nombre' => 'Escazú']);

        $this->getJson(route('api.ubicaciones.distritos', ['CR', '1', '102']))->assertOk()
            ->assertJsonPath('distritos.0.nombre', 'Escazú');

        // Un país sin división cargada responde sin provincias (el formulario usa texto libre)
        $this->getJson(route('api.ubicaciones.provincias', 'MX'))->assertOk()->assertJsonPath('division', false)->assertJsonCount(0, 'provincias');
        $this->getJson(route('api.ubicaciones.provincias', 'ZZ'))->assertNotFound();
        $this->getJson(route('api.ubicaciones.cantones', ['CR', '99']))->assertNotFound();
    }

    public function test_la_ubicacion_debe_ser_coherente_entre_niveles(): void
    {
        $this->assertNull(Ubicaciones::validar('CR', 'San José', 'Escazú', 'San Rafael'));
        $this->assertNull(Ubicaciones::validar('CR', null, null, null));
        $this->assertSame('canton', Ubicaciones::validar('CR', 'Cartago', 'Escazú', null));
        $this->assertSame('distrito', Ubicaciones::validar('CR', 'San José', 'Escazú', 'Carmen'));
        $this->assertSame('provincia', Ubicaciones::validar('CR', 'Texas', null, null));
        $this->assertSame('provincia', Ubicaciones::validar('CR', null, 'Escazú', null));
        $this->assertNull(Ubicaciones::validar('MX', 'Jalisco', 'Guadalajara', 'Centro'));

        // Todos los cantones y distritos de Costa Rica están completos
        $cantones = 0;
        $distritos = 0;
        foreach (Ubicaciones::provincias('CR') as $p) {
            foreach (Ubicaciones::cantones('CR', $p['codigo']) as $c) {
                $cantones++;
                $distritos += count(Ubicaciones::distritos('CR', $p['codigo'], $c['codigo']));
            }
        }
        $this->assertSame(84, $cantones);
        $this->assertGreaterThanOrEqual(490, $distritos);
    }

    public function test_el_script_de_instalacion_no_trae_contrasenas_fijas(): void
    {
        $script = file_get_contents(base_path('database/sql/2_RestauranteDB_programacion.sql'));

        // Fuera de los comentarios no puede haber una contraseña escrita en el script
        $this->assertDoesNotMatchRegularExpression("/^(?!\\s*--).*IDENTIFIED BY '[^']+'/m", $script);
        $this->assertStringContainsString('IDENTIFIED BY RANDOM PASSWORD', $script);
    }
}

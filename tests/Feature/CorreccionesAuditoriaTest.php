<?php

namespace Tests\Feature;

use App\Models\Empleado;
use App\Support\ArchivoEntorno;
use App\Support\CifradoArchivo;
use App\Support\Empresa;
use App\Support\Formato;
use App\Support\Restauracion;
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

    public function test_el_script_de_instalacion_no_trae_contrasenas_fijas(): void
    {
        $script = file_get_contents(base_path('database/sql/2_RestauranteDB_programacion.sql'));

        // Fuera de los comentarios no puede haber una contraseña escrita en el script
        $this->assertDoesNotMatchRegularExpression("/^(?!\\s*--).*IDENTIFIED BY '[^']+'/m", $script);
        $this->assertStringContainsString('IDENTIFIED BY RANDOM PASSWORD', $script);
    }
}

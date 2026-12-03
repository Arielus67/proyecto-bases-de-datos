<?php

namespace Tests\Unit;

use App\Support\UsuarioBdEmpresa;
use Tests\TestCase;

/** Auditoría AUD-04: nombres y contraseñas del usuario de MySQL propio de cada empresa. */
class UsuarioBdEmpresaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'restaurante.multiempresa.prefijo_base' => 'RestauranteDB_e',
            'database.connections.' . config('database.default') . '.database' => 'RestauranteDB',
        ]);
    }

    public function test_cada_base_de_empresa_tiene_su_usuario_y_sus_roles(): void
    {
        $this->assertSame('app_e7', UsuarioBdEmpresa::usuario('RestauranteDB_e7'));
        $this->assertSame('rol_mesero_e7', UsuarioBdEmpresa::rol('mesero', 'RestauranteDB_e7'));
        $this->assertSame('app_e12', UsuarioBdEmpresa::usuario('restaurantedb_e12'));
    }

    public function test_la_principal_y_otras_bases_no_tienen_usuario_propio(): void
    {
        foreach (['RestauranteDB', 'RestauranteCentral', 'RestauranteDB_e7_seguridad', 'RestauranteDB_eX', 'otra_e7'] as $base) {
            $this->assertNull(UsuarioBdEmpresa::usuario($base), $base);
        }
        $this->assertSame('rol_mesero', UsuarioBdEmpresa::rol('mesero', 'RestauranteDB'));
    }

    public function test_la_contrasena_es_fija_por_base_distinta_entre_bases_y_depende_de_app_key(): void
    {
        $a = UsuarioBdEmpresa::contrasena('RestauranteDB_e7');

        $this->assertSame($a, UsuarioBdEmpresa::contrasena('RestauranteDB_e7'));
        $this->assertNotSame($a, UsuarioBdEmpresa::contrasena('RestauranteDB_e8'));
        $this->assertGreaterThanOrEqual(40, strlen($a));
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9_\-#]+$/', $a);

        config(['app.key' => 'base64:' . base64_encode(random_bytes(32))]);
        $this->assertNotSame($a, UsuarioBdEmpresa::contrasena('RestauranteDB_e7'));
    }

    public function test_sin_roles_propios_el_sql_no_cambia(): void
    {
        $sql = 'GRANT SELECT ON RestauranteDB.MESA TO rol_mesero;';

        $this->assertSame($sql, UsuarioBdEmpresa::rolesPara($sql, 'RestauranteDB'));
    }
}

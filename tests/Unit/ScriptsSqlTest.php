<?php

namespace Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Revisión estática de los scripts de MySQL (database/sql). La ejecución real se prueba con
 * php artisan restaurante:pruebas-mysql.
 */
class ScriptsSqlTest extends TestCase
{
    public static function scripts(): array
    {
        return [
            'estructura' => ['1_RestauranteDB_estructura.sql'],
            'programacion' => ['2_RestauranteDB_programacion.sql'],
            'datos iniciales' => ['3_datos_iniciales.sql'],
        ];
    }

    private function texto(string $archivo): string
    {
        $texto = file_get_contents(dirname(__DIR__, 2) . '/database/sql/' . $archivo);

        return str_replace("\r\n", "\n", $texto);
    }

    /** Código sin comentarios ni cadenas, para buscar palabras clave. */
    private function codigo(string $archivo): string
    {
        $sinComentarios = preg_replace('/^\s*--.*$/m', '', $this->texto($archivo));

        return preg_replace("/'(?:[^'\\\\]|''|\\\\.)*'/", "''", $sinComentarios);
    }

    #[DataProvider('scripts')]
    public function test_no_quedan_restos_de_t_sql(string $archivo): void
    {
        $codigo = $this->codigo($archivo);

        $this->assertDoesNotMatchRegularExpression('/^\s*GO\s*$/mi', $codigo, "{$archivo}: separador GO de SQL Server");
        $this->assertDoesNotMatchRegularExpression('/\b(dbo\.|NVARCHAR|GETDATE\s*\(|SCOPE_IDENTITY|IDENTITY\s*\(|THROW\b|OPENJSON|SESSION_CONTEXT|NOCOUNT|TRY_CAST|BEGIN TRY)/i', $codigo, "{$archivo}: sintaxis de SQL Server");
    }

    public function test_los_bloques_delimiter_estan_cerrados(): void
    {
        $codigo = $this->codigo('2_RestauranteDB_programacion.sql');

        $this->assertSame(substr_count($codigo, 'DELIMITER $$'), substr_count($codigo, 'DELIMITER ;'));
        $this->assertMatchesRegularExpression('/DELIMITER ;\s*$/', preg_replace('/^(CREATE ROLE|GRANT|CREATE USER|SET DEFAULT ROLE).*$/m', '', $codigo));
    }

    /** Todo procedimiento que abre una transacción debe revertirla si algo falla. */
    public function test_las_transacciones_se_revierten_ante_errores(): void
    {
        preg_match_all('/CREATE PROCEDURE (\w+)\((.*?)^END\$\$/ms', $this->codigo('2_RestauranteDB_programacion.sql'), $procedimientos, PREG_SET_ORDER);

        $this->assertNotEmpty($procedimientos);

        foreach ($procedimientos as [, $nombre, $cuerpo]) {
            if (! str_contains($cuerpo, 'START TRANSACTION')) {
                continue;
            }

            $this->assertMatchesRegularExpression('/DECLARE EXIT HANDLER FOR SQLEXCEPTION\s+BEGIN\s+ROLLBACK;\s+RESIGNAL;/', $cuerpo, "{$nombre}: falta el manejador que revierte la transacción");
            $this->assertStringContainsString('COMMIT;', $cuerpo, "{$nombre}: abre una transacción y no la confirma");
        }
    }

    public function test_existen_los_procedimientos_que_usa_la_aplicacion(): void
    {
        $codigo = $this->codigo('2_RestauranteDB_programacion.sql');

        foreach ([
            'sp_registrar_pedido', 'sp_agregar_items_pedido', 'sp_cobrar_cuenta', 'sp_anular_pedido', 'sp_anular_factura',
            'sp_reporte_ventas', 'sp_sesion_abrir', 'sp_sesion_validar', 'sp_sesion_cerrar', 'sp_respaldo_registrar',
            'sp_respaldo_marcar_verificacion', 'sp_empleado_insertar', 'sp_empleado_actualizar', 'sp_receta_reemplazar',
            'sp_producto_eliminar', 'sp_rol_insertar', 'sp_rol_actualizar', 'sp_turno_caja_insertar',
        ] as $procedimiento) {
            $this->assertMatchesRegularExpression('/^CREATE PROCEDURE ' . $procedimiento . '\(/m', $codigo, "Falta {$procedimiento}");
        }
    }

    /** MySQL cobra los errores de negocio con SIGNAL; la aplicación muestra MESSAGE_TEXT (máx. 128 caracteres). */
    public function test_los_mensajes_de_signal_caben_en_message_text(): void
    {
        preg_match_all("/MESSAGE_TEXT = '((?:[^']|'')*)'/", $this->texto('2_RestauranteDB_programacion.sql'), $mensajes);

        $this->assertNotEmpty($mensajes[1]);

        foreach ($mensajes[1] as $mensaje) {
            $this->assertLessThanOrEqual(128, mb_strlen(str_replace("''", "'", $mensaje)), "Mensaje demasiado largo: {$mensaje}");
        }
    }

    public function test_las_llaves_foraneas_tienen_nombre_y_no_se_repiten(): void
    {
        $texto = $this->codigo('1_RestauranteDB_estructura.sql');

        preg_match_all('/CONSTRAINT (\w+)\s+FOREIGN KEY/', $texto, $nombradas);
        $this->assertSame(substr_count($texto, 'FOREIGN KEY'), count($nombradas[1]));
        $this->assertSame(substr_count($texto, 'REFERENCES'), count($nombradas[1]));
        $this->assertNotEmpty($nombradas[1]);

        $repetidos = array_keys(array_filter(array_count_values(array_map('strtoupper', $nombradas[1])), fn ($n) => $n > 1));
        $this->assertSame([], $repetidos);
    }

    /** Los índices únicos filtrados de SQL Server se reemplazan por columnas generadas únicas. */
    public function test_se_conservan_las_reglas_de_unicidad_que_usa_la_aplicacion(): void
    {
        $texto = $this->codigo('1_RestauranteDB_estructura.sql');

        $this->assertMatchesRegularExpression('/turno_abierto INT GENERATED ALWAYS AS \(\s*CASE WHEN fecha_cierre IS NULL THEN id_empleado END\s*\) STORED/', $texto);
        $this->assertStringContainsString('CONSTRAINT UQ_TURNO_CAJA_Abierto UNIQUE (turno_abierto)', $texto);
        $this->assertMatchesRegularExpression('/mesa_activa INT GENERATED ALWAYS AS \(\s*CASE WHEN estado IN \(.*?\) THEN id_mesa END\s*\) STORED/s', $texto);
        $this->assertStringContainsString('CONSTRAINT UQ_PEDIDO_MesaAbierta UNIQUE (mesa_activa)', $texto);
    }

    public function test_la_llave_de_cifrado_no_vive_en_la_base_que_se_respalda(): void
    {
        $texto = $this->codigo('1_RestauranteDB_estructura.sql');

        $this->assertStringContainsString('CREATE TABLE RestauranteDB_seguridad.LLAVE_CIFRADO', $texto);
        $this->assertDoesNotMatchRegularExpression('/CREATE TABLE LLAVE_CIFRADO/', $texto);
    }
}

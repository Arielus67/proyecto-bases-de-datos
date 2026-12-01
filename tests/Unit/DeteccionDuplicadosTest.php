<?php

namespace Tests\Unit;

use App\Http\Controllers\Controller;
use Illuminate\Database\QueryException;
use PDOException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DeteccionDuplicadosTest extends TestCase
{
    private function controlador(): object
    {
        return new class extends Controller {
            public function probar(\Throwable $e): bool
            {
                return $this->esDuplicado($e);
            }

            public function mensaje(\Throwable $e): string
            {
                return $this->mensajeSql($e);
            }
        };
    }

    /** Excepción como la que arma Laravel con un error de pdo_mysql. */
    private function errorSql(string $sqlstate, int $codigo, string $texto, string $etiqueta = '<<Unknown error>>'): QueryException
    {
        $pdo = new PDOException("SQLSTATE[{$sqlstate}]: {$etiqueta}: {$codigo} {$texto}");
        $pdo->errorInfo = [$sqlstate, $codigo, $texto];

        return new QueryException('mysql', 'CALL sp_registrar_pedido(?, ?)', [], $pdo);
    }

    public static function mensajesDuplicados(): array
    {
        return [
            'indice unico de mesa abierta' => ['23000', 1062, "Duplicate entry '1' for key 'pedido.UQ_PEDIDO_MesaAbierta'"],
            'token repetido' => ['23000', 1062, "Duplicate entry 'token-1' for key 'pedido.UQ_PEDIDO_Token'"],
        ];
    }

    #[DataProvider('mensajesDuplicados')]
    public function test_reconoce_los_errores_de_duplicado_de_mysql(string $sqlstate, int $codigo, string $texto): void
    {
        $this->assertTrue($this->controlador()->probar($this->errorSql($sqlstate, $codigo, $texto, 'Integrity constraint violation')));
    }

    public function test_no_confunde_otros_errores_con_duplicados(): void
    {
        $controlador = $this->controlador();

        $this->assertFalse($controlador->probar($this->errorSql('45000', 50002, 'Stock insuficiente de Arroz para completar el pedido.')));
        $this->assertFalse($controlador->probar(new \RuntimeException('Duplicate entry')));
    }

    public function test_extrae_solo_el_mensaje_del_signal(): void
    {
        $error = $this->errorSql('45000', 50103, 'Ese cajero ya tiene un turno abierto.');

        $this->assertSame('Ese cajero ya tiene un turno abierto.', $this->controlador()->mensaje($error));
    }

    public function test_extrae_el_mensaje_aunque_solo_llegue_el_texto(): void
    {
        $error = new PDOException('SQLSTATE[45000]: <<Unknown error>>: 50101 La mesa no existe. (Connection: mysql, SQL: CALL sp_mesa_eliminar(999))');

        $this->assertSame('La mesa no existe.', $this->controlador()->mensaje($error));
    }
}

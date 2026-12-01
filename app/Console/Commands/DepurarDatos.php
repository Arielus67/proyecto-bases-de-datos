<?php

namespace App\Console\Commands;

use App\Support\Sp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Política de retención (Ley 8968): borra la bitácora más antigua que lo configurado en
 * Administración → Empresa y las sesiones vencidas. Las facturas no se borran nunca.
 */
class DepurarDatos extends Command
{
    protected $signature = 'restaurante:depurar';

    protected $description = 'Aplica la política de retención de datos (bitácora y sesiones vencidas)';

    public function handle(): int
    {
        if (! Sp::disponibles()) {
            $this->error('La depuración requiere MySQL.');

            return self::FAILURE;
        }

        DB::statement('CALL sp_depurar_datos(@bitacora, @sesiones)');
        $resultado = DB::selectOne('SELECT @bitacora AS bitacora, @sesiones AS sesiones');

        $this->info("Depuración aplicada: {$resultado->bitacora} eventos de bitácora y {$resultado->sesiones} sesiones vencidas.");

        return self::SUCCESS;
    }
}

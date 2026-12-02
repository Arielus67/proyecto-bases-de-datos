<?php

namespace App\Console\Commands;

use App\Support\CifradoArchivo;
use App\Support\RespaldoMysql;
use App\Support\Sp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Respaldo automático (lo ejecuta el programador de tareas todos los días):
 *  1. mysqldump verificado en DB_BACKUP_PATH y registrado en el historial.
 *  2. Copia fuera del equipo en DB_BACKUP_COPIA_EXTERNA, cifrada con DB_BACKUP_FRASE si existe.
 *  3. Rotación: conserva los últimos DB_BACKUP_CONSERVAR respaldos automáticos (los manuales no se tocan).
 *
 * Con --llave también exporta la llave de cifrado de cédulas (cifrada con la frase) a la copia
 * externa: sin esa llave, las cédulas de cualquier respaldo son irrecuperables.
 */
class RespaldarAutomatico extends Command
{
    public const NOTA = 'Respaldo automático diario.';

    protected $signature = 'restaurante:respaldar {--llave : Exporta también la llave de cifrado (requiere DB_BACKUP_FRASE)}';

    protected $description = 'Genera un respaldo verificado, lo copia fuera del equipo y aplica la rotación';

    public function handle(): int
    {
        $carpeta = (string) config('restaurante.respaldos.ruta');
        $externa = rtrim((string) config('restaurante.respaldos.copia_externa'), '\\/');
        $frase = (string) config('restaurante.respaldos.frase_cifrado');

        if (! Sp::disponibles() || $carpeta === '') {
            $this->error('Los respaldos requieren MySQL y DB_BACKUP_PATH.');

            return self::FAILURE;
        }

        try {
            $archivo = RespaldoMysql::generar($carpeta);

            Sp::insertar('sp_respaldo_registrar', [
                'nombre_archivo' => $archivo['nombre'],
                'ruta_completa' => $archivo['ruta'],
                'id_empleado' => null,
                'tamano_bytes' => $archivo['tamano'],
                'hash_sha256' => $archivo['hash'],
                'verificado' => true,
                'resultado' => self::NOTA,
            ], 'id_respaldo');

            $this->info('Respaldo generado: ' . $archivo['nombre']);

            if ($externa !== '') {
                $this->copiarFuera($archivo['ruta'], $externa, $frase);
            } else {
                $this->warn('Sin copia externa: configure DB_BACKUP_COPIA_EXTERNA para guardar una copia fuera de este equipo.');
            }

            if ($this->option('llave')) {
                $this->exportarLlave($externa, $frase);
            }

            $this->rotar($externa);
        } catch (\Throwable $e) {
            $this->error('El respaldo automático falló: ' . $e->getMessage());
            report($e);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function copiarFuera(string $origen, string $externa, string $frase): void
    {
        if (! is_dir($externa) && ! @mkdir($externa, 0750, true) && ! is_dir($externa)) {
            throw new \RuntimeException('No se puede escribir en la copia externa ' . $externa);
        }

        $destino = $externa . DIRECTORY_SEPARATOR . basename($origen);

        if ($frase !== '') {
            CifradoArchivo::cifrar($origen, $destino . '.enc', $frase);
            $this->info('Copia externa cifrada: ' . $destino . '.enc');

            return;
        }

        if (! copy($origen, $destino)) {
            throw new \RuntimeException('No se pudo copiar el respaldo a ' . $destino);
        }

        $this->warn('Copia externa SIN cifrar (configure DB_BACKUP_FRASE para cifrarla): ' . $destino);
    }

    private function exportarLlave(string $externa, string $frase): void
    {
        if ($frase === '' || $externa === '') {
            throw new \RuntimeException('Para exportar la llave se requieren DB_BACKUP_COPIA_EXTERNA y DB_BACKUP_FRASE.');
        }

        // Cada base tiene su esquema de seguridad: RestauranteDB_seguridad, RestauranteDB_e2_seguridad...
        $sql = RespaldoMysql::ejecutarSql('SELECT HEX(llave) FROM `' . RespaldoMysql::baseDeDatos() . '_seguridad`.LLAVE_CIFRADO WHERE id_llave = 1;');
        $temporal = tempnam(sys_get_temp_dir(), 'llave_');
        file_put_contents($temporal, trim($sql));

        try {
            CifradoArchivo::cifrar($temporal, $externa . DIRECTORY_SEPARATOR . 'llave_cifrado_cedulas.enc', $frase);
        } finally {
            @unlink($temporal);
        }

        $this->info('Llave de cifrado exportada (cifrada) a la copia externa.');
    }

    private function rotar(string $externa): void
    {
        $conservar = max(1, (int) config('restaurante.respaldos.conservar', 14));

        $viejos = DB::connection()->table('RESPALDO_BD')
            ->whereNull('id_empleado')
            ->where('resultado', 'like', self::NOTA . '%')
            ->orderByDesc('fecha_hora')
            ->get(['id_respaldo', 'nombre_archivo', 'ruta_completa'])
            ->slice($conservar);

        foreach ($viejos as $respaldo) {
            @unlink($respaldo->ruta_completa);

            if ($externa !== '') {
                @unlink($externa . DIRECTORY_SEPARATOR . $respaldo->nombre_archivo);
                @unlink($externa . DIRECTORY_SEPARATOR . $respaldo->nombre_archivo . '.enc');
            }

            DB::connection()->table('RESPALDO_BD')->where('id_respaldo', $respaldo->id_respaldo)->delete();
        }

        if ($viejos->isNotEmpty()) {
            $this->line('Rotación: se borraron ' . $viejos->count() . ' respaldos automáticos antiguos.');
        }
    }
}

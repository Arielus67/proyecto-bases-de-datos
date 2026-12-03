<?php

namespace App\Console\Commands;

use App\Support\CifradoArchivo;
use App\Support\RespaldoMysql;
use Illuminate\Console\Command;

/**
 * Respaldo diario de la base central de la plataforma multiempresa (RestauranteCentral): qué
 * empresas existen, en qué base vive cada una, a qué empresa pertenece cada correo y las
 * contrataciones. Sin ella, las bases de los restaurantes quedan sin dueño ni acceso.
 *
 * Va a DB_BACKUP_PATH/central (y a la copia externa, cifrada si hay DB_BACKUP_FRASE) y conserva
 * los últimos DB_BACKUP_CONSERVAR archivos. No usa el historial RESPALDO_BD: ese vive en la base
 * de cada restaurante.
 */
class RespaldarCentral extends Command
{
    protected $signature = 'plataforma:respaldar-central';

    protected $description = 'Respalda la base central de la plataforma (empresas, cuentas y contrataciones)';

    public function handle(): int
    {
        if (! config('restaurante.multiempresa.activa')) {
            $this->line('Sin multiempresa no hay base central que respaldar.');

            return self::SUCCESS;
        }

        $raiz = rtrim((string) config('restaurante.respaldos.ruta'), '\\/');
        $base = (string) config('database.connections.central.database');
        $externa = rtrim((string) config('restaurante.respaldos.copia_externa'), '\\/');
        $frase = (string) config('restaurante.respaldos.frase_cifrado');

        if ($raiz === '' || $base === '') {
            $this->error('Faltan DB_BACKUP_PATH o DB_CENTRAL_DATABASE.');

            return self::FAILURE;
        }

        $carpeta = $raiz . DIRECTORY_SEPARATOR . 'central';

        try {
            $archivo = RespaldoMysql::generar($carpeta, $base);
            $this->info('Respaldo de la base central: ' . $archivo['nombre']);

            if ($externa !== '') {
                $destino = $externa . DIRECTORY_SEPARATOR . 'central';
                if (! is_dir($destino) && ! @mkdir($destino, 0750, true) && ! is_dir($destino)) {
                    throw new \RuntimeException('No se puede escribir en la copia externa ' . $destino);
                }

                if ($frase !== '') {
                    CifradoArchivo::cifrar($archivo['ruta'], $destino . DIRECTORY_SEPARATOR . $archivo['nombre'] . '.enc', $frase);
                } elseif (! copy($archivo['ruta'], $destino . DIRECTORY_SEPARATOR . $archivo['nombre'])) {
                    throw new \RuntimeException('No se pudo copiar el respaldo a ' . $destino);
                }
            }

            $this->rotar($carpeta, $base);
            if ($externa !== '') {
                $this->rotar($externa . DIRECTORY_SEPARATOR . 'central', $base);
            }
        } catch (\Throwable $e) {
            $this->error('El respaldo de la base central falló: ' . $e->getMessage());
            report($e);

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /** Conserva los últimos N respaldos de la base central en la carpeta (el nombre lleva la fecha). */
    private function rotar(string $carpeta, string $base): void
    {
        $conservar = max(1, (int) config('restaurante.respaldos.conservar', 14));
        $archivos = glob($carpeta . DIRECTORY_SEPARATOR . $base . '_*.sql*') ?: [];
        rsort($archivos);

        foreach (array_slice($archivos, $conservar) as $viejo) {
            @unlink($viejo);
        }
    }
}

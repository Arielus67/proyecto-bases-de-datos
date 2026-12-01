<?php

namespace App\Console\Commands;

use App\Support\CifradoArchivo;
use Illuminate\Console\Command;

/** Descifra una copia externa (.enc) para poder restaurarla. Pide la frase en modo oculto. */
class DescifrarRespaldo extends Command
{
    protected $signature = 'restaurante:descifrar {archivo : Ruta del archivo .enc} {destino : Ruta del archivo descifrado}';

    protected $description = 'Descifra una copia externa de un respaldo o de la llave de cifrado';

    public function handle(): int
    {
        $frase = (string) ($this->secret('Frase de cifrado (DB_BACKUP_FRASE)') ?? '');

        try {
            CifradoArchivo::descifrar((string) $this->argument('archivo'), (string) $this->argument('destino'), $frase);
        } catch (\Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->info('Archivo descifrado en ' . $this->argument('destino'));

        return self::SUCCESS;
    }
}

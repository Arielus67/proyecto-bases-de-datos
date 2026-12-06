<?php

namespace App\Console\Commands;

use App\Support\Pais;
use App\Support\TipoCambio;
use Illuminate\Console\Command;

/** Baja una vez al día el tipo de cambio del dólar en las monedas de Centroamérica. */
class ActualizarTipoCambio extends Command
{
    protected $signature = 'tipo-cambio:actualizar';

    protected $description = 'Actualiza el tipo de cambio del dólar (colones, córdobas, lempiras y quetzales)';

    public function handle(): int
    {
        try {
            $tasas = TipoCambio::actualizar();
        } catch (\Throwable $e) {
            $this->error($e->getMessage() . ' Se sigue usando el último tipo de cambio guardado.');

            return self::FAILURE;
        }

        $simbolos = collect(Pais::lista())->pluck('simbolo', 'moneda');
        foreach ($tasas as $moneda => $valor) {
            $this->line(sprintf('  US$1 = %s%s (%s)', $simbolos[$moneda] ?? '', $valor, $moneda));
        }
        $this->info('Tipo de cambio actualizado.');

        return self::SUCCESS;
    }
}

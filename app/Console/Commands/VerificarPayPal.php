<?php

namespace App\Console\Commands;

use App\Support\PayPal;
use Illuminate\Console\Command;

/** Comprueba las credenciales de PayPal (PAYPAL_CLIENT_ID, PAYPAL_SECRET, PAYPAL_MODO) sin cobrar nada. */
class VerificarPayPal extends Command
{
    protected $signature = 'paypal:verificar';

    protected $description = 'Comprueba que las credenciales de PayPal funcionan (no cobra nada)';

    public function handle(): int
    {
        if (! PayPal::activo()) {
            $this->warn('PayPal está apagado (PAYPAL_ACTIVO=false): no se ofrece el pago en dólares.');

            return self::SUCCESS;
        }

        if (! PayPal::configurado()) {
            $this->error('Faltan PAYPAL_CLIENT_ID o PAYPAL_SECRET en el .env.');

            return self::FAILURE;
        }

        [$ok, $detalle] = PayPal::probarCredenciales();
        $ok ? $this->info($detalle) : $this->error($detalle);

        if ($ok && ! PayPal::enVivo()) {
            $this->warn('Modo sandbox: solo cobra a cuentas de prueba. Para cobrar de verdad use las credenciales Live y PAYPAL_MODO=live.');
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}

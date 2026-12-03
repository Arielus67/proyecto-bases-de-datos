<?php

namespace App\Console\Commands;

use App\Support\Onvo;
use Illuminate\Console\Command;

/**
 * Lista de verificación antes de cobrar de verdad: llaves en vivo y del mismo modo, webhook firmado,
 * aplicación en producción con HTTPS y correo real (el comprobante se envía por correo).
 */
class VerificarOnvo extends Command
{
    protected $signature = 'onvo:verificar {--sin-red : No consultar a ONVO}';

    protected $description = 'Revisa que todo esté listo para cobrar con tarjeta (ONVO) en producción';

    private int $errores = 0;

    private int $avisos = 0;

    public function handle(): int
    {
        $this->errores = $this->avisos = 0;

        if (! Onvo::activo()) {
            $this->line('  <fg=red>✘</> ONVO_ACTIVO=false: el pago con tarjeta está apagado y los clientes contratan por WhatsApp o correo.');
            $this->line('    Cuando ONVO apruebe la cuenta, ponga ONVO_ACTIVO=true y las llaves en vivo, y vuelva a ejecutar este comando.');
            $this->errores++;
        }

        $secreta = (string) config('services.onvo.secret_key');
        $publica = (string) config('services.onvo.public_key');
        $modoSecreta = Onvo::modoDe($secreta, 'secret');
        $modoPublica = Onvo::modoDe($publica, 'publishable');

        $this->revisar($modoSecreta !== null, 'ONVO_SECRET_KEY es una llave secreta de ONVO', 'ONVO_SECRET_KEY falta o no es una llave secreta (onvo_live_secret_key_…).');
        $this->revisar($modoPublica !== null, 'ONVO_PUBLIC_KEY es una llave pública de ONVO', 'ONVO_PUBLIC_KEY falta o no es una llave pública (onvo_live_publishable_key_…).');
        if ($modoSecreta && $modoPublica) {
            $this->revisar($modoSecreta === $modoPublica, 'Las dos llaves son del mismo modo', 'Una llave es de pruebas y la otra en vivo: el pago no funcionará.');
        }
        $this->revisar($modoSecreta === 'live', 'Llaves en vivo: los cobros son reales', 'Las llaves son de pruebas: no se cobra de verdad.', aviso: $modoSecreta === 'test');

        $webhook = (string) config('services.onvo.webhook_secret');
        $this->revisar(str_starts_with($webhook, 'whsec_'), 'Secreto del webhook configurado (whsec_…)',
            'Falta ONVO_WEBHOOK_SECRET (whsec_…): cree el webhook en ONVO → Desarrolladores → Webhooks con la URL ' . route('contratar.webhook') . '.',
            aviso: true);

        $this->revisar(app()->environment('production'), 'APP_ENV=production', 'APP_ENV no es production.', aviso: true);
        $this->revisar(! config('app.debug'), 'APP_DEBUG=false', 'APP_DEBUG=true: los errores mostrarían detalles internos a los clientes.');
        $this->revisar(str_starts_with((string) config('app.url'), 'https://'), 'APP_URL usa HTTPS', 'APP_URL no usa https://: el formulario de tarjeta necesita HTTPS.');
        $this->revisar(! in_array(config('mail.default'), ['log', 'array', null], true), 'Correo real configurado (' . config('mail.default') . ')',
            'MAIL_MAILER=' . (config('mail.default') ?? 'vacío') . ': el cliente no recibirá el comprobante del pago.');
        $this->revisar((bool) config('restaurante.marca.correo'), 'Correo de ventas para los avisos de pago', 'SISTEMA_MARCA_CORREO vacío: no llegará el aviso de cada venta.', aviso: true);
        $this->revisar((bool) config('restaurante.marca.razon_social') && (bool) config('restaurante.marca.cedula'),
            'Vendedor identificado en las condiciones de contratación',
            'Faltan SISTEMA_MARCA_RAZON_SOCIAL y SISTEMA_MARCA_CEDULA: las condiciones de contratación no dicen quién vende.', aviso: true);

        if ($modoSecreta && ! $this->option('sin-red')) {
            [$ok, $detalle] = Onvo::probarLlave();
            $this->revisar($ok, $detalle, $detalle);
        }

        $this->newLine();
        if ($this->errores > 0) {
            $this->error("{$this->errores} problema(s) impiden cobrar; {$this->avisos} aviso(s).");

            return self::FAILURE;
        }

        $this->info(Onvo::enVivo()
            ? "Listo para cobrar de verdad ({$this->avisos} aviso(s))."
            : "Sin errores, pero todavía no se cobra de verdad ({$this->avisos} aviso(s)).");

        return self::SUCCESS;
    }

    private function revisar(bool $bien, string $siBien, string $siMal, bool $aviso = false): void
    {
        if ($bien) {
            $this->line("  <fg=green>✔</> {$siBien}");
        } elseif ($aviso) {
            $this->avisos++;
            $this->line("  <fg=yellow>!</> {$siMal}");
        } else {
            $this->errores++;
            $this->line("  <fg=red>✘</> {$siMal}");
        }
    }
}

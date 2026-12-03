<?php

namespace Tests\Feature;

use Tests\TestCase;

/** Salvaguardas de la empresa de demostración y del generador de historial. */
class DemoTest extends TestCase
{
    public function test_el_historial_no_se_genera_en_produccion_sin_una_empresa_de_demostracion(): void
    {
        $this->app['env'] = 'production';

        // Ni con --force ni con --demo: no hay una empresa aparte activa (sería la base principal)
        $this->artisan('restaurante:historial', ['--force' => true])
            ->expectsOutput('Este comando no se ejecuta en producción.')
            ->assertFailed();

        $this->artisan('restaurante:historial', ['--force' => true, '--demo' => true])
            ->expectsOutput('Este comando no se ejecuta en producción.')
            ->assertFailed();
    }

    public function test_la_demo_exige_la_plataforma_multiempresa(): void
    {
        // En las pruebas la plataforma multiempresa está apagada: la demo nunca toca la base principal
        $this->artisan('restaurante:demo', ['--correo' => 'demo@ejemplo.com', '--force' => true])
            ->expectsOutputToContain('active la plataforma multiempresa')
            ->assertFailed();
    }
}

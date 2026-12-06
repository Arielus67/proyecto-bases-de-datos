<?php

namespace Tests;

use App\Support\Preferencias;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // El idioma y la moneda de las páginas públicas viven en memoria: cada prueba empieza en español
        Preferencias::reiniciar();
    }
}

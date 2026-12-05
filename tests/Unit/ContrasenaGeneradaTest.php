<?php

namespace Tests\Unit;

use App\Http\Controllers\Plataforma\PersonalController;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

class ContrasenaGeneradaTest extends TestCase
{
    public function test_la_contrasena_generada_cumple_la_politica_y_no_se_repite(): void
    {
        $vistas = [];

        for ($i = 0; $i < 200; $i++) {
            $clave = PersonalController::contrasenaGenerada();

            $this->assertMatchesRegularExpression('/^[A-Za-z2-9]{4}-[A-Za-z2-9]{4}-[A-Za-z2-9]{4}$/', $clave);
            $this->assertDoesNotMatchRegularExpression('/[01OIlo]/', $clave, 'sin caracteres que se confunden');
            $this->assertTrue(Validator::make(['c' => $clave], ['c' => Password::defaults()])->passes(), $clave);
            $vistas[$clave] = true;
        }

        $this->assertCount(200, $vistas);
    }
}

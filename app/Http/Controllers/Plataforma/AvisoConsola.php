<?php

namespace App\Http\Controllers\Plataforma;

/** Motivo legible por el que la consola no hace una acción (se muestra tal cual al operador). */
class AvisoConsola extends \RuntimeException
{
    public function __construct(string $mensaje, public readonly bool $sinCupo = false)
    {
        parent::__construct($mensaje);
    }
}

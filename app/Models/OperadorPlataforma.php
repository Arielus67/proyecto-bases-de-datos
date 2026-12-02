<?php

namespace App\Models;

use App\Support\Inquilino;
use Illuminate\Foundation\Auth\User as Authenticatable;

/**
 * Quien administra la plataforma completa (el desarrollador): ve y gestiona todas las empresas.
 * Vive en la base central y usa su propio guard («plataforma»), separado de los empleados.
 */
class OperadorPlataforma extends Authenticatable
{
    protected $table = 'OPERADOR_PLATAFORMA';

    protected $primaryKey = 'id_operador';

    public $timestamps = false;

    protected $authPasswordName = 'contrasena_hash';

    protected $rememberTokenName = '';

    protected $fillable = ['nombre', 'correo', 'contrasena_hash', 'activo', 'ultimo_acceso'];

    protected $hidden = ['contrasena_hash'];

    protected $casts = [
        'activo' => 'boolean',
        'ultimo_acceso' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        return Inquilino::conexionCentral();
    }
}

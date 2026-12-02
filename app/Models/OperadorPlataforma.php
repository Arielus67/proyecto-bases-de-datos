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

    protected $hidden = ['contrasena_hash', 'dos_pasos_secreto', 'dos_pasos_paso'];

    protected $casts = [
        'activo' => 'boolean',
        'ultimo_acceso' => 'datetime',
        'dos_pasos_desde' => 'datetime',
        'fecha_creacion' => 'datetime',
    ];

    public function tieneDosPasos(): bool
    {
        return filled($this->dos_pasos_secreto);
    }

    /** ¿Es el único operador activo? No se puede desactivar ni quitarle el acceso. */
    public function esElUltimoActivo(): bool
    {
        return $this->activo && static::where('activo', 1)->where('id_operador', '<>', $this->id_operador)->doesntExist();
    }

    public function getConnectionName(): ?string
    {
        return Inquilino::conexionCentral();
    }
}

<?php

namespace App\Models;

use App\Support\Inquilino;
use Illuminate\Database\Eloquent\Model;

/**
 * A qué empresa pertenece cada correo (base central). El correo es único en toda la
 * plataforma: así el inicio de sesión sabe en qué base buscar la cuenta.
 */
class CuentaEmpresa extends Model
{
    protected $table = 'CUENTA_EMPRESA';

    protected $primaryKey = 'correo';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['correo', 'id_empresa', 'id_empleado'];

    public function getConnectionName(): ?string
    {
        return Inquilino::conexionCentral();
    }
}

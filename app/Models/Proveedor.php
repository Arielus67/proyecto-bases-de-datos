<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Proveedor extends Model
{
    protected $table = 'PROVEEDOR';

    protected $primaryKey = 'id_proveedor';

    public $timestamps = false;

    protected $fillable = [
        'nombre_proveedor',
        'identificacion',
        'nombre_contacto',
        'telefono',
        'correo',
        'direccion',
        'notas',
        'activo',
    ];

    public function insumos(): HasMany
    {
        return $this->hasMany(Insumo::class, 'id_proveedor', 'id_proveedor');
    }
}

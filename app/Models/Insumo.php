<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Insumo extends Model
{
    protected $table = 'INSUMO';

    protected $primaryKey = 'id_insumo';

    public $timestamps = false;

    protected $fillable = [
        'nombre_insumo',
        'unidad_medida',
        'stock_actual',
        'stock_minimo',
        'costo_unitario',
        'id_proveedor',
    ];

    public function proveedor(): BelongsTo
    {
        return $this->belongsTo(Proveedor::class, 'id_proveedor', 'id_proveedor');
    }
}
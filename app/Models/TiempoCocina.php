<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Minutos que esperó cada ronda de un pedido hasta pasar a EN_PREPARACION o a LISTO.
 * Antes vivía en MongoDB; ahora es la tabla TIEMPO_COCINA.
 */
class TiempoCocina extends Model
{
    protected $table = 'TIEMPO_COCINA';

    protected $primaryKey = 'id_tiempo';

    public $timestamps = false;

    protected $fillable = ['id_pedido', 'ronda', 'etapa', 'minutos_espera', 'id_empleado', 'fecha_hora'];

    protected $casts = ['fecha_hora' => 'datetime'];
}

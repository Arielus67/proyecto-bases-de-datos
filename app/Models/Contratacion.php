<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Contratación de un plan desde la página comercial, pagada con tarjeta en ONVO Pay.
 * Los montos se calculan en el servidor (App\Support\Cotizacion); nunca vienen del navegador.
 */
class Contratacion extends Model
{
    public const PENDIENTE = 'PENDIENTE';

    public const PAGADA = 'PAGADA';

    public const RECHAZADA = 'RECHAZADA';

    protected $table = 'CONTRATACION';

    protected $primaryKey = 'id_contratacion';

    public $timestamps = false;

    protected $fillable = [
        'numero_orden', 'plan', 'periodo', 'usuarios_extra', 'moneda', 'subtotal', 'iva', 'total',
        'nombre_restaurante', 'nombre_contacto', 'apellido_contacto', 'correo', 'telefono', 'provincia', 'direccion',
        'estado', 'autorizacion', 'id_transaccion', 'ultimos_digitos', 'respuesta_pasarela', 'entorno_pasarela', 'sesion_pasarela',
        'fecha_creacion', 'fecha_pago',
    ];

    protected $casts = [
        'usuarios_extra' => 'integer',
        'subtotal' => 'decimal:2',
        'iva' => 'decimal:2',
        'total' => 'decimal:2',
        'fecha_creacion' => 'datetime',
        'fecha_pago' => 'datetime',
    ];
}

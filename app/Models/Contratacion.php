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

    /** Contratación de una empresa nueva o renovación (o cambio de plan) de una existente */
    public const NUEVA = 'NUEVA';

    public const RENOVACION = 'RENOVACION';

    /** Pagada antes de la plataforma multiempresa: no crea empresa */
    public const PREVIA = 'PREVIA';

    /** Pasarela de pago: tarjeta en colones (ONVO) o PayPal en dólares. */
    public const ONVO = 'ONVO';

    public const PAYPAL = 'PAYPAL';

    protected $table = 'CONTRATACION';

    protected $primaryKey = 'id_contratacion';

    public $timestamps = false;

    protected $fillable = [
        'numero_orden', 'plan', 'periodo', 'usuarios_extra', 'moneda', 'pasarela', 'idioma', 'subtotal', 'iva', 'total',
        'nombre_restaurante', 'nombre_contacto', 'apellido_contacto', 'correo', 'telefono', 'pais', 'provincia', 'direccion',
        'estado', 'autorizacion', 'id_transaccion', 'ultimos_digitos', 'respuesta_pasarela', 'entorno_pasarela', 'sesion_pasarela',
        'fecha_creacion', 'fecha_pago', 'tipo', 'id_empresa',
    ];

    protected $casts = [
        'usuarios_extra' => 'integer',
        'subtotal' => 'decimal:2',
        'iva' => 'decimal:2',
        'total' => 'decimal:2',
        'fecha_creacion' => 'datetime',
        'fecha_pago' => 'datetime',
        'id_empresa' => 'integer',
    ];

    /** Vive en la base central: la ven igual la página comercial y cualquier empresa. */
    public function getConnectionName(): ?string
    {
        return \App\Support\Inquilino::conexionCentral();
    }

    public function empresa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(EmpresaCliente::class, 'id_empresa', 'id_empresa');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Bitácora de eventos de la operación (pedido creado, entregado, cobrado, turno cerrado...).
 * Antes vivía en MongoDB; ahora es la tabla BITACORA_EVENTO.
 */
class BitacoraEvento extends Model
{
    protected $table = 'BITACORA_EVENTO';

    protected $primaryKey = 'id_evento';

    public $timestamps = false;

    protected $fillable = ['evento', 'detalles', 'id_empleado', 'fecha_hora'];

    protected $casts = ['fecha_hora' => 'datetime'];

    /**
     * Registra un evento. La bitácora es informativa: si falla, la operación principal
     * (que ya quedó confirmada en su procedimiento) no se revierte; solo se deja aviso en el log.
     */
    public static function registrar(string $evento, string $detalles, ?int $idEmpleado = null): void
    {
        try {
            static::create([
                'evento'      => Str::limit($evento, 40, ''),
                'detalles'    => Str::limit($detalles, 500, ''),
                'id_empleado' => $idEmpleado ?? auth()->id(),
                'fecha_hora'  => now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar el evento en la bitácora', ['evento' => $evento, 'error' => $e->getMessage()]);
        }
    }

    public function empleado(): BelongsTo
    {
        return $this->belongsTo(Empleado::class, 'id_empleado', 'id_empleado');
    }
}

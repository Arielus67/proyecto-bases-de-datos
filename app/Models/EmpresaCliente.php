<?php

namespace App\Models;

use App\Support\Inquilino;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Empresa cliente de la plataforma (base central). Cada una tiene su propia base de datos
 * (base_datos) con el mismo esquema de RestauranteDB, su plan y la fecha en que vence.
 */
class EmpresaCliente extends Model
{
    public const CREANDO = 'CREANDO';

    public const ACTIVA = 'ACTIVA';

    public const SUSPENDIDA = 'SUSPENDIDA';

    /** Desactivada a pedido (cierre del local, baja voluntaria). Conserva sus datos. */
    public const INACTIVA = 'INACTIVA';

    /** Eliminación lógica: deja de aparecer y nadie entra, pero su base y sus pagos se conservan. */
    public const ELIMINADA = 'ELIMINADA';

    /** Estados de la vigencia del plan */
    public const VIGENTE = 'vigente';

    public const EN_GRACIA = 'gracia';

    public const VENCIDA = 'vencida';

    protected $table = 'EMPRESA_CLIENTE';

    protected $primaryKey = 'id_empresa';

    public $timestamps = false;

    protected $fillable = [
        'nombre', 'base_datos', 'plan', 'periodo', 'usuarios_extra', 'estado', 'vence_en', 'configurada', 'fecha_creacion',
        'motivo_estado', 'bloqueado_hasta', 'eliminada_en',
    ];

    protected $casts = [
        'usuarios_extra' => 'integer',
        'configurada' => 'boolean',
        'vence_en' => 'immutable_date',
        'fecha_creacion' => 'datetime',
        'bloqueado_hasta' => 'datetime',
        'eliminada_en' => 'datetime',
    ];

    public function getConnectionName(): ?string
    {
        return Inquilino::conexionCentral();
    }

    /** vigente, gracia (venció hace menos de los días de gracia) o vencida (solo lectura). */
    public function vigencia(): string
    {
        if ($this->vence_en === null) {
            return self::VIGENTE;
        }

        $hoy = CarbonImmutable::today();

        if ($hoy->lessThanOrEqualTo($this->vence_en)) {
            return self::VIGENTE;
        }

        return $hoy->lessThanOrEqualTo($this->finGracia()) ? self::EN_GRACIA : self::VENCIDA;
    }

    public function finGracia(): ?CarbonImmutable
    {
        return $this->vence_en?->addDays((int) config('restaurante.multiempresa.dias_gracia', 7));
    }

    /** Días que faltan para el vencimiento (negativo si ya venció); null si no vence. */
    public function diasParaVencer(): ?int
    {
        return $this->vence_en === null ? null : (int) CarbonImmutable::today()->diffInDays($this->vence_en, false);
    }

    /** Bloqueo temporal vigente (acceso cerrado hasta esa fecha y hora). */
    public function bloqueada(): bool
    {
        return $this->bloqueado_hasta !== null && $this->bloqueado_hasta->isFuture();
    }

    /**
     * Por qué el personal no puede entrar ahora (null si puede). Lo usan el inicio de sesión y
     * cada petición con sesión abierta, así que cerrar el acceso surte efecto de inmediato.
     */
    public function motivoSinAcceso(): ?string
    {
        return match (true) {
            $this->estado === self::SUSPENDIDA => 'La cuenta de este restaurante está suspendida. Escríbanos para reactivarla.',
            $this->estado === self::INACTIVA => 'Este restaurante está desactivado. Escríbanos si necesita volver a usarlo.',
            $this->estado === self::ELIMINADA, $this->estado === self::CREANDO => 'La empresa de esta cuenta no está disponible.',
            $this->estado !== self::ACTIVA => 'La empresa de esta cuenta no está disponible.',
            $this->bloqueada() => 'El acceso a este restaurante está bloqueado hasta el ' . $this->bloqueado_hasta->format('d/m/Y H:i') . '.',
            default => null,
        };
    }

    /**
     * Situación para la consola: creando, eliminada, suspendida, inactiva, bloqueada o, si está
     * activa, la vigencia del plan (vigente, gracia, vencida).
     */
    public function situacion(): string
    {
        return match (true) {
            $this->estado === self::CREANDO => 'creando',
            $this->estado === self::ELIMINADA => 'eliminada',
            $this->estado === self::SUSPENDIDA => 'suspendida',
            $this->estado === self::INACTIVA => 'inactiva',
            $this->bloqueada() => 'bloqueada',
            default => $this->vigencia(),
        };
    }

    public function nombrePlan(): string
    {
        return (string) (config("planes.lista.{$this->plan}.nombre") ?? ucfirst((string) $this->plan));
    }
}

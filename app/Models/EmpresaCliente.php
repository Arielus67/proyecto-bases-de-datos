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

    /** Estados de la vigencia del plan */
    public const VIGENTE = 'vigente';

    public const EN_GRACIA = 'gracia';

    public const VENCIDA = 'vencida';

    protected $table = 'EMPRESA_CLIENTE';

    protected $primaryKey = 'id_empresa';

    public $timestamps = false;

    protected $fillable = [
        'nombre', 'base_datos', 'plan', 'periodo', 'usuarios_extra', 'estado', 'vence_en', 'configurada', 'fecha_creacion',
    ];

    protected $casts = [
        'usuarios_extra' => 'integer',
        'configurada' => 'boolean',
        'vence_en' => 'immutable_date',
        'fecha_creacion' => 'datetime',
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

    public function nombrePlan(): string
    {
        return (string) (config("planes.lista.{$this->plan}.nombre") ?? ucfirst((string) $this->plan));
    }
}

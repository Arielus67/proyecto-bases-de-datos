<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Facades\DB;

class Empleado extends Authenticatable
{
    protected $table = 'EMPLEADO';

    protected $primaryKey = 'id_empleado';

    public $timestamps = false;

    protected $authPasswordName = 'contrasena_hash';

    protected $rememberTokenName = '';

    protected $hidden = [
        'contrasena_hash',
    ];

    public const PANTALLAS_DE_INICIO = [
        'dashboard.ver' => 'admin.dashboard',
        'mesero.usar' => 'mesero.index',
        'cocina.usar' => 'cocina.index',
        'caja.usar' => 'caja.index',
        'venta_rapida.usar' => 'venta-rapida.index',
        'comandera.usar' => 'comandera.index',
        'pedidos.ver' => 'admin.pedidos.index',
        'facturas.ver' => 'admin.facturas.index',
        'productos.ver' => 'admin.productos.index',
        'insumos.ver' => 'admin.insumos.index',
        'proveedores.ver' => 'admin.proveedores.index',
        'empleados.ver' => 'admin.empleados.index',
        'roles.ver' => 'admin.roles.index',
        'reportes.ver' => 'admin.reportes.ventas',
        'respaldos.ver' => 'admin.respaldos.index',
    ];

    private ?array $permisosCargados = null;

    public function rol(): BelongsTo
    {
        return $this->belongsTo(Rol::class, 'id_rol', 'id_rol');
    }

    public function mesero(): HasOne
    {
        return $this->hasOne(Mesero::class, 'id_empleado', 'id_empleado');
    }

    public function cocinero(): HasOne
    {
        return $this->hasOne(Cocinero::class, 'id_empleado', 'id_empleado');
    }

    public function cajero(): HasOne
    {
        return $this->hasOne(Cajero::class, 'id_empleado', 'id_empleado');
    }

    public function sesionActiva(): HasOne
    {
        return $this->hasOne(SesionActiva::class, 'id_empleado', 'id_empleado');
    }

    public function permisos(): array
    {
        return $this->permisosCargados ??= DB::connection()
            ->table('vw_permisos_empleado')
            ->where('id_empleado', $this->id_empleado)
            ->pluck('clave')
            ->all();
    }

    public function tienePermiso(string $clave): bool
    {
        // El permiso tiene que estar en el rol y en el plan contratado por la empresa
        return (bool) $this->activo
            && in_array($clave, $this->permisos(), true)
            && \App\Support\PlanEmpresa::permite($clave);
    }

    public function rutaInicio(): ?string
    {
        $pantallas = self::PANTALLAS_DE_INICIO;

        // Soda o cafetería: la caja abre en la venta rápida
        if (\App\Support\Modalidad::esMostrador()) {
            $pantallas = ['dashboard.ver' => 'admin.dashboard', 'venta_rapida.usar' => 'venta-rapida.index'] + $pantallas;
        }

        $permitidas = array_filter($pantallas, fn ($ruta, $permiso) => $this->tienePermiso($permiso), ARRAY_FILTER_USE_BOTH);

        // Primero las pantallas que la modalidad de servicio usa (sin pantalla de cocina, el cocinero va a la comandera)
        foreach ($permitidas as $ruta) {
            if (\App\Support\Modalidad::pantallaVisible($ruta)) {
                return route($ruta);
            }
        }

        return $permitidas === [] ? null : route(reset($permitidas));
    }
}

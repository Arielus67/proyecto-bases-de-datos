<?php

namespace App\Support\Plataforma;

use App\Models\EmpresaCliente;
use App\Models\Rol;
use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use App\Support\SesionUnica;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Datos de todos los restaurantes para la consola. Cada restaurante tiene su propia base, así
 * que se recorre cada una UNA sola vez por petición (personal, roles y sesiones en tres
 * consultas) y de ahí salen los listados de restaurantes, usuarios y sesiones.
 */
final class DirectorioPlataforma
{
    /** @var array<int, array> resumen por id_empresa (memoria de la petición) */
    private static array $resumenes = [];

    public static function olvidar(?int $idEmpresa = null): void
    {
        if ($idEmpresa === null) {
            self::$resumenes = [];
        } else {
            unset(self::$resumenes[$idEmpresa]);
        }
    }

    /** Restaurantes con su resumen; los eliminados solo si se piden. */
    public static function empresas(bool $conEliminadas = false): Collection
    {
        return EmpresaCliente::query()
            ->when(! $conEliminadas, fn ($q) => $q->where('estado', '<>', EmpresaCliente::ELIMINADA))
            ->orderBy('nombre')
            ->get()
            ->map(fn (EmpresaCliente $empresa) => self::resumen($empresa));
    }

    /**
     * Resumen de un restaurante: situación, personal, propietarios (administradores), sesiones,
     * última actividad, valor mensual del plan y si su base responde.
     */
    public static function resumen(EmpresaCliente $empresa): array
    {
        if (isset(self::$resumenes[$empresa->id_empresa])) {
            return self::$resumenes[$empresa->id_empresa];
        }

        $personal = collect();
        $error = null;

        if (! in_array($empresa->estado, [EmpresaCliente::CREANDO], true)) {
            try {
                $personal = self::leerPersonal($empresa);
            } catch (Throwable $e) {
                $error = $e->getMessage();
            }
        }

        $activos = $personal->where('activo', true);
        $sesiones = $personal->pluck('sesion')->filter();
        $actividad = $personal->map(fn ($p) => $p['sesion']->ultima_actividad ?? $p['ultimo_acceso'])->filter()->max();

        return self::$resumenes[$empresa->id_empresa] = [
            'empresa' => $empresa,
            'situacion' => $error !== null ? 'inaccesible' : $empresa->situacion(),
            'personal' => $personal,
            'usuarios' => $error !== null || $empresa->estado === EmpresaCliente::CREANDO ? null : $activos->count(),
            'empleados' => $personal->count(),
            'bloqueados' => $personal->where('estado', 'bloqueado')->count(),
            'propietarios' => $personal->where('grupo', 'administrador')->where('activo', true)->values(),
            'sesiones' => $sesiones->where('vigente', true)->count(),
            'ultima_actividad' => $actividad ? Carbon::parse($actividad) : null,
            'limite' => array_sum(PlanEmpresa::incluidos($empresa)) + $empresa->usuarios_extra,
            'mensual' => self::valorMensual($empresa),
            'error' => $error,
        ];
    }

    /** Todas las cuentas del personal de todos los restaurantes (no eliminados). */
    public static function usuarios(?Collection $resumenes = null): Collection
    {
        return ($resumenes ?? self::empresas())->flatMap(fn (array $r) => $r['personal'])->values();
    }

    /** Sesiones abiertas (registradas en SESION_ACTIVA) de todos los restaurantes. */
    public static function sesiones(?Collection $resumenes = null): Collection
    {
        return self::usuarios($resumenes)->filter(fn ($p) => $p['sesion'] !== null)->values();
    }

    /** Una cuenta concreta (empresa + empleado) con el mismo formato que los listados. */
    public static function usuario(EmpresaCliente $empresa, int $idEmpleado): ?array
    {
        return self::resumen($empresa)['personal']->firstWhere('id', $idEmpleado);
    }

    /** Valor mensual del plan sin IVA (los anuales se prorratean); la empresa principal no paga. */
    public static function valorMensual(EmpresaCliente $empresa): float
    {
        if (Inquilino::esPrincipal($empresa)) {
            return 0.0;
        }

        $plan = (array) config("planes.lista.{$empresa->plan}", []);
        $mensual = $empresa->periodo === 'anual'
            ? (float) ($plan['anual'] ?? 0) / 12
            : (float) ($plan['mensual'] ?? 0);

        return $mensual + $empresa->usuarios_extra * (float) ($plan['usuario_extra'] ?? 0);
    }

    private static function leerPersonal(EmpresaCliente $empresa): Collection
    {
        $estados = EstadoCuenta::deEmpresa((int) $empresa->id_empresa);
        $minutos = SesionUnica::minutosInactividad();

        [$empleados, $roles, $sesiones] = Inquilino::conEmpresa($empresa, fn () => [
            DB::table('EMPLEADO')->orderBy('apellido')->orderBy('nombre')
                ->get(['id_empleado', 'nombre', 'apellido', 'correo', 'id_rol', 'fecha_ingreso', 'activo']),
            Rol::with('permisos')->get()->keyBy('id_rol'),
            DB::table('SESION_ACTIVA')->get(['id_sesion', 'id_empleado', 'direccion_ip', 'navegador', 'fecha_inicio', 'ultima_actividad'])->keyBy('id_empleado'),
        ]);

        return $empleados->map(function ($e) use ($empresa, $estados, $roles, $sesiones, $minutos) {
            $rol = $roles->get($e->id_rol);
            $estado = $estados->get($e->id_empleado);
            $bloqueada = EstadoCuenta::bloqueada($estado);
            $sesion = $sesiones->get($e->id_empleado);

            if ($sesion) {
                $sesion->vigente = Carbon::parse($sesion->ultima_actividad)->greaterThanOrEqualTo(now()->subMinutes($minutos));
                $sesion->dispositivo = Dispositivo::describir($sesion->navegador);
            }

            return [
                'empresa' => $empresa,
                'id' => (int) $e->id_empleado,
                'nombre' => $e->nombre,
                'apellido' => $e->apellido,
                'nombre_completo' => trim($e->nombre . ' ' . $e->apellido),
                'correo' => $e->correo,
                'activo' => (bool) $e->activo,
                'fecha_ingreso' => $e->fecha_ingreso ? Carbon::parse($e->fecha_ingreso) : null,
                'id_rol' => (int) $e->id_rol,
                'rol' => $rol?->nombre_rol ?? '—',
                'grupo' => PlanEmpresa::grupoDeRol($rol),
                'estado' => $bloqueada ? 'bloqueado' : ((bool) $e->activo ? 'activo' : 'inactivo'),
                'bloqueo' => $bloqueada ? $estado : null,
                'ultimo_acceso' => $estado?->ultimo_acceso ? Carbon::parse($estado->ultimo_acceso) : null,
                'ultima_ip' => $estado->ultima_ip ?? null,
                'sesion' => $sesion,
            ];
        });
    }
}

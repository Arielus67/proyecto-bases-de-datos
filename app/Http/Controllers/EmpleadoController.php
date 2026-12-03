<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\Estacion;
use App\Models\Rol;
use App\Support\Inquilino;
use App\Support\Jerarquia;
use App\Support\PlanEmpresa;
use App\Support\SesionUnica;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/**
 * Empleados y su subclase (MESERO, COCINERO o CAJERO según el rol).
 * EMPLEADO y su subclase se escriben con sp_empleado_insertar / actualizar en una sola
 * transacción dentro del procedimiento, así nunca queda un empleado "a medias".
 * La contraseña se guarda como hash bcrypt; el texto plano no se almacena nunca.
 */
class EmpleadoController extends Controller
{
    public function index()
    {
        $items = Empleado::with(['rol', 'mesero', 'cocinero.estacion', 'cajero', 'sesionActiva'])
            ->orderBy('apellido')
            ->orderBy('nombre')
            ->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['nombre', 'apellido', 'correo', 'rol.nombre_rol']))
                ->paginate(15)->withQueryString();

        // Quiénes tienen la verificación en dos pasos activa (para mostrar «Restablecer»)
        $conDosPasos = \App\Support\DosPasos::disponible()
            ? \Illuminate\Support\Facades\DB::table(\App\Support\DosPasos::TABLA)->whereIn('id_empleado', $items->pluck('id_empleado'))->pluck('id_empleado')->all()
            : [];

        return view('admin.empleados.index', compact('items', 'conDosPasos'));
    }

    public function cerrarSesion(Request $request, $id)
    {
        $empleado = Empleado::findOrFail($id);
        $this->exigirManejable($request, $empleado);

        if ((int) $empleado->id_empleado === (int) $request->user()->id_empleado) {
            return back()->with('error', 'Para cerrar tu propia sesión usa el botón «Salir».');
        }

        return $this->intentar(
            fn () => SesionUnica::cerrar((int) $empleado->id_empleado),
            'Se cerró la sesión de ' . $empleado->nombre . ' ' . $empleado->apellido . '. Ya puede volver a entrar.',
            'admin.empleados.index'
        );
    }

    public function create(Request $request)
    {
        return view('admin.empleados.form', ['item' => null] + $this->catalogos($request));
    }

    public function store(Request $request)
    {
        [$datos, $tipo, $extra] = $this->validar($request);

        if ($request->boolean('activo') && ($motivo = PlanEmpresa::motivoSinCupo(Rol::with('permisos')->find($datos['id_rol'])))) {
            return back()->withInput()->with('error', $motivo);
        }

        return $this->intentar(function () use ($request, $datos, $tipo, $extra) {
            $campos = [
                'nombre'          => $datos['nombre'],
                'apellido'        => $datos['apellido'],
                'correo'          => $datos['correo'],
                'contrasena_hash' => Hash::make($datos['contrasena']),
                'id_rol'          => $datos['id_rol'],
                'activo'          => $request->boolean('activo'),
            ];

            if (Sp::disponibles()) {
                // El procedimiento crea el empleado y su subclase en una sola transacción
                Sp::insertar('sp_empleado_insertar', $campos + $this->parametrosPuesto($tipo, $extra), 'id_empleado');
                $this->registrarCuentas();

                return;
            }

            DB::transaction(function () use ($campos, $tipo, $extra) {
                $id = DB::table('EMPLEADO')->insertGetId($campos + ['fecha_ingreso' => now()->toDateTimeString()], 'id_empleado');
                $this->guardarSubclaseSinProcedimientos($id, $tipo, $extra);
            });
        }, 'Empleado creado correctamente.', 'admin.empleados.index');
    }

    public function edit(Request $request, $id)
    {
        $item = Empleado::with(['rol', 'mesero', 'cocinero', 'cajero'])->findOrFail($id);
        $this->exigirManejable($request, $item);

        return view('admin.empleados.form', ['item' => $item] + $this->catalogos($request));
    }

    public function update(Request $request, $id)
    {
        $empleado = Empleado::with('rol')->findOrFail($id);
        $this->exigirManejable($request, $empleado);
        [$datos, $tipo, $extra] = $this->validar($request, $id);

        if ($request->boolean('activo') && ($motivo = PlanEmpresa::motivoSinCupo(Rol::with('permisos')->find($datos['id_rol']), (int) $empleado->id_empleado))) {
            return back()->withInput()->with('error', $motivo);
        }

        // Si cambia la contraseña, el rol o se desactiva, las sesiones abiertas de esa persona se cierran
        $cambiaAcceso = filled($datos['contrasena'] ?? null)
            || (int) $datos['id_rol'] !== (int) $empleado->id_rol
            || ! $request->boolean('activo');
        $esUnoMismo = (int) $empleado->id_empleado === (int) $request->user()->id_empleado;

        $resultado = $this->intentar(function () use ($request, $empleado, $datos, $tipo, $extra) {
            $campos = [
                'nombre'          => $datos['nombre'],
                'apellido'        => $datos['apellido'],
                'correo'          => $datos['correo'],
                'contrasena_hash' => empty($datos['contrasena']) ? null : Hash::make($datos['contrasena']),
                'id_rol'          => $datos['id_rol'],
                'activo'          => $request->boolean('activo'),
            ];

            if (Sp::disponibles()) {
                Sp::ejecutar('sp_empleado_actualizar', ['id_empleado' => $empleado->id_empleado] + $campos + $this->parametrosPuesto($tipo, $extra));
                $this->registrarCuentas();

                return;
            }

            DB::transaction(function () use ($empleado, $campos, $tipo, $extra) {
                DB::table('EMPLEADO')->where('id_empleado', $empleado->id_empleado)->update(array_filter($campos, fn ($valor) => $valor !== null));
                $this->guardarSubclaseSinProcedimientos($empleado->id_empleado, $tipo, $extra);
            });
        }, 'Empleado actualizado correctamente.', 'admin.empleados.index');

        if ($cambiaAcceso && ! $esUnoMismo && ! session()->has('error')) {
            try {
                SesionUnica::cerrar((int) $empleado->id_empleado);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('No se pudo cerrar la sesión tras cambiar el acceso', ['error' => $e->getMessage()]);
            }
        }

        return $resultado;
    }

    public function destroy(Request $request, $id)
    {
        $this->exigirManejable($request, Empleado::with('rol')->findOrFail($id));

        return $this->intentar(
            function () use ($id) {
                Sp::ejecutar('sp_empleado_eliminar', ['id_empleado' => (int) $id]);
                $this->registrarCuentas();
            },
            'Empleado eliminado correctamente.',
            'admin.empleados.index'
        );
    }

    /** Plataforma multiempresa: los correos de la empresa quedan registrados en la base central. */
    private function registrarCuentas(): void
    {
        try {
            Inquilino::sincronizarCuentas();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('No se pudieron registrar los correos de la empresa en la base central', ['error' => $e->getMessage()]);
        }
    }

    /** 403 si la persona tiene permisos que quien edita no tiene (p. ej. cambiar el ID en la dirección). */
    private function exigirManejable(Request $request, Empleado $empleado): void
    {
        abort_unless(Jerarquia::puedeManejarEmpleado($request->user(), $empleado), 403, Jerarquia::mensajeEmpleado());
    }

    private function catalogos(Request $request): array
    {
        // Solo los roles que quien edita puede asignar
        $roles = Rol::with('permisos')->whereIn('id_rol', Jerarquia::rolesAsignables($request->user()))->orderBy('nombre_rol')->get();

        return [
            'roles'      => $roles->pluck('nombre_rol', 'id_rol'),
            'puestos'    => $roles->mapWithKeys(fn (Rol $rol) => [$rol->id_rol => $rol->puestoOperativo()]),
            'estaciones' => Estacion::orderBy('nombre_estacion')->pluck('nombre_estacion', 'id_estacion'),
        ];
    }

    private function tipoDeRol($idRol): ?string
    {
        return Rol::with('permisos')->find($idRol)?->puestoOperativo();
    }

    private function validar(Request $request, $id = null): array
    {
        $datos = $request->validate([
            'nombre'     => ['required', 'string', 'max:50'],
            'apellido'   => ['required', 'string', 'max:50'],
            'correo'     => ['required', 'email', 'max:100', Rule::unique('EMPLEADO', 'correo')->ignore($id, 'id_empleado'), function (string $atributo, mixed $valor, \Closure $fallar) {
                // El correo identifica la cuenta en toda la plataforma (inicio de sesión multiempresa)
                if (Inquilino::correoEnOtraEmpresa((string) $valor)) {
                    $fallar('Ese correo ya se usa en otra cuenta. Use un correo distinto.');
                }
            }],
            'contrasena' => [$id ? 'nullable' : 'required', 'string', \Illuminate\Validation\Rules\Password::defaults()],
            'id_rol'     => ['required', 'integer', 'exists:ROL,id_rol', function (string $atributo, mixed $valor, \Closure $fallar) use ($request) {
                if (! in_array((int) $valor, Jerarquia::rolesAsignables($request->user()), true)) {
                    $fallar('No puede asignar un rol con permisos que usted no tiene.');
                }
            }],
        ]);

        $tipo = $this->tipoDeRol($datos['id_rol']);

        $extra = match ($tipo) {
            Rol::MESERO => $request->validate([
                'zona_asignada' => ['required', 'string', 'max:50'],
            ]),
            Rol::COCINERO => $request->validate([
                'id_estacion'  => ['required', 'integer', 'exists:ESTACION,id_estacion'],
                'especialidad' => ['required', 'string', 'max:50'],
            ]),
            Rol::CAJERO => $request->validate([
                'codigo_caja' => ['required', 'string', 'max:20', Rule::unique('CAJERO', 'codigo_caja')->ignore($id, 'id_empleado')],
            ]),
            default => [],
        };

        return [$datos, $tipo, $extra];
    }

    /** Parámetros p_puesto, p_zona_asignada... de sp_empleado_insertar / sp_empleado_actualizar. */
    private function parametrosPuesto(?string $tipo, array $extra): array
    {
        return [
            'puesto'        => match ($tipo) {
                Rol::MESERO   => 'MESERO',
                Rol::COCINERO => 'COCINERO',
                Rol::CAJERO   => 'CAJERO',
                default       => null,
            },
            'zona_asignada' => $extra['zona_asignada'] ?? null,
            'id_estacion'   => isset($extra['id_estacion']) ? (int) $extra['id_estacion'] : null,
            'especialidad'  => $extra['especialidad'] ?? null,
            'codigo_caja'   => $extra['codigo_caja'] ?? null,
        ];
    }

    /** Pruebas automáticas (SQLite, sin procedimientos). */
    private function guardarSubclaseSinProcedimientos(int $idEmpleado, ?string $tipo, array $extra): void
    {
        foreach (['MESERO', 'COCINERO', 'CAJERO'] as $tabla) {
            DB::table($tabla)->where('id_empleado', $idEmpleado)->delete();
        }

        match ($tipo) {
            Rol::MESERO   => DB::table('MESERO')->insert(['id_empleado' => $idEmpleado, 'zona_asignada' => $extra['zona_asignada']]),
            Rol::COCINERO => DB::table('COCINERO')->insert(['id_empleado' => $idEmpleado, 'id_estacion' => $extra['id_estacion'], 'especialidad' => $extra['especialidad']]),
            Rol::CAJERO   => DB::table('CAJERO')->insert(['id_empleado' => $idEmpleado, 'codigo_caja' => $extra['codigo_caja']]),
            default       => null,
        };
    }
}

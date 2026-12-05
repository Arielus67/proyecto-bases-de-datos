<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RestablecerContrasenaController;
use App\Models\CuentaEmpresa;
use App\Models\Empleado;
use App\Models\EmpresaCliente;
use App\Models\Estacion;
use App\Models\Rol;
use App\Support\BitacoraPlataforma;
use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use App\Support\Plataforma\DirectorioPlataforma;
use App\Support\Plataforma\EstadoCuenta;
use App\Support\Plataforma\SesionesPlataforma;
use App\Support\SesionUnica;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Cuentas del personal de cualquier restaurante desde la consola: crear, ver, editar (con su
 * rol), activar o desactivar, bloquear por un tiempo, cerrar su sesión, generar el enlace de
 * contraseña, restablecer la contraseña y eliminar. Usa los mismos procedimientos que el panel del restaurante
 * (sp_empleado_insertar / actualizar / eliminar), que protegen las relaciones y al último
 * administrador. Las cuentas de la consola (operadores) no se tocan desde aquí.
 */
class PersonalController extends Controller
{
    public function store(Request $request, EmpresaCliente $empresa)
    {
        $this->exigirDisponible($empresa);

        $datos = $request->validateWithBag('personal', $this->reglas(nueva: true), [], $this->atributos());
        $correo = Str::lower(trim($datos['correo']));

        try {
            $resultado = Inquilino::conEmpresa($empresa, function () use ($request, $datos, $correo) {
                [$rol, $puesto] = $this->rolYPuesto($datos, null, 'personal');

                if (! $request->boolean('ignorar_limite') && ($motivo = PlanEmpresa::motivoSinCupo($rol))) {
                    throw ValidationException::withMessages(['id_rol' => $this->motivoConsola($motivo) . ' Marque «Agregar aunque pase el límite» para hacerlo de todos modos.'])->errorBag('personal');
                }

                $id = Sp::insertar('sp_empleado_insertar', [
                    'nombre' => trim($datos['nombre']),
                    'apellido' => trim($datos['apellido']),
                    'correo' => $correo,
                    'contrasena_hash' => Hash::make(filled($datos['contrasena'] ?? null) ? $datos['contrasena'] : Str::random(64)),
                    'id_rol' => $rol->id_rol,
                    'activo' => true,
                ] + $this->parametrosPuesto($puesto, $datos), 'id_empleado');

                Inquilino::sincronizarCuentas();

                $empleado = Empleado::find($id);
                $enlace = blank($datos['contrasena'] ?? null) && $empleado
                    ? RestablecerContrasenaController::enlace($empleado, now()->addDays((int) config('restaurante.multiempresa.dias_enlace_bienvenida', 7)))
                    : null;

                return ['id' => (int) $id, 'rol' => $rol->nombre_rol, 'enlace' => $enlace];
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'No se pudo agregar: ' . $this->mensajeSql($e));
        }

        $nombre = trim($datos['nombre'] . ' ' . $datos['apellido']);
        BitacoraPlataforma::registrar('personal_agregado', "{$nombre} ({$correo}) agregado a «{$empresa->nombre}» como {$resultado['rol']}" . ($request->boolean('ignorar_limite') ? ', pasando el límite del plan' : '') . '.',
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $resultado['id']), despues: ['Nombre' => $nombre, 'Correo' => $correo, 'Rol' => $resultado['rol']]);

        $redireccion = redirect()->route('plataforma.empresas.show', $empresa)->with('success', "{$nombre} ya forma parte del personal de «{$empresa->nombre}».");

        return $resultado['enlace']
            ? $redireccion->with('enlace', ['titulo' => "Enlace para que {$nombre} cree su contraseña", 'url' => $resultado['enlace'], 'correo' => $correo])
            : $redireccion;
    }

    public function show(EmpresaCliente $empresa, int $empleado)
    {
        $usuario = DirectorioPlataforma::usuario($empresa, $empleado);
        abort_if($usuario === null, 404);

        $detalle = Inquilino::conEmpresa($empresa, fn () => [
            'roles' => Rol::with('permisos')->orderBy('nombre_rol')->get()
                ->map(fn (Rol $r) => ['id' => $r->id_rol, 'nombre' => $r->nombre_rol, 'puesto' => $r->puestoOperativo(), 'grupo' => PlanEmpresa::grupoDeRol($r)]),
            'estaciones' => Estacion::orderBy('nombre_estacion')->pluck('nombre_estacion', 'id_estacion'),
            'puesto' => [
                'zona_asignada' => DB::table('MESERO')->where('id_empleado', $empleado)->value('zona_asignada'),
                'id_estacion' => DB::table('COCINERO')->where('id_empleado', $empleado)->value('id_estacion'),
                'especialidad' => DB::table('COCINERO')->where('id_empleado', $empleado)->value('especialidad'),
                'codigo_caja' => DB::table('CAJERO')->where('id_empleado', $empleado)->value('codigo_caja'),
            ],
            'actividad' => DB::table('BITACORA_EVENTO')->where('id_empleado', $empleado)->orderByDesc('id_evento')->limit(15)->get(),
        ]);

        return view('plataforma.usuario', $detalle + [
            'cliente' => $empresa,
            'usuario' => $usuario,
            'bitacora' => BitacoraPlataforma::recientes(20, null, $this->idUsuario($empresa, $empleado)),
            'gruposPlan' => config('planes.roles'),
        ]);
    }

    /** Datos permitidos (nombre, apellidos, correo) y el rol con los datos de su puesto. */
    public function update(Request $request, EmpresaCliente $empresa, int $empleado)
    {
        $this->exigirDisponible($empresa);
        $datos = $request->validate($this->reglas(nueva: false, ignorar: $empleado, empresa: $empresa), [], $this->atributos());
        $correo = Str::lower(trim($datos['correo']));

        try {
            [$antes, $despues, $cambioRol] = Inquilino::conEmpresa($empresa, function () use ($request, $datos, $correo, $empleado) {
                $cuenta = Empleado::with('rol.permisos')->findOrFail($empleado);
                [$rol, $puesto] = $this->rolYPuesto($datos, $empleado, 'default');

                if ($cuenta->activo && (int) $rol->id_rol !== (int) $cuenta->id_rol && ! $request->boolean('ignorar_limite')
                    && ($motivo = PlanEmpresa::motivoSinCupo($rol, $cuenta->id_empleado))) {
                    throw ValidationException::withMessages(['id_rol' => $this->motivoConsola($motivo) . ' Marque «Aunque pase el límite» para cambiarlo de todos modos.']);
                }

                $antes = ['Nombre' => $cuenta->nombre, 'Apellidos' => $cuenta->apellido, 'Correo' => $cuenta->correo, 'Rol' => $cuenta->rol?->nombre_rol];

                // El procedimiento mantiene la subclase del puesto y protege al último administrador
                Sp::ejecutar('sp_empleado_actualizar', [
                    'id_empleado' => $cuenta->id_empleado,
                    'nombre' => trim($datos['nombre']),
                    'apellido' => trim($datos['apellido']),
                    'correo' => $correo,
                    'contrasena_hash' => null,
                    'id_rol' => $rol->id_rol,
                    'activo' => (bool) $cuenta->activo,
                ] + $this->parametrosPuesto($puesto, $datos));

                Inquilino::sincronizarCuentas();

                // Cambiar el rol o el correo cambia el acceso: se cierra la sesión abierta
                if ((int) $rol->id_rol !== (int) $cuenta->id_rol || $correo !== Str::lower($cuenta->correo)) {
                    SesionUnica::cerrar((int) $cuenta->id_empleado);
                }

                return [$antes, ['Nombre' => trim($datos['nombre']), 'Apellidos' => trim($datos['apellido']), 'Correo' => $correo, 'Rol' => $rol->nombre_rol], (int) $rol->id_rol !== (int) $cuenta->id_rol];
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'No se pudo guardar: ' . $this->mensajeSql($e));
        }

        $cambios = array_diff_assoc($despues, $antes);

        if ($cambios === []) {
            return back()->with('success', 'No había cambios que guardar.');
        }

        BitacoraPlataforma::registrar($cambioRol ? 'rol_cambiado' : 'personal_editado',
            "{$despues['Nombre']} {$despues['Apellidos']} ({$correo}) de «{$empresa->nombre}»: cambió " . implode(', ', array_map('mb_strtolower', array_keys($cambios))) . '.',
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado), array_intersect_key($antes, $cambios), $cambios);

        return redirect()->route('plataforma.personal.show', [$empresa, $empleado])
            ->with('success', 'Cambios guardados.' . ($cambioRol || isset($cambios['Correo']) ? ' Se cerró su sesión para que entre con el acceso nuevo.' : ''));
    }

    public function activo(Request $request, EmpresaCliente $empresa, int $empleado)
    {
        $this->exigirDisponible($empresa);
        $activar = $request->validate(['activo' => ['required', 'boolean']])['activo'];

        try {
            $nombre = Inquilino::conEmpresa($empresa, function () use ($empleado, $activar, $request) {
                $cuenta = Empleado::with('rol.permisos')->findOrFail($empleado);

                if ($activar && ! $request->boolean('ignorar_limite') && ($motivo = PlanEmpresa::motivoSinCupo($cuenta->rol, $cuenta->id_empleado))) {
                    throw new AvisoConsola($this->motivoConsola($motivo), sinCupo: true);
                }

                // Siempre debe quedar alguien que pueda administrar el restaurante
                // (por los permisos del rol, como sp_empleado_eliminar; el plan puede ocultar el módulo)
                $administra = fn (Empleado $e) => in_array('roles.editar', $e->permisos(), true);

                if (! $activar && $administra($cuenta)
                    && Empleado::with('rol.permisos')->where('activo', 1)->where('id_empleado', '<>', $cuenta->id_empleado)->get()->doesntContain($administra)) {
                    throw new AvisoConsola('Es el único administrador activo del restaurante: active o cree otro antes de desactivar esta cuenta.');
                }

                DB::table('EMPLEADO')->where('id_empleado', $cuenta->id_empleado)->update(['activo' => $activar ? 1 : 0]);

                if (! $activar) {
                    SesionUnica::cerrar((int) $cuenta->id_empleado);
                }

                Inquilino::sincronizarCuentas();

                return $cuenta->nombre . ' ' . $cuenta->apellido;
            });
        } catch (AvisoConsola $e) {
            return back()->with('error', $e->getMessage())->with('forzar_activar', $e->sinCupo ? $empleado : null);
        } catch (Throwable $e) {
            return back()->with('error', $this->mensajeSql($e));
        }

        BitacoraPlataforma::registrar($activar ? 'personal_activado' : 'personal_desactivado', "{$nombre} de «{$empresa->nombre}» " . ($activar ? 'activado' : 'desactivado')
            . ($activar && $request->boolean('ignorar_limite') ? ' pasando el límite del plan' : '') . '.',
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado), ['Activo' => ! $activar], ['Activo' => (bool) $activar]);

        return back()->with('success', "{$nombre} quedó " . ($activar ? 'activo.' : 'inactivo y se cerró su sesión.'));
    }

    /** Bloqueo temporal (o sin fecha) de una cuenta: no puede entrar y se cierra su sesión. */
    public function bloquear(Request $request, EmpresaCliente $empresa, int $empleado)
    {
        $datos = $request->validate([
            'horas' => ['required', 'integer', Rule::in([1, 24, 72, 168, 0])],
            'motivo' => ['required', 'string', 'max:255'],
        ], ['motivo.required' => 'Escriba el motivo: queda en la auditoría.']);

        $usuario = DirectorioPlataforma::usuario($empresa, $empleado);
        abort_if($usuario === null, 404);

        $hasta = (int) $datos['horas'] === 0 ? null : now()->addHours((int) $datos['horas']);
        EstadoCuenta::bloquear((int) $empresa->id_empresa, $empleado, $hasta, $datos['motivo']);
        $cerradas = $this->cerrarSesionSilencioso($empresa, $empleado);
        $texto = $hasta ? 'hasta el ' . $hasta->format('d/m/Y H:i') : 'sin fecha de fin';

        BitacoraPlataforma::registrar('personal_bloqueado', "{$usuario['nombre_completo']} ({$usuario['correo']}) de «{$empresa->nombre}» bloqueado {$texto}. Motivo: {$datos['motivo']}.",
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado), null, ['Bloqueado' => $texto, 'Motivo' => $datos['motivo']]);

        return back()->with('success', "{$usuario['nombre_completo']} quedó bloqueado {$texto}." . ($cerradas ? ' Se cerró su sesión.' : ''));
    }

    public function desbloquear(EmpresaCliente $empresa, int $empleado)
    {
        $usuario = DirectorioPlataforma::usuario($empresa, $empleado);
        abort_if($usuario === null, 404);

        EstadoCuenta::desbloquear((int) $empresa->id_empresa, $empleado);
        BitacoraPlataforma::registrar('personal_desbloqueado', "{$usuario['nombre_completo']} ({$usuario['correo']}) de «{$empresa->nombre}» desbloqueado.",
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado));

        return back()->with('success', "{$usuario['nombre_completo']} ya puede entrar.");
    }

    public function cerrarSesion(EmpresaCliente $empresa, int $empleado)
    {
        $usuario = DirectorioPlataforma::usuario($empresa, $empleado);
        abort_if($usuario === null, 404);

        $cerradas = $this->cerrarSesionSilencioso($empresa, $empleado);
        BitacoraPlataforma::registrar('sesiones_cerradas', "Sesión de {$usuario['nombre_completo']} ({$usuario['correo']}) de «{$empresa->nombre}» cerrada a la fuerza.",
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado));

        return back()->with('success', $cerradas ? "Se cerró la sesión de {$usuario['nombre_completo']}: tendrá que entrar de nuevo." : "{$usuario['nombre_completo']} no tenía una sesión abierta.");
    }

    public function enlace(EmpresaCliente $empresa, int $empleado)
    {
        $this->exigirDisponible($empresa);

        try {
            [$nombre, $correo, $url] = Inquilino::conEmpresa($empresa, function () use ($empleado) {
                $cuenta = Empleado::where('activo', 1)->findOrFail($empleado);

                return [
                    $cuenta->nombre . ' ' . $cuenta->apellido,
                    $cuenta->correo,
                    RestablecerContrasenaController::enlace($cuenta, now()->addDays((int) config('restaurante.multiempresa.dias_enlace_bienvenida', 7))),
                ];
            });
        } catch (Throwable) {
            return back()->with('error', 'Solo se genera el enlace para personal activo.');
        }

        BitacoraPlataforma::registrar('enlace_contrasena', "Enlace de contraseña generado para {$nombre} ({$correo}) de «{$empresa->nombre}».",
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado));

        return back()->with('enlace', ['titulo' => "Enlace para que {$nombre} cree o cambie su contraseña", 'url' => $url, 'correo' => $correo]);
    }

    /**
     * Pone una contraseña nueva (la escrita o una generada) y cierra la sesión abierta. La
     * generada se muestra una sola vez para dársela a la persona; la consola no la guarda.
     */
    public function contrasena(Request $request, EmpresaCliente $empresa, int $empleado)
    {
        $this->exigirDisponible($empresa);
        $datos = $request->validate([
            'modo' => ['required', Rule::in(['generar', 'escribir'])],
            'contrasena' => ['exclude_unless:modo,escribir', 'required', 'string', 'confirmed', Password::defaults()],
        ], [], ['contrasena' => 'contraseña nueva']);

        $clave = $datos['modo'] === 'generar' ? self::contrasenaGenerada() : $datos['contrasena'];

        try {
            [$nombre, $correo] = Inquilino::conEmpresa($empresa, function () use ($empleado, $clave) {
                $cuenta = Empleado::findOrFail($empleado);
                $cuenta->forceFill(['contrasena_hash' => Hash::make($clave)])->save();
                SesionUnica::cerrar((int) $cuenta->id_empleado);

                return [$cuenta->nombre . ' ' . $cuenta->apellido, $cuenta->correo];
            });
        } catch (Throwable $e) {
            Log::error('Consola: no se pudo restablecer la contraseña', ['empresa' => $empresa->id_empresa, 'empleado' => $empleado, 'error' => $e->getMessage()]);

            return back()->with('error', 'No se pudo cambiar la contraseña. Intente de nuevo.');
        }

        BitacoraPlataforma::registrar('contrasena_restablecida', "Contraseña restablecida para {$nombre} ({$correo}) de «{$empresa->nombre}». Se cerró su sesión.",
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado));

        return back()->with('contrasena_nueva', [
            'nombre' => $nombre,
            'correo' => $correo,
            'clave' => $datos['modo'] === 'generar' ? $clave : null,
        ]);
    }

    /** Fácil de dictar: sin caracteres que se confunden (0/O, 1/l/I) y cumple Password::defaults(). */
    public static function contrasenaGenerada(): string
    {
        $grupos = ['ABCDEFGHJKLMNPQRSTUVWXYZ', 'abcdefghijkmnpqrstuvwxyz', '23456789'];
        $todos = implode('', $grupos);
        $letras = array_map(fn ($g) => $g[random_int(0, strlen($g) - 1)], $grupos);

        while (count($letras) < 12) {
            $letras[] = $todos[random_int(0, strlen($todos) - 1)];
        }

        shuffle($letras);

        return implode('-', str_split(implode('', $letras), 4));
    }

    /**
     * Elimina la cuenta con sp_empleado_eliminar: si tiene pedidos, turnos o facturas, el
     * procedimiento lo impide (se ofrece desactivarla) y tampoco deja sin administrador.
     */
    public function destroy(Request $request, EmpresaCliente $empresa, int $empleado)
    {
        $this->exigirDisponible($empresa);
        $request->validate(['confirmacion' => ['required', 'accepted']], ['confirmacion.*' => 'Marque la casilla para confirmar la eliminación.']);

        $usuario = DirectorioPlataforma::usuario($empresa, $empleado);
        abort_if($usuario === null, 404);

        try {
            Inquilino::conEmpresa($empresa, function () use ($empleado) {
                SesionUnica::cerrar($empleado);
                Sp::ejecutar('sp_empleado_eliminar', ['id_empleado' => $empleado]);
                Inquilino::sincronizarCuentas();
            });
        } catch (Throwable $e) {
            return back()->with('error', $this->mensajeSql($e));
        }

        EstadoCuenta::desbloquear((int) $empresa->id_empresa, $empleado);
        BitacoraPlataforma::registrar('personal_eliminado', "{$usuario['nombre_completo']} ({$usuario['correo']}) eliminado de «{$empresa->nombre}».",
            $empresa->id_empresa, 'usuario', $this->idUsuario($empresa, $empleado),
            ['Nombre' => $usuario['nombre_completo'], 'Correo' => $usuario['correo'], 'Rol' => $usuario['rol']], null);

        return redirect()->route('plataforma.empresas.show', $empresa)->with('success', "{$usuario['nombre_completo']} fue eliminado del personal.");
    }

    /** Identificador estable de una cuenta en la auditoría: «empresa:empleado». */
    public static function idUsuario(EmpresaCliente $empresa, int $empleado): string
    {
        return $empresa->id_empresa . ':' . $empleado;
    }

    private function reglas(bool $nueva, ?int $ignorar = null, ?EmpresaCliente $empresa = null): array
    {
        return [
            'nombre' => ['required', 'string', 'max:50'],
            'apellido' => ['required', 'string', 'max:50'],
            'correo' => ['required', 'email', 'max:100', function (string $atributo, mixed $valor, \Closure $fallar) use ($ignorar, $empresa) {
                $cuenta = CuentaEmpresa::find(Str::lower(trim((string) $valor)));

                // El correo es único en toda la plataforma (salvo la propia cuenta que se edita)
                if ($cuenta && ! ($ignorar !== null && $empresa && (int) $cuenta->id_empresa === (int) $empresa->id_empresa && (int) $cuenta->id_empleado === $ignorar)) {
                    $fallar('Ese correo ya tiene una cuenta en la plataforma.');
                }
            }],
            'id_rol' => ['required', 'integer'],
            'zona_asignada' => ['nullable', 'string', 'max:50'],
            'id_estacion' => ['nullable', 'integer'],
            'especialidad' => ['nullable', 'string', 'max:50'],
            'codigo_caja' => ['nullable', 'string', 'max:20'],
            'ignorar_limite' => ['nullable', 'boolean'],
        ] + ($nueva ? ['contrasena' => ['nullable', 'string', Password::defaults()]] : []);
    }

    private function atributos(): array
    {
        return ['id_rol' => 'rol', 'zona_asignada' => 'zona', 'id_estacion' => 'estación', 'codigo_caja' => 'código de caja'];
    }

    /** Rol del restaurante y los datos de su puesto, validados dentro de su base. */
    private function rolYPuesto(array $datos, ?int $empleado, string $bolsa): array
    {
        $rol = Rol::with('permisos')->find($datos['id_rol']);

        if (! $rol) {
            throw ValidationException::withMessages(['id_rol' => 'Ese rol no existe en este restaurante.'])->errorBag($bolsa);
        }

        $puesto = $rol->puestoOperativo();
        $faltan = match ($puesto) {
            Rol::MESERO => array_filter(['zona_asignada' => 'Escriba la zona del mesero.'], fn ($m, $c) => blank($datos[$c] ?? null), ARRAY_FILTER_USE_BOTH),
            Rol::COCINERO => array_filter(['id_estacion' => 'Elija la estación.', 'especialidad' => 'Escriba la especialidad.'], fn ($m, $c) => blank($datos[$c] ?? null), ARRAY_FILTER_USE_BOTH),
            Rol::CAJERO => array_filter(['codigo_caja' => 'Escriba el código de caja.'], fn ($m, $c) => blank($datos[$c] ?? null), ARRAY_FILTER_USE_BOTH),
            default => [],
        };

        if ($puesto === Rol::CAJERO && filled($datos['codigo_caja'] ?? null)
            && DB::table('CAJERO')->where('codigo_caja', $datos['codigo_caja'])->when($empleado, fn ($q) => $q->where('id_empleado', '<>', $empleado))->exists()) {
            $faltan['codigo_caja'] = 'Ese código de caja ya lo usa otro cajero.';
        }

        if ($puesto === Rol::COCINERO && filled($datos['id_estacion'] ?? null) && ! DB::table('ESTACION')->where('id_estacion', $datos['id_estacion'])->exists()) {
            $faltan['id_estacion'] = 'Esa estación no existe en este restaurante.';
        }

        if ($faltan) {
            throw ValidationException::withMessages($faltan)->errorBag($bolsa);
        }

        return [$rol, $puesto];
    }

    private function parametrosPuesto(?string $puesto, array $datos): array
    {
        return [
            'puesto' => match ($puesto) {
                Rol::MESERO => 'MESERO',
                Rol::COCINERO => 'COCINERO',
                Rol::CAJERO => 'CAJERO',
                default => null,
            },
            'zona_asignada' => $puesto === Rol::MESERO ? trim($datos['zona_asignada']) : null,
            'id_estacion' => $puesto === Rol::COCINERO ? (int) $datos['id_estacion'] : null,
            'especialidad' => $puesto === Rol::COCINERO ? trim($datos['especialidad']) : null,
            'codigo_caja' => $puesto === Rol::CAJERO ? trim($datos['codigo_caja']) : null,
        ];
    }

    /** El mensaje del plan está escrito para el administrador del restaurante («Mi plan»). */
    private function motivoConsola(string $motivo): string
    {
        return str_replace(['Su plan', 'agregue usuarios extra desde «Mi plan»'], ['El plan', 'suba los usuarios extra en «Plan y vigencia» del restaurante'], $motivo);
    }

    private function cerrarSesionSilencioso(EmpresaCliente $empresa, int $empleado): int
    {
        try {
            return SesionesPlataforma::cerrarUsuario($empresa, $empleado);
        } catch (Throwable $e) {
            Log::warning('Consola: no se pudo cerrar la sesión', ['empresa' => $empresa->id_empresa, 'empleado' => $empleado, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    private function exigirDisponible(EmpresaCliente $empresa): void
    {
        if (in_array($empresa->estado, [EmpresaCliente::CREANDO, EmpresaCliente::ELIMINADA], true)) {
            throw ValidationException::withMessages(['estado' => $empresa->estado === EmpresaCliente::CREANDO
                ? 'El restaurante todavía se está creando.'
                : 'El restaurante está eliminado: restáurelo para cambiar su personal.']);
        }
    }
}

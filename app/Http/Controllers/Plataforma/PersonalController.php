<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Controllers\RestablecerContrasenaController;
use App\Models\CuentaEmpresa;
use App\Models\Empleado;
use App\Models\EmpresaCliente;
use App\Models\Rol;
use App\Support\BitacoraPlataforma;
use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use App\Support\SesionUnica;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Personal de cualquier empresa desde la consola: agregar, activar o desactivar y generar el
 * enlace para crear o restablecer la contraseña. Usa los mismos procedimientos que el panel
 * del restaurante (sp_empleado_insertar) y respeta el cupo del plan salvo que se indique.
 */
class PersonalController extends Controller
{
    public function store(Request $request, EmpresaCliente $empresa)
    {
        abort_unless($empresa->estado !== EmpresaCliente::CREANDO, 422, 'La empresa todavía se está creando.');

        $datos = $request->validateWithBag('personal', [
            'nombre' => ['required', 'string', 'max:50'],
            'apellido' => ['required', 'string', 'max:50'],
            'correo' => ['required', 'email', 'max:100', function (string $atributo, mixed $valor, \Closure $fallar) {
                if (CuentaEmpresa::find(Str::lower(trim((string) $valor)))) {
                    $fallar('Ese correo ya tiene una cuenta en la plataforma.');
                }
            }],
            'id_rol' => ['required', 'integer'],
            'contrasena' => ['nullable', 'string', Password::defaults()],
            'zona_asignada' => ['nullable', 'string', 'max:50'],
            'id_estacion' => ['nullable', 'integer'],
            'especialidad' => ['nullable', 'string', 'max:50'],
            'codigo_caja' => ['nullable', 'string', 'max:20'],
            'ignorar_limite' => ['nullable', 'boolean'],
        ], [], ['id_rol' => 'rol', 'zona_asignada' => 'zona', 'id_estacion' => 'estación', 'codigo_caja' => 'código de caja']);

        $correo = Str::lower(trim($datos['correo']));

        try {
            $resultado = Inquilino::conEmpresa($empresa, function () use ($request, $datos, $correo) {
                $rol = Rol::with('permisos')->find($datos['id_rol']);

                if (! $rol) {
                    throw ValidationException::withMessages(['id_rol' => 'Ese rol no existe en esta empresa.'])->errorBag('personal');
                }

                $puesto = $rol->puestoOperativo();
                $faltan = match ($puesto) {
                    Rol::MESERO => array_filter(['zona_asignada' => 'Escriba la zona del mesero.'], fn ($m, $c) => blank($datos[$c] ?? null), ARRAY_FILTER_USE_BOTH),
                    Rol::COCINERO => array_filter(['id_estacion' => 'Elija la estación.', 'especialidad' => 'Escriba la especialidad.'], fn ($m, $c) => blank($datos[$c] ?? null), ARRAY_FILTER_USE_BOTH),
                    Rol::CAJERO => array_filter(['codigo_caja' => 'Escriba el código de caja.'], fn ($m, $c) => blank($datos[$c] ?? null), ARRAY_FILTER_USE_BOTH),
                    default => [],
                };

                if ($puesto === Rol::CAJERO && filled($datos['codigo_caja'] ?? null) && DB::table('CAJERO')->where('codigo_caja', $datos['codigo_caja'])->exists()) {
                    $faltan['codigo_caja'] = 'Ese código de caja ya lo usa otro cajero.';
                }

                if ($puesto === Rol::COCINERO && filled($datos['id_estacion'] ?? null) && ! DB::table('ESTACION')->where('id_estacion', $datos['id_estacion'])->exists()) {
                    $faltan['id_estacion'] = 'Esa estación no existe en esta empresa.';
                }

                if ($faltan) {
                    throw ValidationException::withMessages($faltan)->errorBag('personal');
                }

                if (! $request->boolean('ignorar_limite') && ($motivo = PlanEmpresa::motivoSinCupo($rol))) {
                    throw ValidationException::withMessages(['id_rol' => $motivo . ' Marque «Agregar aunque pase el límite» para hacerlo de todos modos.'])->errorBag('personal');
                }

                $id = Sp::insertar('sp_empleado_insertar', [
                    'nombre' => trim($datos['nombre']),
                    'apellido' => trim($datos['apellido']),
                    'correo' => $correo,
                    'contrasena_hash' => Hash::make(filled($datos['contrasena'] ?? null) ? $datos['contrasena'] : Str::random(64)),
                    'id_rol' => $rol->id_rol,
                    'activo' => true,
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
                ], 'id_empleado');

                Inquilino::sincronizarCuentas();

                $empleado = Empleado::find($id);
                $enlace = blank($datos['contrasena'] ?? null) && $empleado
                    ? RestablecerContrasenaController::enlace($empleado, now()->addDays((int) config('restaurante.multiempresa.dias_enlace_bienvenida', 7)))
                    : null;

                return ['rol' => $rol->nombre_rol, 'enlace' => $enlace];
            });
        } catch (ValidationException $e) {
            throw $e;
        } catch (Throwable $e) {
            return back()->withInput()->with('error', 'No se pudo agregar: ' . $this->mensajeSql($e));
        }

        $nombre = trim($datos['nombre'] . ' ' . $datos['apellido']);
        BitacoraPlataforma::registrar('personal_agregado', "{$nombre} ({$correo}) agregado como {$resultado['rol']}" . ($request->boolean('ignorar_limite') ? ', pasando el límite del plan' : '') . '.', $empresa->id_empresa);

        $redireccion = redirect()->route('plataforma.empresas.show', $empresa)->with('success', "{$nombre} ya forma parte del personal de «{$empresa->nombre}».");

        return $resultado['enlace']
            ? $redireccion->with('enlace', ['titulo' => "Enlace para que {$nombre} cree su contraseña", 'url' => $resultado['enlace'], 'correo' => $correo])
            : $redireccion;
    }

    public function activo(Request $request, EmpresaCliente $empresa, int $empleado)
    {
        $activar = $request->validate(['activo' => ['required', 'boolean']])['activo'];

        try {
            $nombre = Inquilino::conEmpresa($empresa, function () use ($empleado, $activar, $request) {
                $cuenta = Empleado::with('rol.permisos')->findOrFail($empleado);

                if ($activar && ! $request->boolean('ignorar_limite') && ($motivo = PlanEmpresa::motivoSinCupo($cuenta->rol, $cuenta->id_empleado))) {
                    throw new \RuntimeException($motivo);
                }

                DB::table('EMPLEADO')->where('id_empleado', $cuenta->id_empleado)->update(['activo' => $activar ? 1 : 0]);

                if (! $activar) {
                    SesionUnica::cerrar((int) $cuenta->id_empleado);
                }

                return $cuenta->nombre . ' ' . $cuenta->apellido;
            });
        } catch (Throwable $e) {
            return back()->with('error', $e instanceof \RuntimeException ? $e->getMessage() : $this->mensajeSql($e));
        }

        BitacoraPlataforma::registrar($activar ? 'personal_activado' : 'personal_desactivado', "{$nombre} " . ($activar ? 'activado' : 'desactivado') . '.', $empresa->id_empresa);

        return back()->with('success', "{$nombre} quedó " . ($activar ? 'activo.' : 'inactivo y se cerró su sesión.'));
    }

    public function enlace(EmpresaCliente $empresa, int $empleado)
    {
        try {
            [$nombre, $correo, $url] = Inquilino::conEmpresa($empresa, function () use ($empleado) {
                $cuenta = Empleado::where('activo', 1)->findOrFail($empleado);

                return [
                    $cuenta->nombre . ' ' . $cuenta->apellido,
                    $cuenta->correo,
                    RestablecerContrasenaController::enlace($cuenta, now()->addDays((int) config('restaurante.multiempresa.dias_enlace_bienvenida', 7))),
                ];
            });
        } catch (Throwable $e) {
            return back()->with('error', 'Solo se genera el enlace para personal activo.');
        }

        BitacoraPlataforma::registrar('enlace_contrasena', "Enlace de contraseña generado para {$nombre} ({$correo}).", $empresa->id_empresa);

        return back()->with('enlace', ['titulo' => "Enlace para que {$nombre} cree o cambie su contraseña", 'url' => $url, 'correo' => $correo]);
    }
}

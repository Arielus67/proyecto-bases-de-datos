<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Models\EmpresaCliente;
use App\Support\Inquilino;
use App\Support\SesionUnica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rules\Password;

/**
 * Recuperación de contraseña por correo, sin tablas extra:
 *  - El enlace es una URL firmada con APP_KEY que vence en 30 minutos.
 *  - Incluye una huella del hash de contraseña actual: al cambiarla, el enlace deja de servir
 *    (un solo uso) y cualquier enlace anterior también.
 *  - La respuesta es la misma exista o no el correo, para no revelar qué cuentas existen.
 */
class RestablecerContrasenaController extends Controller
{
    private const MINUTOS_VIGENCIA = 30;

    public function solicitar()
    {
        return view('auth.contrasena-solicitar');
    }

    public function enviar(Request $request)
    {
        $datos = $request->validate(['correo' => ['required', 'email', 'max:100']]);

        // Plataforma multiempresa: la cuenta está en la base de la empresa del correo
        $empresa = Inquilino::habilitado() ? Inquilino::empresaDeCorreo($datos['correo']) : null;

        if (Inquilino::habilitado() && ($empresa === null || $empresa->estado !== EmpresaCliente::ACTIVA)) {
            return redirect()->route('login')->with('success',
                'Si el correo pertenece a una cuenta activa, te enviamos un enlace para restablecer la contraseña. Vence en ' . self::MINUTOS_VIGENCIA . ' minutos.');
        }

        if ($empresa) {
            Inquilino::activar($empresa);
        }

        $empleado = Empleado::where('correo', $datos['correo'])->where('activo', 1)->first();

        if ($empleado && filled($empleado->contrasena_hash)) {
            $enlace = self::enlace($empleado, now()->addMinutes(self::MINUTOS_VIGENCIA));

            try {
                Mail::send('correos.restablecer-contrasena', [
                    'empleado' => $empleado,
                    'enlace' => $enlace,
                    'minutos' => self::MINUTOS_VIGENCIA,
                ], function ($mensaje) use ($empleado) {
                    $mensaje->to($empleado->correo, $empleado->nombre . ' ' . $empleado->apellido)
                        ->subject('Restablecer tu contraseña · ' . config('app.name'));
                });
            } catch (\Throwable $e) {
                Log::error('No se pudo enviar el correo de recuperación', ['id_empleado' => $empleado->id_empleado, 'error' => $e->getMessage()]);
            }
        }

        return redirect()->route('login')->with('success',
            'Si el correo pertenece a una cuenta activa, te enviamos un enlace para restablecer la contraseña. Vence en ' . self::MINUTOS_VIGENCIA . ' minutos.');
    }

    public function formulario(Request $request, int $empleado, string $huella)
    {
        $this->empleadoValido($empleado, $huella);

        return view('auth.contrasena-restablecer', [
            'accion' => URL::temporarySignedRoute('contrasena.guardar', now()->addMinutes(self::MINUTOS_VIGENCIA), [
                'empleado' => $empleado,
                'huella' => $huella,
            ] + self::parametroEmpresa()),
        ]);
    }

    public function guardar(Request $request, int $empleado, string $huella)
    {
        $cuenta = $this->empleadoValido($empleado, $huella);

        $datos = $request->validate([
            'contrasena' => ['required', 'confirmed', Password::defaults()],
        ]);

        $cuenta->forceFill(['contrasena_hash' => Hash::make($datos['contrasena'])])->save();

        // Cualquier sesión abierta con la contraseña anterior se cierra
        SesionUnica::cerrar((int) $cuenta->id_empleado);

        return redirect()->route('login')->with('success', 'Contraseña actualizada. Ya puedes iniciar sesión.');
    }

    private function empleadoValido(int $id, string $huella): Empleado
    {
        $empleado = Empleado::where('id_empleado', $id)->where('activo', 1)->first();

        if (! $empleado || ! hash_equals(self::huella($empleado), $huella)) {
            abort(403, 'El enlace ya se usó o no es válido. Solicita uno nuevo.');
        }

        return $empleado;
    }

    /**
     * Enlace firmado para (re)establecer la contraseña del empleado de la empresa activa. También
     * sirve de bienvenida al administrador de una empresa recién creada (con más días de vigencia).
     */
    public static function enlace(Empleado $empleado, \DateTimeInterface $vence): string
    {
        return URL::temporarySignedRoute('contrasena.restablecer', $vence, [
            'empleado' => $empleado->id_empleado,
            'huella' => self::huella($empleado),
        ] + self::parametroEmpresa());
    }

    /** En la plataforma multiempresa el enlace dice en qué base está la cuenta. */
    private static function parametroEmpresa(): array
    {
        return Inquilino::id() ? ['empresa' => Inquilino::id()] : [];
    }

    private static function huella(Empleado $empleado): string
    {
        return substr(hash_hmac('sha256', (string) $empleado->contrasena_hash, (string) config('app.key')), 0, 32);
    }
}

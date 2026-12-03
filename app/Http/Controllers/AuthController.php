<?php

namespace App\Http\Controllers;

use App\Http\Middleware\VerificarSesionUnica;
use App\Models\Empleado;
use App\Models\EmpresaCliente;
use App\Support\DosPasos;
use App\Support\Inquilino;
use App\Support\SesionUnica;
use App\Support\TurnoAutomatico;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function create(Request $request)
    {
        $aviso = $request->session()->pull(VerificarSesionUnica::AVISO);

        return $aviso
            ? view('auth.login')->withErrors(['correo' => $aviso])
            : view('auth.login');
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'correo' => ['required', 'email', 'max:100'],
            'contrasena' => ['required', 'string', 'max:100'],
        ]);

        $llave = Str::lower($datos['correo']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($llave, 5)) {
            \App\Support\RegistroSeguridad::evento('login_bloqueado_por_intentos', ['correo' => $datos['correo']]);

            throw ValidationException::withMessages([
                'correo' => 'Demasiados intentos. Intenta de nuevo en ' . RateLimiter::availableIn($llave) . ' segundos.',
            ]);
        }

        // Plataforma multiempresa: la cuenta se busca en la base de la empresa a la que pertenece el correo
        $empresa = null;
        if (Inquilino::habilitado()) {
            $empresa = Inquilino::empresaDeCorreo($datos['correo']);

            // Suspendida, desactivada o bloqueada por un tiempo desde la consola: se dice por qué
            if ($empresa && in_array($empresa->estado, [EmpresaCliente::SUSPENDIDA, EmpresaCliente::INACTIVA], true) || $empresa?->bloqueada()) {
                throw ValidationException::withMessages(['correo' => $empresa->motivoSinAcceso()]);
            }

            if (! $empresa || $empresa->motivoSinAcceso() !== null) {
                RateLimiter::hit($llave, 60);
                \App\Support\RegistroSeguridad::evento('login_fallido', ['correo' => $datos['correo'], 'motivo' => 'correo sin empresa']);

                throw ValidationException::withMessages([
                    'correo' => 'El correo o la contraseña no son correctos, o el usuario está inactivo.',
                ]);
            }

            Inquilino::activar($empresa);
        }

        $credenciales = [
            'correo' => $datos['correo'],
            'password' => $datos['contrasena'],
            'activo' => 1,
        ];

        try {
            // Solo se comprueba la contraseña: la sesión se abre después (y tras el segundo paso si aplica)
            $valido = Auth::validate($credenciales);
        } catch (\RuntimeException $e) {
            // Hash dañado o de otro algoritmo: se trata como credenciales incorrectas, sin error 500
            Log::warning('Inicio de sesión con un hash de contraseña no válido', ['correo' => $datos['correo'], 'error' => $e->getMessage()]);
            $valido = false;
        }

        if (! $valido) {
            RateLimiter::hit($llave, 60);
            \App\Support\RegistroSeguridad::evento('login_fallido', ['correo' => $datos['correo']]);

            throw ValidationException::withMessages([
                'correo' => 'El correo o la contraseña no son correctos, o el usuario está inactivo.',
            ]);
        }

        RateLimiter::clear($llave);

        $empleado = Empleado::where('correo', $datos['correo'])->where('activo', 1)->firstOrFail();

        // Cuenta bloqueada desde la consola de la plataforma
        if ($empresa && ($motivo = \App\Support\Plataforma\EstadoCuenta::motivoBloqueo((int) $empresa->id_empresa, (int) $empleado->id_empleado))) {
            throw ValidationException::withMessages(['correo' => $motivo]);
        }

        if (DosPasos::activa($empleado)) {
            $request->session()->regenerate();
            $this->recordarEmpresa($request, $empresa);
            $request->session()->put(DosPasosController::PENDIENTE, [
                'id' => $empleado->id_empleado,
                'huella' => DosPasosController::huellaCuenta($empleado),
                'expira' => now()->addMinutes((int) config('restaurante.dos_pasos.minutos_desafio', 5))->getTimestamp(),
            ]);

            return redirect()->route('dos-pasos.desafio');
        }

        $this->recordarEmpresa($request, $empresa);

        return $this->completarInicio($request, $empleado);
    }

    /** La empresa queda en la sesión: las siguientes peticiones usan su base. */
    private function recordarEmpresa(Request $request, ?EmpresaCliente $empresa): void
    {
        if ($empresa) {
            $request->session()->put(Inquilino::SESION, $empresa->id_empresa);
        }
    }

    /** Abre la sesión una vez comprobadas la contraseña y, si aplica, el segundo paso. */
    public function completarInicio(Request $request, Empleado $empleado)
    {
        Auth::login($empleado);
        $request->session()->regenerate();

        if ($empleado->rutaInicio() === null) {
            \App\Support\CierreSesion::restaurante($request);

            throw ValidationException::withMessages([
                'correo' => 'Tu rol no tiene permisos asignados. Pide a un administrador que te los asigne.',
            ]);
        }

        try {
            $abierta = SesionUnica::abrir($empleado, $request);
        } catch (QueryException $e) {
            if (! SesionUnica::faltaEstructura($e)) {
                throw $e;
            }

            Log::warning('Falta SESION_ACTIVA o sus procedimientos; ejecute los scripts 1 y 2 de SQL', ['error' => $e->getMessage()]);
            $abierta = true;
        }

        if (! $abierta) {
            \App\Support\CierreSesion::restaurante($request);

            throw ValidationException::withMessages([
                'correo' => SesionUnica::mensajeOcupada(),
            ]);
        }

        // Último inicio de sesión (consola de la plataforma)
        if (Inquilino::id()) {
            \App\Support\Plataforma\EstadoCuenta::registrarAcceso((int) Inquilino::id(), (int) $empleado->id_empleado, $request->ip());
        }

        // El cajero no depende del administrador: su turno se abre solo al entrar
        try {
            TurnoAutomatico::abrirSiFalta($empleado);
        } catch (\Throwable $e) {
            Log::error('No se pudo abrir automáticamente el turno de caja', ['empleado' => $empleado->id_empleado, 'error' => $e->getMessage()]);
            $request->session()->flash('error', 'Iniciaste sesión, pero no se pudo abrir tu turno de caja: ' . $this->mensajeSql($e));
        }

        $request->session()->put('bienvenida', true);

        return redirect()->intended($empleado->rutaInicio());
    }

    public function inicio(Request $request)
    {
        $ruta = $request->user()->rutaInicio();

        if ($ruta === null) {
            return $this->destroy($request)->withErrors(['correo' => 'Tu rol no tiene permisos asignados. Pide a un administrador que te los asigne.']);
        }

        return redirect()->to($ruta);
    }

    public function destroy(Request $request)
    {
        SesionUnica::cerrarActual($request);
        \App\Support\CierreSesion::restaurante($request);

        return redirect()->route('login');
    }
}

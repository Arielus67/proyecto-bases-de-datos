<?php

namespace App\Http\Controllers;

use App\Models\Empleado;
use App\Support\DosPasos;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Verificación en dos pasos:
 *  - Desafío al iniciar sesión (tras una contraseña correcta).
 *  - Pantalla «Seguridad de la cuenta»: activar con QR, regenerar códigos de respaldo, desactivar.
 *  - Restablecimiento por un administrador cuando un empleado pierde su teléfono.
 */
class DosPasosController extends Controller
{
    public const PENDIENTE = 'dos_pasos.pendiente';
    private const SECRETO_NUEVO = 'dos_pasos.secreto_nuevo';
    private const CODIGOS_NUEVOS = 'dos_pasos.codigos_nuevos';
    private const INTENTOS = 5;

    /** Liga el desafío a la contraseña vigente: si cambia mientras tanto, el desafío deja de valer. */
    public static function huellaCuenta(Empleado $empleado): string
    {
        return hash_hmac('sha256', $empleado->id_empleado . '|' . $empleado->contrasena_hash, (string) config('app.key'));
    }

    // ---------------------------------------------------------------- Desafío al iniciar sesión

    public function desafio(Request $request)
    {
        if (! $this->pendiente($request)) {
            return redirect()->route('login')->withErrors(['correo' => 'El tiempo para escribir el código terminó. Vuelve a iniciar sesión.']);
        }

        return view('auth.dos-pasos');
    }

    public function verificarDesafio(Request $request)
    {
        $empleado = $this->pendiente($request);
        if (! $empleado) {
            return redirect()->route('login')->withErrors(['correo' => 'El tiempo para escribir el código terminó. Vuelve a iniciar sesión.']);
        }

        $datos = $request->validate(['codigo' => ['required', 'string', 'max:20']]);
        $llave = 'dos-pasos|' . $empleado->id_empleado;

        if (RateLimiter::tooManyAttempts($llave, self::INTENTOS)) {
            // Demasiados intentos: se descarta el desafío y hay que empezar de nuevo
            \App\Support\RegistroSeguridad::evento('dos_pasos_bloqueado_por_intentos', ['id_empleado' => $empleado->id_empleado]);
            $request->session()->forget(self::PENDIENTE);

            return redirect()->route('login')->withErrors([
                'correo' => 'Demasiados códigos incorrectos. Espera ' . RateLimiter::availableIn($llave) . ' segundos e inicia sesión de nuevo.',
            ]);
        }

        $tipo = DosPasos::verificar($empleado, $datos['codigo']);

        if ($tipo === null) {
            RateLimiter::hit($llave, 300);
            \App\Support\RegistroSeguridad::evento('dos_pasos_codigo_incorrecto', ['id_empleado' => $empleado->id_empleado]);

            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya se usó. Escribe el que muestra ahora tu aplicación.']);
        }

        RateLimiter::clear($llave);
        $request->session()->forget(self::PENDIENTE);

        if ($tipo === 'respaldo') {
            $restantes = DosPasos::codigosRestantes($empleado);
            $request->session()->flash('aviso_dos_pasos', "Entraste con un código de respaldo. Te quedan {$restantes}."
                . ($restantes <= 2 ? ' Genera códigos nuevos en Seguridad de la cuenta.' : ''));
        }

        try {
            return app(AuthController::class)->completarInicio($request, $empleado);
        } catch (ValidationException $e) {
            return redirect()->route('login')->withErrors($e->errors());
        }
    }

    // ---------------------------------------------------------------- Seguridad de la cuenta

    public function cuenta(Request $request)
    {
        $empleado = $request->user();
        $registro = DosPasos::registro($empleado);
        $datos = [
            'disponible' => DosPasos::disponible(),
            'registro' => $registro,
            'obligatoria' => DosPasos::obligatoria($empleado),
            'restantes' => DosPasos::codigosRestantes($empleado),
            'codigosNuevos' => $request->session()->pull(self::CODIGOS_NUEVOS),
        ];

        if (! $registro && $datos['disponible']) {
            $secreto = $request->session()->get(self::SECRETO_NUEVO) ?: DosPasos::nuevoSecreto();
            $request->session()->put(self::SECRETO_NUEVO, $secreto);
            $url = DosPasos::urlConfiguracion($empleado, $secreto);
            $datos += ['secreto' => trim(chunk_split($secreto, 4, ' ')), 'qr' => DosPasos::qr($url)];
        }

        return view('auth.seguridad-cuenta', $datos);
    }

    public function activar(Request $request)
    {
        abort_unless(DosPasos::habilitada(), 404);

        $empleado = $request->user();
        $secreto = $request->session()->get(self::SECRETO_NUEVO);
        $datos = $request->validate(['codigo' => ['required', 'string', 'max:10']]);

        if (! $secreto || DosPasos::activa($empleado)) {
            return redirect()->route('cuenta.seguridad');
        }

        $llave = 'dos-pasos-activar|' . $empleado->id_empleado;
        if (RateLimiter::tooManyAttempts($llave, 10)) {
            throw ValidationException::withMessages(['codigo' => 'Demasiados intentos. Espera un minuto.']);
        }

        if (! DosPasos::codigoValidoParaSecreto($secreto, $datos['codigo'])) {
            RateLimiter::hit($llave, 60);

            throw ValidationException::withMessages(['codigo' => 'El código no coincide. Revisa que la hora del teléfono sea automática y escribe el código actual.']);
        }

        RateLimiter::clear($llave);
        $codigos = DosPasos::activar($empleado, $secreto);
        // El código usado para activar no puede reutilizarse al iniciar sesión
        DosPasos::verificar($empleado, $datos['codigo']);

        $request->session()->forget(self::SECRETO_NUEVO);
        $request->session()->put(self::CODIGOS_NUEVOS, $codigos);

        return redirect()->route('cuenta.seguridad')->with('success', 'Verificación en dos pasos activada. Guarda los códigos de respaldo.');
    }

    public function regenerarCodigos(Request $request)
    {
        abort_unless(DosPasos::habilitada(), 404);

        $empleado = $request->user();
        $this->confirmarContrasena($request, $empleado);

        $request->session()->put(self::CODIGOS_NUEVOS, DosPasos::regenerarCodigos($empleado));

        return redirect()->route('cuenta.seguridad')->with('success', 'Códigos de respaldo nuevos generados. Los anteriores ya no sirven.');
    }

    public function desactivar(Request $request)
    {
        $empleado = $request->user();

        if (DosPasos::obligatoria($empleado)) {
            return back()->with('error', 'Tu rol exige la verificación en dos pasos: no se puede desactivar.');
        }

        $this->confirmarContrasena($request, $empleado);

        $datos = $request->validate(['codigo' => ['required', 'string', 'max:20']]);
        if (DosPasos::verificar($empleado, $datos['codigo']) === null) {
            throw ValidationException::withMessages(['codigo' => 'El código no es correcto.']);
        }

        DosPasos::desactivar($empleado);

        return redirect()->route('cuenta.seguridad')->with('success', 'Verificación en dos pasos desactivada.');
    }

    /** Un administrador la restablece (p. ej. el empleado perdió el teléfono). */
    public function restablecer(Request $request, Empleado $empleado)
    {
        abort_unless(\App\Support\Jerarquia::puedeManejarEmpleado($request->user(), $empleado), 403, \App\Support\Jerarquia::mensajeEmpleado());

        DosPasos::desactivar($empleado, $request->user()->id_empleado);

        return back()->with('success', "Verificación en dos pasos restablecida para {$empleado->nombre} {$empleado->apellido}. Deberá configurarla de nuevo al entrar.");
    }

    // ----------------------------------------------------------------

    private function pendiente(Request $request): ?Empleado
    {
        $pendiente = $request->session()->get(self::PENDIENTE);

        if (! is_array($pendiente) || ($pendiente['expira'] ?? 0) < now()->getTimestamp()) {
            $request->session()->forget(self::PENDIENTE);

            return null;
        }

        $empleado = Empleado::where('id_empleado', $pendiente['id'])->where('activo', 1)->first();

        if (! $empleado || ! hash_equals(self::huellaCuenta($empleado), (string) ($pendiente['huella'] ?? ''))) {
            $request->session()->forget(self::PENDIENTE);

            return null;
        }

        return $empleado;
    }

    private function confirmarContrasena(Request $request, Empleado $empleado): void
    {
        $datos = $request->validate(['contrasena_actual' => ['required', 'string', 'max:100']]);

        $llave = 'confirmar-contrasena|' . $empleado->id_empleado;
        if (RateLimiter::tooManyAttempts($llave, 5)) {
            throw ValidationException::withMessages(['contrasena_actual' => 'Demasiados intentos. Espera un minuto.']);
        }

        try {
            $valida = Hash::check($datos['contrasena_actual'], $empleado->contrasena_hash);
        } catch (\RuntimeException) {
            $valida = false;
        }

        if (! $valida) {
            RateLimiter::hit($llave, 60);

            throw ValidationException::withMessages(['contrasena_actual' => 'La contraseña no es correcta.']);
        }

        RateLimiter::clear($llave);
    }
}

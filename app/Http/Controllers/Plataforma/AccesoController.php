<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Http\Middleware\VerificarOperador;
use App\Models\OperadorPlataforma;
use App\Support\BitacoraPlataforma;
use App\Support\DosPasos;
use App\Support\Plataforma\DosPasosOperador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Acceso a la consola de la plataforma (guard «plataforma»): contraseña y, siempre, un código
 * de verificación en dos pasos. Quien aún no lo tiene configurado debe hacerlo al entrar.
 */
class AccesoController extends Controller
{
    private const PENDIENTE = 'plataforma.acceso_pendiente';

    private const MINUTOS_DESAFIO = 5;

    public function create()
    {
        return view('plataforma.acceso');
    }

    public function store(Request $request)
    {
        $datos = $request->validate([
            'correo' => ['required', 'email', 'max:100'],
            'contrasena' => ['required', 'string', 'max:100'],
        ]);

        $correo = Str::lower(trim($datos['correo']));
        $llave = 'plataforma|' . $correo . '|' . $request->ip();
        $this->limitar($llave);

        $credenciales = ['correo' => $correo, 'password' => $datos['contrasena'], 'activo' => 1];

        if (! Auth::guard('plataforma')->validate($credenciales)) {
            RateLimiter::hit($llave, 300);
            BitacoraPlataforma::registrar('acceso_fallido', "Contraseña incorrecta o cuenta inactiva para {$correo}.", null, 'operador', $correo);
            \App\Support\RegistroSeguridad::evento('consola_login_fallido', ['correo' => $correo]);

            throw ValidationException::withMessages(['correo' => 'El correo o la contraseña no son correctos.']);
        }

        RateLimiter::clear($llave);
        $operador = OperadorPlataforma::where('correo', $correo)->firstOrFail();

        // Con el segundo paso configurado: primero el código, después la sesión
        if ($operador->tieneDosPasos()) {
            $request->session()->regenerate();
            $request->session()->put(self::PENDIENTE, ['id' => $operador->id_operador, 'expira' => now()->addMinutes(self::MINUTOS_DESAFIO)->getTimestamp()]);

            return redirect()->route('plataforma.dos-pasos.desafio');
        }

        // Sin configurar: entra, pero solo puede configurar el segundo paso (VerificarOperador)
        $this->iniciar($request, $operador, verificado: false);

        return redirect()->route('plataforma.dos-pasos.configurar');
    }

    public function desafio(Request $request)
    {
        if (! $this->pendiente($request)) {
            return redirect()->route('plataforma.acceso')->withErrors(['correo' => 'Vuelva a escribir su correo y contraseña.']);
        }

        return view('plataforma.dos-pasos', ['modo' => 'desafio']);
    }

    public function verificar(Request $request)
    {
        $operador = $this->pendiente($request);

        if (! $operador) {
            return redirect()->route('plataforma.acceso')->withErrors(['correo' => 'El tiempo para escribir el código terminó. Vuelva a entrar.']);
        }

        $codigo = (string) $request->validate(['codigo' => ['required', 'string', 'max:20']])['codigo'];
        $llave = 'plataforma-2fa|' . $operador->id_operador;
        $this->limitar($llave);

        if (! DosPasosOperador::verificar($operador, $codigo)) {
            RateLimiter::hit($llave, 300);
            BitacoraPlataforma::registrar('dos_pasos_fallido', "Código de verificación incorrecto para {$operador->correo}.", null, 'operador', $operador->id_operador);

            throw ValidationException::withMessages(['codigo' => 'El código no es correcto o ya se usó. Escriba el que muestra ahora su aplicación.']);
        }

        RateLimiter::clear($llave);
        $request->session()->forget(self::PENDIENTE);
        $this->iniciar($request, $operador, verificado: true);

        return redirect()->intended(route('plataforma.inicio'));
    }

    /** Primera vez: código QR para la aplicación de autenticación. */
    public function configurar(Request $request)
    {
        $operador = Auth::guard('plataforma')->user();

        if ($operador->tieneDosPasos()) {
            return redirect()->route('plataforma.inicio');
        }

        $secreto = $request->session()->get('plataforma.secreto_nuevo') ?: DosPasos::nuevoSecreto();
        $request->session()->put('plataforma.secreto_nuevo', $secreto);
        $url = DosPasosOperador::urlConfiguracion($operador, $secreto);

        return view('plataforma.dos-pasos', [
            'modo' => 'configurar',
            'qr' => DosPasos::qr($url),
            'secreto' => trim(chunk_split($secreto, 4, ' ')),
        ]);
    }

    public function activar(Request $request)
    {
        $operador = Auth::guard('plataforma')->user();
        $secreto = (string) $request->session()->get('plataforma.secreto_nuevo');
        $codigo = (string) $request->validate(['codigo' => ['required', 'string', 'max:20']])['codigo'];

        if ($operador->tieneDosPasos()) {
            return redirect()->route('plataforma.inicio');
        }

        if ($secreto === '' || ! DosPasos::codigoValidoParaSecreto($secreto, preg_replace('/\D/', '', $codigo))) {
            throw ValidationException::withMessages(['codigo' => 'El código no coincide. Revise que escaneó el código de esta pantalla y escriba el que muestra ahora.']);
        }

        DosPasosOperador::activar($operador, $secreto);
        $request->session()->forget('plataforma.secreto_nuevo');
        $request->session()->put(VerificarOperador::VERIFICADO, true);
        BitacoraPlataforma::registrar('dos_pasos_activado', "Verificación en dos pasos activada para {$operador->correo}.", null, 'operador', $operador->id_operador);

        return redirect()->route('plataforma.inicio')->with('success', 'Verificación en dos pasos activada. Desde ahora la consola pedirá el código al entrar.');
    }

    public function destroy(Request $request)
    {
        BitacoraPlataforma::registrar('salida', 'Cierre de sesión en la consola');
        Auth::guard('plataforma')->logout();
        $request->session()->forget([VerificarOperador::VERIFICADO, VerificarOperador::ACTIVIDAD]);
        $request->session()->regenerateToken();

        return redirect()->route('plataforma.acceso');
    }

    private function iniciar(Request $request, OperadorPlataforma $operador, bool $verificado): void
    {
        Auth::guard('plataforma')->login($operador);
        $request->session()->regenerate();
        $request->session()->put(VerificarOperador::VERIFICADO, $verificado);
        $request->session()->put(VerificarOperador::ACTIVIDAD, time());
        $operador->forceFill(['ultimo_acceso' => now()])->save();
        BitacoraPlataforma::registrar('acceso', 'Inicio de sesión en la consola' . ($verificado ? ' (con código de verificación)' : ' (sin segundo paso: debe configurarlo)'), null, 'operador', $operador->id_operador);
    }

    private function pendiente(Request $request): ?OperadorPlataforma
    {
        $pendiente = $request->session()->get(self::PENDIENTE);

        if (! is_array($pendiente) || ($pendiente['expira'] ?? 0) < time()) {
            return null;
        }

        return OperadorPlataforma::where('activo', 1)->find($pendiente['id']);
    }

    private function limitar(string $llave): void
    {
        if (RateLimiter::tooManyAttempts($llave, 5)) {
            $minutos = max(1, (int) ceil(RateLimiter::availableIn($llave) / 60));
            \App\Support\RegistroSeguridad::evento('consola_bloqueada_por_intentos', ['llave' => $llave]);

            throw ValidationException::withMessages([
                'correo' => "Demasiados intentos. Intente de nuevo en {$minutos} " . ($minutos === 1 ? 'minuto.' : 'minutos.'),
            ]);
        }
    }
}

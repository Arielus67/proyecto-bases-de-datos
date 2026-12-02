<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Support\BitacoraPlataforma;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Inicio de sesión de la consola de la plataforma (guard «plataforma»). */
class AccesoController extends Controller
{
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

        $llave = 'plataforma|' . Str::lower($datos['correo']) . '|' . $request->ip();

        if (RateLimiter::tooManyAttempts($llave, 5)) {
            throw ValidationException::withMessages([
                'correo' => 'Demasiados intentos. Intente de nuevo en ' . RateLimiter::availableIn($llave) . ' segundos.',
            ]);
        }

        $valido = Auth::guard('plataforma')->attempt([
            'correo' => Str::lower(trim($datos['correo'])),
            'password' => $datos['contrasena'],
            'activo' => 1,
        ]);

        if (! $valido) {
            RateLimiter::hit($llave, 300);

            throw ValidationException::withMessages(['correo' => 'El correo o la contraseña no son correctos.']);
        }

        RateLimiter::clear($llave);
        $request->session()->regenerate();

        $operador = Auth::guard('plataforma')->user();
        $operador->forceFill(['ultimo_acceso' => now()])->save();
        BitacoraPlataforma::registrar('acceso', 'Inicio de sesión en la consola');

        return redirect()->intended(route('plataforma.inicio'));
    }

    public function destroy(Request $request)
    {
        BitacoraPlataforma::registrar('salida', 'Cierre de sesión en la consola');
        Auth::guard('plataforma')->logout();
        $request->session()->regenerateToken();

        return redirect()->route('plataforma.acceso');
    }
}

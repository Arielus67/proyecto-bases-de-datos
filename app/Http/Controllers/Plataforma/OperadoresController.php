<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\OperadorPlataforma;
use App\Support\BitacoraPlataforma;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Operadores de la consola (superadministradores). Se crean por terminal
 * (php artisan plataforma:operador) para que la contraseña nunca pase por el navegador.
 * Desde aquí se activan o desactivan, nunca el propio ni el último activo.
 */
class OperadoresController extends Controller
{
    public function index()
    {
        return view('plataforma.operadores', [
            'operadores' => OperadorPlataforma::orderByDesc('activo')->orderBy('nombre')->get(),
            'yo' => Auth::guard('plataforma')->id(),
        ]);
    }

    public function activo(Request $request, OperadorPlataforma $operador)
    {
        $activar = $request->validate(['activo' => ['required', 'boolean']])['activo'];

        if (! $activar && (int) $operador->id_operador === (int) Auth::guard('plataforma')->id()) {
            return back()->with('error', 'No puede desactivar su propia cuenta.');
        }

        if (! $activar && $operador->esElUltimoActivo()) {
            return back()->with('error', 'Es el único operador activo: debe quedar al menos uno.');
        }

        $operador->update(['activo' => (bool) $activar]);
        BitacoraPlataforma::registrar($activar ? 'operador_activado' : 'operador_desactivado', "Operador {$operador->nombre} ({$operador->correo}) " . ($activar ? 'activado.' : 'desactivado: su sesión se cierra en su próxima acción.'),
            null, 'operador', $operador->id_operador, ['Activo' => ! $activar], ['Activo' => (bool) $activar]);

        return back()->with('success', "{$operador->nombre} quedó " . ($activar ? 'activo.' : 'desactivado.'));
    }
}

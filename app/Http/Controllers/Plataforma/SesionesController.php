<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\EmpresaCliente;
use App\Support\BitacoraPlataforma;
use App\Support\Plataforma\DirectorioPlataforma;
use App\Support\Plataforma\SesionesPlataforma;
use App\Support\SesionUnica;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Throwable;

/** Sesiones abiertas del personal de todos los restaurantes, con cierre forzado real. */
class SesionesController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'empresa' => ['nullable', 'integer'],
            'estado' => ['nullable', Rule::in(['vigente', 'inactiva'])],
        ]);

        $empresas = DirectorioPlataforma::empresas();
        $sesiones = DirectorioPlataforma::sesiones($empresas)->filter(function (array $u) use ($filtros) {
            return (blank($filtros['empresa'] ?? null) || (int) $u['empresa']->id_empresa === (int) $filtros['empresa'])
                && (blank($filtros['estado'] ?? null) || ($filtros['estado'] === 'vigente') === (bool) $u['sesion']->vigente)
                && (blank($filtros['q'] ?? null) || str_contains(mb_strtolower($u['nombre_completo'] . ' ' . $u['correo'] . ' ' . $u['sesion']->direccion_ip), mb_strtolower(trim($filtros['q']))));
        })->sortByDesc(fn ($u) => $u['sesion']->ultima_actividad)->values();

        return view('plataforma.sesiones', [
            'sesiones' => $sesiones,
            'filtros' => $filtros,
            'empresas' => $empresas->filter(fn ($r) => $r['sesiones'] > 0 || $r['personal']->contains(fn ($p) => $p['sesion'] !== null))->mapWithKeys(fn ($r) => [$r['empresa']->id_empresa => $r['empresa']->nombre]),
            'minutos' => SesionUnica::minutosInactividad(),
        ]);
    }

    public function destroy(EmpresaCliente $empresa, int $sesion)
    {
        try {
            $cerrada = SesionesPlataforma::cerrarSesion($empresa, $sesion);
        } catch (Throwable) {
            return back()->with('error', 'No se pudo leer la base del restaurante para cerrar la sesión.');
        }

        if (! $cerrada) {
            return back()->with('success', 'Esa sesión ya estaba cerrada.');
        }

        BitacoraPlataforma::registrar('sesiones_cerradas', "Sesión de {$cerrada['nombre']} ({$cerrada['correo']}) de «{$empresa->nombre}» cerrada a la fuerza.",
            $empresa->id_empresa, 'usuario', PersonalController::idUsuario($empresa, $cerrada['id_empleado']));

        return back()->with('success', "Se cerró la sesión de {$cerrada['nombre']}: tendrá que entrar de nuevo.");
    }
}

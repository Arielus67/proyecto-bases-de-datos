<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Contratacion;
use App\Support\BitacoraPlataforma;
use App\Support\Plataforma\DirectorioPlataforma;

/**
 * Planes de la plataforma (config/planes.php): qué incluye cada uno, cuántos restaurantes lo
 * usan, los vencimientos próximos y el historial de cambios de plan y renovaciones.
 */
class PlanesController extends Controller
{
    public function index()
    {
        $empresas = DirectorioPlataforma::empresas();
        $planes = collect(config('planes.lista'))->map(fn (array $plan, string $clave) => $plan + [
            'clave' => $clave,
            'restaurantes' => $empresas->filter(fn ($r) => $r['empresa']->plan === $clave)->values(),
            'restricciones' => (array) config("planes.restricciones.{$clave}", []),
        ]);

        $proximos = $empresas->filter(fn ($r) => $r['empresa']->vence_en !== null && in_array($r['situacion'], ['vigente', 'gracia', 'vencida', 'bloqueada'], true)
            && $r['empresa']->diasParaVencer() <= 30)
            ->sortBy(fn ($r) => $r['empresa']->vence_en->getTimestamp())->values();

        $historial = BitacoraPlataforma::consulta()->where('b.accion', 'empresa_editada')->orderByDesc('b.id_evento')->limit(15)->get();
        $renovaciones = Contratacion::with('empresa')->where('tipo', Contratacion::RENOVACION)->orderByDesc('fecha_creacion')->limit(10)->get();

        return view('plataforma.planes', [
            'planes' => $planes,
            'grupos' => config('planes.roles'),
            'proximos' => $proximos,
            'historial' => $historial,
            'renovaciones' => $renovaciones,
        ]);
    }
}

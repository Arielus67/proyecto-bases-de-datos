<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Contratacion;
use App\Support\BitacoraPlataforma;
use App\Support\Formato;
use App\Support\Plataforma\DirectorioPlataforma;
use App\Support\PreciosPlanes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Planes de la plataforma (config/planes.php): qué incluye cada uno, cuántos restaurantes lo
 * usan, los vencimientos próximos y el historial de cambios de plan y renovaciones.
 * Los precios se cambian aquí (PreciosPlanes): rigen de inmediato para lo que se cobre después.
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
            'original' => PreciosPlanes::originales()[$clave] ?? null,
            'editado' => PreciosPlanes::editado($clave),
        ]);

        $proximos = $empresas->filter(fn ($r) => $r['empresa']->vence_en !== null && in_array($r['situacion'], ['vigente', 'gracia', 'vencida', 'bloqueada'], true)
            && $r['empresa']->diasParaVencer() <= 30)
            ->sortBy(fn ($r) => $r['empresa']->vence_en->getTimestamp())->values();

        $historial = BitacoraPlataforma::consulta()->whereIn('b.accion', ['empresa_editada', 'precios_cambiados', 'precios_restablecidos'])->orderByDesc('b.id_evento')->limit(15)->get();
        $renovaciones = Contratacion::with('empresa')->where('tipo', Contratacion::RENOVACION)->orderByDesc('fecha_creacion')->limit(10)->get();

        return view('plataforma.planes', [
            'planes' => $planes,
            'grupos' => config('planes.roles'),
            'proximos' => $proximos,
            'historial' => $historial,
            'renovaciones' => $renovaciones,
        ]);
    }

    /** Cambia el precio mensual, el anual y el del usuario extra de un plan. */
    public function precios(Request $request, string $plan)
    {
        $nombre = $this->nombrePlan($plan);

        $datos = $request->validateWithBag('precios_' . $plan, [
            'mensual' => ['required', 'integer', 'min:100', 'max:5000000'],
            'anual' => ['required', 'integer', 'min:100', 'max:60000000'],
            'usuario_extra' => ['required', 'integer', 'min:0', 'max:1000000'],
        ], [
            'integer' => 'Escriba el monto en colones, sin decimales.',
        ], [
            'mensual' => 'precio mensual',
            'anual' => 'precio anual',
            'usuario_extra' => 'precio del usuario extra',
        ]);

        // Un plan anual más caro que doce meses no tiene sentido: casi siempre es un cero de más
        if ((int) $datos['anual'] > (int) $datos['mensual'] * 12) {
            return back()->withInput()->withErrors(['anual' => 'El precio anual no puede ser mayor que 12 meses del mensual (' . Formato::monto((int) $datos['mensual'] * 12) . ').'], 'precios_' . $plan);
        }

        $antes = PreciosPlanes::actuales()[$plan];
        $cambios = array_diff_assoc(array_map('intval', $datos), array_map('intval', $antes));

        if ($cambios === []) {
            return redirect()->route('plataforma.planes')->with('success', "Los precios de {$nombre} no cambiaron.");
        }

        PreciosPlanes::guardar($plan, $datos, Auth::guard('plataforma')->id());

        $legible = fn (array $precios) => collect($precios)->mapWithKeys(fn ($valor, $campo) => [PreciosPlanes::CAMPOS[$campo] => Formato::monto($valor)])->all();
        BitacoraPlataforma::registrar('precios_cambiados', "Cambió los precios del plan {$nombre}.", entidad: 'plan', idEntidad: $plan,
            antes: $legible(array_intersect_key($antes, $cambios)), despues: $legible($cambios));

        return redirect()->route('plataforma.planes')->with('success', "Precios de {$nombre} guardados. Ya se muestran en la página comercial y se cobran en las contrataciones y renovaciones nuevas.");
    }

    /** Vuelve a los precios de config/planes.php. */
    public function restablecer(string $plan)
    {
        $nombre = $this->nombrePlan($plan);
        $antes = PreciosPlanes::actuales()[$plan];

        if (! PreciosPlanes::editado($plan)) {
            return redirect()->route('plataforma.planes')->with('success', "{$nombre} ya tiene los precios de lista.");
        }

        PreciosPlanes::restablecer($plan);

        $legible = fn (array $precios) => collect($precios)->mapWithKeys(fn ($valor, $campo) => [PreciosPlanes::CAMPOS[$campo] => Formato::monto($valor)])->all();
        BitacoraPlataforma::registrar('precios_restablecidos', "Volvió a los precios de lista del plan {$nombre}.", entidad: 'plan', idEntidad: $plan,
            antes: $legible($antes), despues: $legible(PreciosPlanes::actuales()[$plan]));

        return redirect()->route('plataforma.planes')->with('success', "{$nombre} volvió a los precios de lista.");
    }

    private function nombrePlan(string $plan): string
    {
        $datos = config("planes.lista.{$plan}");
        abort_unless(is_array($datos), 404);

        return (string) $datos['nombre'];
    }
}

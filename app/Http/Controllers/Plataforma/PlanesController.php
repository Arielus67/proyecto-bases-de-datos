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
use Illuminate\Validation\Rule;

/**
 * Planes de la plataforma: qué incluye cada uno, cuántos restaurantes lo usan, los vencimientos
 * próximos y el historial de cambios.
 *
 * Cada plan se edita completo aquí (PreciosPlanes): precios en colones y en dólares, nombre,
 * descripción y beneficios (también en inglés), usuarios incluidos, si se muestra, si es el
 * recomendado y una promoción por tiempo limitado. También se crean planes nuevos, que toman las
 * funciones de un plan de lista. Todo rige de inmediato para lo que se cobre después; lo ya
 * cobrado no cambia.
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
            'de_lista' => PreciosPlanes::deLista($clave),
            'editado' => PreciosPlanes::editado($clave),
        ]);

        $proximos = $empresas->filter(fn ($r) => $r['empresa']->vence_en !== null && in_array($r['situacion'], ['vigente', 'gracia', 'vencida', 'bloqueada'], true)
            && $r['empresa']->diasParaVencer() <= 30)
            ->sortBy(fn ($r) => $r['empresa']->vence_en->getTimestamp())->values();

        $historial = BitacoraPlataforma::consulta()
            ->whereIn('b.accion', ['empresa_editada', 'precios_cambiados', 'precios_restablecidos', 'plan_editado', 'plan_creado', 'plan_eliminado'])
            ->orderByDesc('b.id_evento')->limit(15)->get();
        $renovaciones = Contratacion::with('empresa')->where('tipo', Contratacion::RENOVACION)->orderByDesc('fecha_creacion')->limit(10)->get();

        return view('plataforma.planes', [
            'planes' => $planes,
            'grupos' => config('planes.roles'),
            'proximos' => $proximos,
            'historial' => $historial,
            'renovaciones' => $renovaciones,
        ]);
    }

    public function crear()
    {
        return view('plataforma.plan-editar', $this->datosFormulario(null, [
            'usuarios' => ['administrador' => 1, 'mesero' => 2, 'cajero' => 1, 'cocina' => 1],
            'visible' => true,
            'funciones' => 'profesional',
            'orden' => count((array) config('planes.lista')) + 1,
        ]));
    }

    public function editar(string $plan)
    {
        $this->nombrePlan($plan);

        return view('plataforma.plan-editar', $this->datosFormulario($plan, PreciosPlanes::deLaConsola($plan)));
    }

    public function guardarNuevo(Request $request)
    {
        $clave = (string) $request->input('clave');
        $datos = $this->validar($request, null);

        PreciosPlanes::guardarPlan($clave, $datos, Auth::guard('plataforma')->id());
        $this->dejarUnSoloDestacado($clave, $datos);

        BitacoraPlataforma::registrar('plan_creado', "Creó el plan {$datos['nombre']} ({$clave}), con las funciones de " . config("planes.lista.{$datos['funciones']}.nombre") . '.',
            entidad: 'plan', idEntidad: $clave, despues: $this->resumen($datos));

        return redirect()->route('plataforma.planes')->with('success', "Plan {$datos['nombre']} creado." . ($datos['visible'] ? ' Ya se muestra en la página comercial.' : ' Está oculto: actívelo cuando quiera mostrarlo.'));
    }

    public function actualizar(Request $request, string $plan)
    {
        $nombre = $this->nombrePlan($plan);
        $datos = $this->validar($request, $plan);
        $antes = PreciosPlanes::deLaConsola($plan);

        $cambios = array_diff_assoc($this->resumen($datos), $this->resumen($antes));
        if ($cambios === []) {
            return redirect()->route('plataforma.planes')->with('success', "{$nombre} no cambió.");
        }

        PreciosPlanes::guardarPlan($plan, $datos, Auth::guard('plataforma')->id());
        $this->dejarUnSoloDestacado($plan, $datos);

        BitacoraPlataforma::registrar('plan_editado', "Editó el plan {$datos['nombre']}.", entidad: 'plan', idEntidad: $plan,
            antes: array_intersect_key($this->resumen($antes), $cambios), despues: $cambios);

        return redirect()->route('plataforma.planes')->with('success', "Plan {$datos['nombre']} guardado. Rige desde ya en la página comercial, al contratar y al renovar; lo ya cobrado no cambia.");
    }

    /** Un plan de lista vuelve a config/planes.php; uno creado aquí se elimina (si nadie lo usa). */
    public function restablecer(string $plan)
    {
        $nombre = $this->nombrePlan($plan);
        $antes = PreciosPlanes::deLaConsola($plan);

        if (! PreciosPlanes::deLista($plan)) {
            $enUso = DirectorioPlataforma::empresas()->filter(fn ($r) => $r['empresa']->plan === $plan)->count();
            if ($enUso > 0) {
                return redirect()->route('plataforma.planes')->with('error', "{$nombre} lo usan {$enUso} " . ($enUso === 1 ? 'restaurante' : 'restaurantes') . ': cámbielos de plan o, en vez de eliminarlo, ocúltelo.');
            }

            PreciosPlanes::restablecer($plan);
            BitacoraPlataforma::registrar('plan_eliminado', "Eliminó el plan {$nombre} ({$plan}).", entidad: 'plan', idEntidad: $plan, antes: $this->resumen($antes));

            return redirect()->route('plataforma.planes')->with('success', "Plan {$nombre} eliminado.");
        }

        if (! PreciosPlanes::editado($plan)) {
            return redirect()->route('plataforma.planes')->with('success', "{$nombre} ya tiene los valores de lista.");
        }

        PreciosPlanes::restablecer($plan);
        BitacoraPlataforma::registrar('precios_restablecidos', "Volvió a los valores de lista del plan {$nombre}.", entidad: 'plan', idEntidad: $plan,
            antes: $this->resumen($antes), despues: $this->resumen(PreciosPlanes::deLaConsola($plan)));

        return redirect()->route('plataforma.planes')->with('success', "{$nombre} volvió a los valores de lista.");
    }

    private function validar(Request $request, ?string $plan): array
    {
        $nuevo = $plan === null;
        $roles = array_keys((array) config('planes.roles'));

        $reglas = [
            'nombre' => ['required', 'string', 'max:40'],
            'descripcion' => ['nullable', 'string', 'max:200'],
            'mensual' => ['required', 'integer', 'min:100', 'max:5000000'],
            'anual' => ['required', 'integer', 'min:100', 'max:60000000'],
            'usuario_extra' => ['required', 'integer', 'min:0', 'max:1000000'],
            'usd_mensual' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:10000'],
            'usd_anual' => ['required', 'numeric', 'decimal:0,2', 'min:1', 'max:120000'],
            'usd_usuario_extra' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:2000'],
            'usuarios' => ['required', 'array'],
            'usuarios.administrador' => ['required', 'integer', 'min:1', 'max:50'],
            'incluye_anterior' => ['nullable', 'string', 'max:80'],
            'incluye' => ['nullable', 'string', 'max:3000'],
            'en_nombre' => ['nullable', 'string', 'max:40'],
            'en_descripcion' => ['nullable', 'string', 'max:200'],
            'en_incluye_anterior' => ['nullable', 'string', 'max:80'],
            'en_incluye' => ['nullable', 'string', 'max:3000'],
            'orden' => ['required', 'integer', 'min:1', 'max:99'],
            'promo_porcentaje' => ['nullable', 'integer', 'min:1', 'max:90'],
            'promo_hasta' => ['nullable', 'required_with:promo_porcentaje', 'date', 'after_or_equal:today'],
            'promo_etiqueta' => ['nullable', 'string', 'max:40'],
            'promo_etiqueta_en' => ['nullable', 'string', 'max:40'],
        ];

        foreach ($roles as $rol) {
            if ($rol !== 'administrador') {
                $reglas["usuarios.{$rol}"] = ['required', 'integer', 'min:0', 'max:500'];
            }
        }

        if ($nuevo) {
            $reglas['clave'] = ['required', 'string', 'regex:/^[a-z][a-z0-9_]{1,19}$/', Rule::notIn(array_keys((array) config('planes.lista')))];
            $reglas['funciones'] = ['required', Rule::in(array_keys(PreciosPlanes::planesOriginales()))];
        }

        $v = $request->validate($reglas, [
            'clave.regex' => 'Use de 2 a 20 letras minúsculas, números o guion bajo, empezando con una letra (ej. «temporada»).',
            'clave.not_in' => 'Ya hay un plan con esa clave.',
            'mensual.integer' => 'Escriba el monto en colones, sin decimales.',
            'anual.integer' => 'Escriba el monto en colones, sin decimales.',
            'usuario_extra.integer' => 'Escriba el monto en colones, sin decimales.',
            'promo_hasta.required_with' => 'Indique hasta qué día rige la promoción.',
            'promo_hasta.after_or_equal' => 'La promoción tiene que terminar hoy o después.',
        ], [
            'mensual' => 'precio mensual', 'anual' => 'precio anual', 'usuario_extra' => 'precio del usuario extra',
            'usd_mensual' => 'precio mensual en dólares', 'usd_anual' => 'precio anual en dólares', 'usd_usuario_extra' => 'usuario extra en dólares',
            'usuarios.administrador' => 'administradores', 'promo_porcentaje' => 'descuento', 'promo_hasta' => 'fecha de fin',
        ]);

        // Un plan anual más caro que doce meses no tiene sentido: casi siempre es un cero de más
        $errores = [];
        if ((int) $v['anual'] > (int) $v['mensual'] * 12) {
            $errores['anual'] = 'El precio anual no puede ser mayor que 12 meses del mensual (' . Formato::monto((int) $v['mensual'] * 12) . ').';
        }
        if ((float) $v['usd_anual'] > (float) $v['usd_mensual'] * 12) {
            $errores['usd_anual'] = 'El precio anual no puede ser mayor que 12 meses del mensual (' . Formato::monto((float) $v['usd_mensual'] * 12, 'USD') . ').';
        }
        if ($errores !== []) {
            throw \Illuminate\Validation\ValidationException::withMessages($errores);
        }

        $lineas = fn (?string $texto) => array_values(array_filter(array_map(fn ($l) => mb_substr(trim($l), 0, 140), preg_split('/\R/', (string) $texto)), fn ($l) => $l !== ''));

        $datos = [
            'nombre' => trim($v['nombre']),
            'descripcion' => trim((string) ($v['descripcion'] ?? '')),
            'mensual' => (int) $v['mensual'],
            'anual' => (int) $v['anual'],
            'usuario_extra' => (int) $v['usuario_extra'],
            'usd' => ['mensual' => $this->dolares($v['usd_mensual']), 'anual' => $this->dolares($v['usd_anual']), 'usuario_extra' => $this->dolares($v['usd_usuario_extra'])],
            'usuarios' => collect($roles)->mapWithKeys(fn ($rol) => [$rol => (int) $v['usuarios'][$rol]])->all(),
            'incluye_anterior' => trim((string) ($v['incluye_anterior'] ?? '')),
            'incluye' => $lineas($v['incluye'] ?? ''),
            'en' => array_filter([
                'nombre' => trim((string) ($v['en_nombre'] ?? '')),
                'descripcion' => trim((string) ($v['en_descripcion'] ?? '')),
                'incluye_anterior' => trim((string) ($v['en_incluye_anterior'] ?? '')),
                'incluye' => $lineas($v['en_incluye'] ?? ''),
            ]),
            'visible' => $request->boolean('visible'),
            'destacado' => $request->boolean('destacado'),
            'orden' => (int) $v['orden'],
            'promocion' => empty($v['promo_porcentaje']) ? null : [
                'porcentaje' => (int) $v['promo_porcentaje'],
                'hasta' => \Illuminate\Support\Carbon::parse($v['promo_hasta'])->toDateString(),
                'etiqueta' => trim((string) ($v['promo_etiqueta'] ?? '')),
                'etiqueta_en' => trim((string) ($v['promo_etiqueta_en'] ?? '')),
            ],
        ];

        if ($nuevo) {
            $datos['funciones'] = $v['funciones'];
        } elseif (! PreciosPlanes::deLista($plan)) {
            $datos['funciones'] = config("planes.lista.{$plan}.funciones");
        }

        return $datos;
    }

    /** Solo un plan lleva la marca de recomendado: al marcar uno, se quita de los demás. */
    private function dejarUnSoloDestacado(string $plan, array $datos): void
    {
        if (! $datos['destacado']) {
            return;
        }

        foreach ((array) config('planes.lista') as $clave => $otro) {
            if ($clave !== $plan && ! empty($otro['destacado'])) {
                PreciosPlanes::guardarPlan($clave, ['destacado' => false] + PreciosPlanes::deLaConsola($clave), Auth::guard('plataforma')->id());
            }
        }
    }

    /** Los campos que se comparan y se anotan en la auditoría, legibles. */
    private function resumen(array $p): array
    {
        $promo = $p['promocion'] ?? null;

        return [
            'Nombre' => (string) ($p['nombre'] ?? ''),
            'Descripción' => (string) ($p['descripcion'] ?? ''),
            'Mensual' => Formato::monto($p['mensual'] ?? 0, 'CRC'),
            'Anual' => Formato::monto($p['anual'] ?? 0, 'CRC'),
            'Usuario extra' => Formato::monto($p['usuario_extra'] ?? 0, 'CRC'),
            'Mensual (USD)' => Formato::monto($p['usd']['mensual'] ?? 0, 'USD'),
            'Anual (USD)' => Formato::monto($p['usd']['anual'] ?? 0, 'USD'),
            'Usuario extra (USD)' => Formato::monto($p['usd']['usuario_extra'] ?? 0, 'USD'),
            'Usuarios incluidos' => collect($p['usuarios'] ?? [])->map(fn ($n, $rol) => "{$rol} {$n}")->implode(', '),
            'Beneficios' => implode(' · ', array_merge([(string) ($p['incluye_anterior'] ?? '')], (array) ($p['incluye'] ?? []))),
            'En inglés' => json_encode($p['en'] ?? [], JSON_UNESCAPED_UNICODE),
            'Visible' => ($p['visible'] ?? true) ? 'Sí' : 'No',
            'Recomendado' => ! empty($p['destacado']) ? 'Sí' : 'No',
            'Orden' => (string) ($p['orden'] ?? ''),
            'Promoción' => $promo ? "−{$promo['porcentaje']} % hasta {$promo['hasta']}" . ($promo['etiqueta'] ? " («{$promo['etiqueta']}»)" : '') : 'Ninguna',
        ];
    }

    private function datosFormulario(?string $plan, array $valores): array
    {
        return [
            'plan' => $plan,
            'valores' => $valores,
            'deLista' => $plan !== null && PreciosPlanes::deLista($plan),
            'original' => $plan !== null ? (PreciosPlanes::planesOriginales()[$plan] ?? null) : null,
            'bases' => collect(PreciosPlanes::planesOriginales())->map(fn ($p) => $p['nombre'])->all(),
            'grupos' => config('planes.roles'),
            'restaurantes' => $plan !== null ? DirectorioPlataforma::empresas()->filter(fn ($r) => $r['empresa']->plan === $plan)->count() : 0,
        ];
    }

    private function dolares(mixed $valor): int|float
    {
        $valor = round((float) $valor, 2);

        return fmod($valor, 1.0) == 0.0 ? (int) $valor : $valor;
    }

    private function nombrePlan(string $plan): string
    {
        $datos = config("planes.lista.{$plan}");
        abort_unless(is_array($datos), 404);

        return (string) $datos['nombre'];
    }
}

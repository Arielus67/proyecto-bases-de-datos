<?php

namespace App\Http\Controllers;

use App\Models\EmpresaCliente;
use App\Support\Empresa;
use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Pantallas de la empresa en la plataforma multiempresa:
 *  - Bienvenida: la primera vez, el administrador escribe el nombre de su empresa.
 *  - Mi plan: plan contratado, vigencia, usuarios en uso, lo que incluye y cómo renovarlo.
 */
class PlanEmpresaController extends Controller
{
    /** Campos de sp_empresa_actualizar (los mismos que guarda Administración → Empresa). */
    private const CAMPOS_EMPRESA = [
        'nombre_comercial', 'razon_social', 'tipo_identificacion', 'identificacion', 'actividad_economica',
        'telefono', 'correo', 'sitio_web', 'pais', 'provincia', 'canton', 'distrito', 'direccion',
        'tasa_iva', 'tasa_servicio', 'mensaje_ticket', 'responsable_datos', 'correo_privacidad',
        'dias_retencion_bitacora', 'logo',
    ];

    public function bienvenida(Request $request)
    {
        $empresa = $this->empresa();

        if ($empresa->configurada) {
            return redirect()->to($request->user()->rutaInicio() ?? route('inicio'));
        }

        return view('auth.bienvenida', [
            'empresaCliente' => $empresa,
            'nombre' => Empresa::nombre() ?: $empresa->nombre,
        ]);
    }

    public function guardarBienvenida(Request $request)
    {
        $empresa = $this->empresa();

        $datos = $request->validate([
            'nombre_comercial' => ['required', 'string', 'max:100'],
        ], [], ['nombre_comercial' => 'nombre de la empresa']);

        $nombre = Str::squish($datos['nombre_comercial']);
        $actuales = (array) Empresa::datos();
        $parametros = [];

        foreach (self::CAMPOS_EMPRESA as $campo) {
            $parametros[$campo] = $actuales[$campo] ?? null;
        }

        $parametros['nombre_comercial'] = $nombre;

        try {
            Sp::ejecutar('sp_empresa_actualizar', $parametros);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $this->mensajeSql($e));
        }

        $empresa->update(['nombre' => $nombre, 'configurada' => true]);
        Empresa::olvidar();

        return redirect()->to($request->user()->rutaInicio() ?? route('inicio'))
            ->with('success', "¡Listo! {$nombre} ya aparece en el menú, los tiquetes y el inicio de sesión. Complete los datos fiscales en Administración → Empresa.");
    }

    public function plan()
    {
        $empresa = $this->empresa();
        $plan = (array) config("planes.lista.{$empresa->plan}", []);
        $incluidos = PlanEmpresa::incluidos($empresa);
        $enUso = PlanEmpresa::enUso();

        // Tabla comparativa: [texto, esencial, profesional, premium]
        $columna = ['esencial' => 1, 'profesional' => 2, 'premium' => 3][$empresa->plan] ?? 3;
        $noIncluye = collect(config('planes.comparacion'))
            ->filter(fn ($fila) => ($fila[$columna] ?? true) === false)
            ->pluck(0)
            ->values();

        return view('admin.plan.index', [
            'empresaCliente' => $empresa,
            'plan' => $plan,
            'incluidos' => $incluidos,
            'enUso' => $enUso,
            'extraEnUso' => PlanEmpresa::extraEnUso($empresa, $enUso),
            'roles' => config('planes.roles'),
            'noIncluye' => $noIncluye,
            'enlaceRenovar' => route('contratar.formulario', [
                'plan' => $empresa->plan, 'periodo' => $empresa->periodo, 'extra' => $empresa->usuarios_extra, 'renovar' => 1,
            ]),
        ]);
    }

    private function empresa(): EmpresaCliente
    {
        $empresa = Inquilino::actual();
        abort_unless($empresa !== null, 404);

        return $empresa;
    }
}

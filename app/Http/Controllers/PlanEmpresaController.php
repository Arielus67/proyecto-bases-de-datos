<?php

namespace App\Http\Controllers;

use App\Models\EmpresaCliente;
use App\Support\Empresa;
use App\Support\Inquilino;
use App\Support\Pais;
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
            'paises' => Pais::lista(),
            'pais' => $this->paisContratado($empresa) ?? Pais::codigo(),
        ]);
    }

    /** País que el cliente eligió al contratar (la bienvenida lo propone). */
    private function paisContratado(EmpresaCliente $empresa): ?string
    {
        try {
            $pais = \App\Models\Contratacion::where('id_empresa', $empresa->id_empresa)
                ->orderByDesc('id_contratacion')->value('pais');
        } catch (\Throwable) {
            return null;
        }

        return Pais::existe($pais) ? $pais : null;
    }

    public function guardarBienvenida(Request $request)
    {
        $empresa = $this->empresa();

        $datos = $request->validate([
            'nombre_comercial' => ['required', 'string', 'max:100'],
            'pais' => ['required', 'string', \Illuminate\Validation\Rule::in(array_keys(Pais::lista()))],
        ], [], ['nombre_comercial' => 'nombre de la empresa', 'pais' => 'país']);

        $nombre = Str::squish($datos['nombre_comercial']);
        $actuales = (array) Empresa::datos();
        $parametros = [];

        foreach (self::CAMPOS_EMPRESA as $campo) {
            $parametros[$campo] = $actuales[$campo] ?? null;
        }

        $parametros['nombre_comercial'] = $nombre;
        $parametros['pais'] = $datos['pais'];

        try {
            Sp::ejecutar('sp_empresa_actualizar', $parametros);
            // Moneda, impuestos y formas de pago de su país
            Pais::configurar($datos['pais']);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $this->mensajeSql($e));
        }

        $empresa->update(['nombre' => $nombre, 'configurada' => true]);
        Empresa::olvidar();

        return redirect()->to($request->user()->rutaInicio() ?? route('inicio'))
            ->with('success', "¡Listo! {$nombre} quedó configurado para " . Pais::datos($datos['pais'])['nombre'] . ' (' . Pais::datos($datos['pais'])['nombre_moneda'] . '). Complete los datos fiscales en Administración → Empresa.');
    }

    public function plan()
    {
        $empresa = $this->empresa();
        $plan = (array) config("planes.lista.{$empresa->plan}", []);
        $incluidos = PlanEmpresa::incluidos($empresa);
        $enUso = PlanEmpresa::enUso();

        // Tabla comparativa: [texto, esencial, profesional, premium]
        $columna = \App\Support\PreciosPlanes::columnaComparacion((string) $empresa->plan);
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

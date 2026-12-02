<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Contratacion;
use App\Models\Empleado;
use App\Models\EmpresaCliente;
use App\Models\Estacion;
use App\Models\Rol;
use App\Support\AprovisionadorEmpresa;
use App\Support\BitacoraPlataforma;
use App\Support\Empresa;
use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use App\Support\SesionUnica;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Consola de la plataforma: todas las empresas, su plan y vigencia, su personal y sus pagos.
 * Cada consulta a los datos de una empresa se hace dentro de Inquilino::conEmpresa().
 */
class EmpresasController extends Controller
{
    public function index(Request $request)
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(['vigente', 'gracia', 'vencida', 'suspendida', 'creando'])],
            'plan' => ['nullable', Rule::in(array_keys(config('planes.lista')))],
        ]);

        $todas = EmpresaCliente::orderBy('nombre')->get();
        $filas = $todas->map(fn (EmpresaCliente $empresa) => $this->resumen($empresa));

        $visibles = $filas->filter(function (array $fila) use ($filtros) {
            $empresa = $fila['empresa'];

            if (filled($filtros['q'] ?? null)) {
                $texto = mb_strtolower($filtros['q']);
                $buscable = mb_strtolower($empresa->nombre . ' ' . $empresa->base_datos . ' ' . ($fila['admin'] ?? ''));

                if (! str_contains($buscable, $texto)) {
                    return false;
                }
            }

            return (blank($filtros['estado'] ?? null) || $fila['situacion'] === $filtros['estado'])
                && (blank($filtros['plan'] ?? null) || $empresa->plan === $filtros['plan']);
        })->values();

        $desde = now()->subDays(30);
        $ingresos30 = (float) Contratacion::where('estado', Contratacion::PAGADA)->where('fecha_pago', '>=', $desde)->sum('total');

        return view('plataforma.inicio', [
            'filas' => $visibles,
            'filtros' => $filtros,
            'indicadores' => [
                'activas' => $filas->whereIn('situacion', ['vigente', 'gracia'])->count(),
                'atencion' => $filas->whereIn('situacion', ['gracia', 'vencida'])->count(),
                'suspendidas' => $filas->where('situacion', 'suspendida')->count(),
                'mensual' => $filas->whereIn('situacion', ['vigente', 'gracia'])->sum('mensual'),
                'ingresos30' => $ingresos30,
                'usuarios' => $filas->sum('usuarios'),
            ],
            'planes' => config('planes.lista'),
            'bitacora' => BitacoraPlataforma::recientes(8),
        ]);
    }

    public function create()
    {
        return view('plataforma.crear', ['planes' => config('planes.lista')]);
    }

    public function store(Request $request)
    {
        $datos = $this->validarEmpresa($request, nueva: true);

        try {
            $empresa = AprovisionadorEmpresa::crearManual($datos);
        } catch (Throwable $e) {
            Log::error('Consola: no se pudo crear la empresa', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'No se pudo crear la empresa: ' . $e->getMessage());
        }

        $enlace = AprovisionadorEmpresa::enlaceBienvenida($empresa, mb_strtolower(trim($datos['correo_admin'])));
        BitacoraPlataforma::registrar('empresa_creada', "Empresa «{$empresa->nombre}» creada a mano (plan {$empresa->plan}, base {$empresa->base_datos}).", $empresa->id_empresa);

        return redirect()->route('plataforma.empresas.show', $empresa)
            ->with('success', "«{$empresa->nombre}» quedó creada con su base {$empresa->base_datos}.")
            ->with('enlace', ['titulo' => 'Enlace para que el administrador cree su contraseña', 'url' => $enlace, 'correo' => $datos['correo_admin']]);
    }

    public function show(EmpresaCliente $empresa)
    {
        $datos = ['empleados' => collect(), 'roles' => collect(), 'estaciones' => collect(), 'enUso' => null, 'nombreComercial' => null, 'error' => null];

        if ($empresa->estado !== EmpresaCliente::CREANDO) {
            try {
                $datos = Inquilino::conEmpresa($empresa, fn () => [
                    'empleados' => Empleado::with(['rol.permisos', 'sesionActiva'])->orderByDesc('activo')->orderBy('apellido')->orderBy('nombre')->get()
                        ->map(fn (Empleado $e) => ['empleado' => $e, 'grupo' => PlanEmpresa::grupoDeRol($e->rol)]),
                    'roles' => Rol::with('permisos')->orderBy('nombre_rol')->get()
                        ->map(fn (Rol $r) => ['id' => $r->id_rol, 'nombre' => $r->nombre_rol, 'puesto' => $r->puestoOperativo(), 'grupo' => PlanEmpresa::grupoDeRol($r)]),
                    'estaciones' => Estacion::orderBy('nombre_estacion')->pluck('nombre_estacion', 'id_estacion'),
                    'enUso' => PlanEmpresa::enUso(),
                    'nombreComercial' => Empresa::nombre(),
                    'error' => null,
                ]);
            } catch (Throwable $e) {
                $datos['error'] = 'No se pudo leer la base ' . $empresa->base_datos . ': ' . $this->mensajeSql($e);
            }
        }

        return view('plataforma.empresa', $datos + [
            'cliente' => $empresa,
            'incluidos' => PlanEmpresa::incluidos($empresa),
            'planes' => config('planes.lista'),
            'gruposPlan' => config('planes.roles'),
            'contrataciones' => Contratacion::where('id_empresa', $empresa->id_empresa)->orderByDesc('fecha_creacion')->limit(20)->get(),
            'bitacora' => BitacoraPlataforma::recientes(15, $empresa->id_empresa),
        ]);
    }

    public function update(Request $request, EmpresaCliente $empresa)
    {
        $datos = $this->validarEmpresa($request, nueva: false);
        $antes = $empresa->only(['nombre', 'plan', 'periodo', 'usuarios_extra']) + ['vence_en' => $empresa->vence_en?->toDateString()];

        $empresa->update([
            'nombre' => $datos['nombre'],
            'plan' => $datos['plan'],
            'periodo' => $datos['periodo'],
            'usuarios_extra' => $datos['usuarios_extra'],
            'vence_en' => $datos['vence_en'] ?: null,
        ]);

        $despues = $empresa->only(['nombre', 'plan', 'periodo', 'usuarios_extra']) + ['vence_en' => $empresa->vence_en?->toDateString()];
        $cambios = collect($despues)->filter(fn ($valor, $campo) => $antes[$campo] != $valor)
            ->map(fn ($valor, $campo) => "{$campo}: " . ($antes[$campo] ?? '—') . ' → ' . ($valor ?? '—'))->implode('; ');

        if ($cambios !== '') {
            BitacoraPlataforma::registrar('empresa_editada', $cambios, $empresa->id_empresa);
        }

        return redirect()->route('plataforma.empresas.show', $empresa)->with('success', $cambios !== '' ? 'Cambios guardados.' : 'No había cambios que guardar.');
    }

    public function estado(Request $request, EmpresaCliente $empresa)
    {
        $suspender = $request->validate(['accion' => ['required', Rule::in(['suspender', 'reactivar'])]])['accion'] === 'suspender';

        abort_if($empresa->estado === EmpresaCliente::CREANDO, 422, 'La empresa todavía se está creando.');
        abort_if($suspender && Inquilino::esPrincipal($empresa), 422, 'La empresa principal no se puede suspender.');

        $empresa->update(['estado' => $suspender ? EmpresaCliente::SUSPENDIDA : EmpresaCliente::ACTIVA]);

        // Al suspender se cierran las sesiones abiertas del personal
        if ($suspender) {
            try {
                Inquilino::conEmpresa($empresa, function () {
                    Empleado::pluck('id_empleado')->each(fn ($id) => SesionUnica::cerrar((int) $id));
                });
            } catch (Throwable $e) {
                Log::warning('Consola: no se pudieron cerrar las sesiones al suspender', ['empresa' => $empresa->id_empresa, 'error' => $e->getMessage()]);
            }
        }

        BitacoraPlataforma::registrar($suspender ? 'empresa_suspendida' : 'empresa_reactivada', "«{$empresa->nombre}» " . ($suspender ? 'suspendida' : 'reactivada') . '.', $empresa->id_empresa);

        return back()->with('success', $suspender
            ? "«{$empresa->nombre}» quedó suspendida: nadie de su personal puede entrar."
            : "«{$empresa->nombre}» está activa otra vez.");
    }

    public function contrataciones(Request $request)
    {
        $estado = $request->validate(['estado' => ['nullable', Rule::in(['PAGADA', 'PENDIENTE', 'RECHAZADA'])]])['estado'] ?? null;

        return view('plataforma.contrataciones', [
            'contrataciones' => Contratacion::with('empresa')
                ->when($estado, fn ($q) => $q->where('estado', $estado))
                ->orderByDesc('fecha_creacion')
                ->paginate(25)
                ->withQueryString(),
            'estado' => $estado,
            'planes' => config('planes.lista'),
        ]);
    }

    /** Fila del listado: situación del plan, usuarios activos, administrador y valor mensual. */
    private function resumen(EmpresaCliente $empresa): array
    {
        $situacion = match (true) {
            $empresa->estado === EmpresaCliente::CREANDO => 'creando',
            $empresa->estado === EmpresaCliente::SUSPENDIDA => 'suspendida',
            default => $empresa->vigencia(),
        };

        $usuarios = null;
        $admin = null;

        if ($empresa->estado !== EmpresaCliente::CREANDO) {
            try {
                [$usuarios, $admin] = Inquilino::conEmpresa($empresa, fn () => [
                    Empleado::where('activo', 1)->count(),
                    Empleado::where('activo', 1)->whereHas('rol', fn ($q) => $q->where('nombre_rol', 'Administrador'))->orderBy('id_empleado')->value('correo'),
                ]);
            } catch (Throwable) {
                // Base inaccesible: la fila se muestra igual, sin conteo
            }
        }

        $plan = (array) config("planes.lista.{$empresa->plan}", []);
        $mensual = $empresa->periodo === 'anual'
            ? (float) ($plan['anual'] ?? 0) / 12
            : (float) ($plan['mensual'] ?? 0);
        $mensual += $empresa->usuarios_extra * (float) ($plan['usuario_extra'] ?? 0);

        return [
            'empresa' => $empresa,
            'situacion' => $situacion,
            'usuarios' => $usuarios,
            'limite' => array_sum(PlanEmpresa::incluidos($empresa)) + $empresa->usuarios_extra,
            'admin' => $admin,
            'mensual' => Inquilino::esPrincipal($empresa) ? 0 : $mensual,
        ];
    }

    private function validarEmpresa(Request $request, bool $nueva): array
    {
        return $request->validate([
            'nombre' => ['required', 'string', 'max:100'],
            'plan' => ['required', Rule::in(array_keys(config('planes.lista')))],
            'periodo' => ['required', Rule::in(['mensual', 'anual'])],
            'usuarios_extra' => ['required', 'integer', 'min:0', 'max:200'],
            'vence_en' => ['nullable', 'date'],
        ] + ($nueva ? [
            'nombre_admin' => ['required', 'string', 'max:50'],
            'apellido_admin' => ['required', 'string', 'max:50'],
            'correo_admin' => ['required', 'email', 'max:100'],
        ] : []), [], [
            'usuarios_extra' => 'usuarios extra',
            'vence_en' => 'vencimiento',
            'nombre_admin' => 'nombre',
            'apellido_admin' => 'apellidos',
            'correo_admin' => 'correo',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Contratacion;
use App\Models\CuentaEmpresa;
use App\Models\EmpresaCliente;
use App\Models\Estacion;
use App\Models\Rol;
use App\Support\AprovisionadorEmpresa;
use App\Support\BitacoraPlataforma;
use App\Support\Empresa;
use App\Support\Inquilino;
use App\Support\PlanEmpresa;
use App\Support\Plataforma\Csv;
use App\Support\Plataforma\DirectorioPlataforma;
use App\Support\Plataforma\SesionesPlataforma;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Consola de la plataforma: todos los restaurantes, su plan y vigencia, su estado (activo,
 * desactivado, suspendido, bloqueado, eliminado), su personal, sus sesiones y sus pagos.
 * Cada consulta a los datos de un restaurante se hace dentro de Inquilino::conEmpresa().
 */
class EmpresasController extends Controller
{
    /** Situaciones por las que se filtra la lista. */
    public const SITUACIONES = [
        'vigente' => 'Vigentes',
        'por_vencer' => 'Por vencer',
        'gracia' => 'En gracia',
        'vencida' => 'Vencidos',
        'bloqueada' => 'Bloqueados',
        'suspendida' => 'Suspendidos',
        'inactiva' => 'Desactivados',
        'creando' => 'Creando',
        'inaccesible' => 'Base sin respuesta',
        'eliminada' => 'Eliminados',
    ];

    private const ORDENES = ['nombre', 'vence', 'registro', 'actividad', 'usuarios', 'mensual'];

    public function index(Request $request)
    {
        [$filtros, $filas] = $this->filtrar($request);
        $pagina = LengthAwarePaginator::resolveCurrentPage();
        $porPagina = 25;

        return view('plataforma.restaurantes', [
            'filas' => new LengthAwarePaginator($filas->forPage($pagina, $porPagina)->values(), $filas->count(), $porPagina, $pagina, [
                'path' => $request->url(),
                'query' => $request->query(),
            ]),
            'filtros' => $filtros,
            'situaciones' => self::SITUACIONES,
            'planes' => config('planes.lista'),
        ]);
    }

    public function exportar(Request $request)
    {
        [, $filas] = $this->filtrar($request);
        BitacoraPlataforma::registrar('exportacion', 'Listado de restaurantes exportado a CSV (' . $filas->count() . ' filas).');

        return Csv::descargar('restaurantes', ['ID', 'Restaurante', 'Base', 'Plan', 'Periodo', 'Situación', 'Registro', 'Vence', 'Usuarios activos', 'Límite', 'Empleados', 'Propietarios', 'Última actividad', 'Mensual ' . config('planes.moneda') . ' sin IVA'],
            $filas->map(fn (array $f) => [
                $f['empresa']->id_empresa,
                $f['empresa']->nombre,
                $f['empresa']->base_datos,
                $f['empresa']->nombrePlan(),
                $f['empresa']->periodo,
                ['vigente' => 'Vigente', 'gracia' => 'En gracia', 'vencida' => 'Vencido', 'bloqueada' => 'Bloqueado', 'suspendida' => 'Suspendido', 'inactiva' => 'Desactivado', 'creando' => 'Creando', 'inaccesible' => 'Sin respuesta', 'eliminada' => 'Eliminado'][$f['situacion']] ?? $f['situacion'],
                $f['empresa']->fecha_creacion?->format('Y-m-d'),
                $f['empresa']->vence_en?->format('Y-m-d') ?? 'Sin vencimiento',
                $f['usuarios'],
                $f['limite'],
                $f['empleados'],
                $f['propietarios']->map(fn ($p) => $p['nombre_completo'] . ' <' . $p['correo'] . '>')->implode(', '),
                $f['ultima_actividad']?->format('Y-m-d H:i'),
                number_format($f['mensual'], 2, '.', ''),
            ]));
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
            Log::error('Consola: no se pudo crear el restaurante', ['error' => $e->getMessage()]);

            return back()->withInput()->with('error', 'No se pudo crear el restaurante. No quedó nada a medias: inténtelo de nuevo y, si se repite, revise el registro de errores de hoy.');
        }

        $enlace = AprovisionadorEmpresa::enlaceBienvenida($empresa, mb_strtolower(trim($datos['correo_admin'])));
        BitacoraPlataforma::registrar('empresa_creada', "Restaurante «{$empresa->nombre}» creado desde la consola (plan {$empresa->nombrePlan()}, base {$empresa->base_datos}).",
            $empresa->id_empresa, despues: $this->datosPlan($empresa) + ['Administrador' => $datos['correo_admin']]);

        return redirect()->route('plataforma.empresas.show', $empresa)
            ->with('success', "«{$empresa->nombre}» quedó creado con su base {$empresa->base_datos}.")
            ->with('enlace', ['titulo' => 'Enlace para que el administrador cree su contraseña', 'url' => $enlace, 'correo' => $datos['correo_admin']]);
    }

    public function show(EmpresaCliente $empresa)
    {
        $resumen = DirectorioPlataforma::resumen($empresa);
        $catalogos = ['roles' => collect(), 'estaciones' => collect(), 'enUso' => null, 'nombreComercial' => null];

        if ($resumen['error'] === null && $empresa->estado !== EmpresaCliente::CREANDO) {
            try {
                $catalogos = Inquilino::conEmpresa($empresa, fn () => [
                    'roles' => Rol::with('permisos')->orderBy('nombre_rol')->get()
                        ->map(fn (Rol $r) => ['id' => $r->id_rol, 'nombre' => $r->nombre_rol, 'puesto' => $r->puestoOperativo(), 'grupo' => PlanEmpresa::grupoDeRol($r)]),
                    'estaciones' => Estacion::orderBy('nombre_estacion')->pluck('nombre_estacion', 'id_estacion'),
                    'enUso' => PlanEmpresa::enUso(),
                    'nombreComercial' => Empresa::nombre(),
                ]);
            } catch (Throwable $e) {
                Log::warning('Consola: no se pudieron leer los catálogos', ['empresa' => $empresa->id_empresa, 'error' => $e->getMessage()]);
            }
        }

        $contrataciones = Contratacion::where('id_empresa', $empresa->id_empresa)->orderByDesc('fecha_creacion')->limit(20)->get();
        $contacto = $contrataciones->firstWhere('estado', Contratacion::PAGADA) ?? $contrataciones->first();

        return view('plataforma.empresa', $catalogos + [
            'cliente' => $empresa,
            'resumen' => $resumen,
            'incluidos' => PlanEmpresa::incluidos($empresa),
            'planes' => config('planes.lista'),
            'gruposPlan' => config('planes.roles'),
            'contrataciones' => $contrataciones,
            'contacto' => $contacto,
            'bitacora' => BitacoraPlataforma::recientes(20, $empresa->id_empresa),
            'principal' => Inquilino::esPrincipal($empresa),
        ]);
    }

    /** Plan, usuarios extra y vencimiento. Los cambios riesgosos piden confirmación expresa. */
    public function update(Request $request, EmpresaCliente $empresa)
    {
        $this->exigirNoEliminada($empresa);
        $datos = $this->validarEmpresa($request, nueva: false);
        $venceEn = $request->boolean('sin_vencimiento') ? null : $datos['vence_en'];

        if (! $request->boolean('sin_vencimiento') && blank($venceEn)) {
            throw ValidationException::withMessages(['vence_en' => 'Elija la fecha de vencimiento o marque «Sin vencimiento».']);
        }

        $nueva = (clone $empresa)->forceFill([
            'nombre' => $datos['nombre'],
            'plan' => $datos['plan'],
            'periodo' => $datos['periodo'],
            'usuarios_extra' => (int) $datos['usuarios_extra'],
            'vence_en' => $venceEn,
        ]);

        $riesgos = $this->riesgosDelCambio($empresa, $nueva, $request->boolean('sin_vencimiento'));

        if ($riesgos !== [] && ! $request->boolean('confirmar_riesgo')) {
            return back()->withInput()->with('riesgos', $riesgos);
        }

        $antes = $this->datosPlan($empresa) + ['Nombre' => $empresa->nombre];
        $empresa->update([
            'nombre' => $datos['nombre'],
            'plan' => $datos['plan'],
            'periodo' => $datos['periodo'],
            'usuarios_extra' => (int) $datos['usuarios_extra'],
            'vence_en' => $venceEn,
        ]);
        $despues = $this->datosPlan($empresa->refresh()) + ['Nombre' => $empresa->nombre];

        $cambios = array_diff_assoc($despues, $antes);

        if ($cambios === []) {
            return redirect()->route('plataforma.empresas.show', $empresa)->with('success', 'No había cambios que guardar.');
        }

        $soloAntes = array_intersect_key($antes, $cambios);
        BitacoraPlataforma::registrar('empresa_editada', 'Cambió ' . implode(', ', array_map('mb_strtolower', array_keys($cambios))) . " de «{$empresa->nombre}»"
            . ($riesgos !== [] ? ' (confirmando: ' . implode(' ', $riesgos) . ')' : '') . '.', $empresa->id_empresa, antes: $soloAntes, despues: $cambios);

        return redirect()->route('plataforma.empresas.show', $empresa)->with('success', 'Cambios guardados.');
    }

    /** Activar, desactivar, suspender o reactivar. Cerrar el acceso cierra también las sesiones. */
    public function estado(Request $request, EmpresaCliente $empresa)
    {
        $datos = $request->validate([
            'accion' => ['required', Rule::in(['activar', 'desactivar', 'suspender', 'reactivar'])],
            'motivo' => [Rule::requiredIf(in_array($request->input('accion'), ['desactivar', 'suspender'], true)), 'nullable', 'string', 'max:255'],
        ], ['motivo.required' => 'Escriba el motivo: queda en la auditoría.']);

        $this->exigirNoEliminada($empresa);

        if ($empresa->estado === EmpresaCliente::CREANDO) {
            return back()->with('error', 'El restaurante todavía se está creando.');
        }

        $cerrar = in_array($datos['accion'], ['desactivar', 'suspender'], true);

        if ($cerrar && Inquilino::esPrincipal($empresa)) {
            return back()->with('error', 'El restaurante principal (la base de demostración de la plataforma) no se puede desactivar ni suspender.');
        }

        $nuevo = match ($datos['accion']) {
            'desactivar' => EmpresaCliente::INACTIVA,
            'suspender' => EmpresaCliente::SUSPENDIDA,
            default => EmpresaCliente::ACTIVA,
        };

        $antes = ['Estado' => $empresa->estado, 'Motivo' => $empresa->motivo_estado];
        $empresa->update(['estado' => $nuevo, 'motivo_estado' => $cerrar ? $datos['motivo'] : null]);
        $cerradas = $cerrar ? $this->cerrarSesionesSilencioso($empresa) : 0;

        $accion = ['activar' => 'empresa_activada', 'desactivar' => 'empresa_desactivada', 'suspender' => 'empresa_suspendida', 'reactivar' => 'empresa_reactivada'][$datos['accion']];
        BitacoraPlataforma::registrar($accion, "«{$empresa->nombre}»: " . BitacoraPlataforma::nombreAccion($accion) . ($cerrar ? ". Motivo: {$datos['motivo']}. Sesiones cerradas: {$cerradas}." : '.'),
            $empresa->id_empresa, antes: $antes, despues: ['Estado' => $nuevo, 'Motivo' => $cerrar ? $datos['motivo'] : null]);

        return back()->with('success', match ($datos['accion']) {
            'desactivar' => "«{$empresa->nombre}» quedó desactivado: nadie de su personal puede entrar. Sus datos se conservan.",
            'suspender' => "«{$empresa->nombre}» quedó suspendido: nadie de su personal puede entrar. Sus datos se conservan.",
            default => "«{$empresa->nombre}» está activo otra vez.",
        });
    }

    /** Bloqueo temporal del acceso (hasta una fecha y hora), sin cambiar el estado del plan. */
    public function bloquear(Request $request, EmpresaCliente $empresa)
    {
        $this->exigirNoEliminada($empresa);
        $datos = $request->validate([
            'horas' => ['required', 'integer', Rule::in([1, 4, 24, 72, 168])],
            'motivo' => ['required', 'string', 'max:255'],
        ], ['motivo.required' => 'Escriba el motivo: queda en la auditoría.']);

        if (Inquilino::esPrincipal($empresa)) {
            return back()->with('error', 'El restaurante principal no se puede bloquear.');
        }

        $hasta = now()->addHours((int) $datos['horas']);
        $empresa->update(['bloqueado_hasta' => $hasta, 'motivo_estado' => $datos['motivo']]);
        $cerradas = $this->cerrarSesionesSilencioso($empresa);

        BitacoraPlataforma::registrar('empresa_bloqueada', "«{$empresa->nombre}» bloqueado hasta el {$hasta->format('d/m/Y H:i')}. Motivo: {$datos['motivo']}. Sesiones cerradas: {$cerradas}.",
            $empresa->id_empresa, despues: ['Bloqueado hasta' => $hasta->format('d/m/Y H:i'), 'Motivo' => $datos['motivo']]);

        return back()->with('success', "Acceso de «{$empresa->nombre}» bloqueado hasta el {$hasta->format('d/m/Y H:i')}. " . ($cerradas === 1 ? 'Se cerró 1 sesión.' : "Se cerraron {$cerradas} sesiones."));
    }

    public function desbloquear(EmpresaCliente $empresa)
    {
        $antes = $empresa->bloqueado_hasta?->format('d/m/Y H:i');
        $empresa->update(['bloqueado_hasta' => null, 'motivo_estado' => $empresa->estado === EmpresaCliente::ACTIVA ? null : $empresa->motivo_estado]);
        BitacoraPlataforma::registrar('empresa_desbloqueada', "Bloqueo de «{$empresa->nombre}» retirado.", $empresa->id_empresa, antes: ['Bloqueado hasta' => $antes], despues: ['Bloqueado hasta' => null]);

        return back()->with('success', "«{$empresa->nombre}» ya no está bloqueado.");
    }

    public function cerrarSesiones(EmpresaCliente $empresa)
    {
        try {
            $cerradas = SesionesPlataforma::cerrarEmpresa($empresa);
        } catch (Throwable $e) {
            Log::warning('Consola: no se pudieron cerrar las sesiones', ['empresa' => $empresa->id_empresa, 'error' => $e->getMessage()]);

            return back()->with('error', 'No se pudo leer la base del restaurante para cerrar sus sesiones.');
        }

        BitacoraPlataforma::registrar('sesiones_cerradas', "Todas las sesiones de «{$empresa->nombre}» cerradas ({$cerradas}).", $empresa->id_empresa);

        return back()->with('success', $cerradas === 0 ? 'No había sesiones abiertas.' : ($cerradas === 1 ? 'Se cerró 1 sesión.' : "Se cerraron {$cerradas} sesiones.") . ' Quienes estaban dentro tendrán que entrar de nuevo.');
    }

    /**
     * Eliminación lógica: el restaurante deja de aparecer y nadie entra, pero su base, sus
     * pagos y la auditoría se conservan (se puede restaurar). Pide escribir el nombre y la
     * contraseña del operador.
     */
    public function destroy(Request $request, EmpresaCliente $empresa)
    {
        $this->exigirNoEliminada($empresa);
        $datos = $request->validateWithBag('eliminar', [
            'confirmacion' => ['required', 'string'],
            'contrasena' => ['required', 'string', 'max:100'],
            'motivo' => ['required', 'string', 'max:255'],
        ], ['motivo.required' => 'Escriba el motivo de la eliminación.']);

        if (Inquilino::esPrincipal($empresa)) {
            return back()->with('error', 'El restaurante principal no se puede eliminar.');
        }

        if (trim($datos['confirmacion']) !== $empresa->nombre) {
            throw ValidationException::withMessages(['confirmacion' => "Escriba exactamente «{$empresa->nombre}» para confirmar."])->errorBag('eliminar');
        }

        if (! Hash::check($datos['contrasena'], Auth::guard('plataforma')->user()->contrasena_hash)) {
            throw ValidationException::withMessages(['contrasena' => 'La contraseña no es correcta.'])->errorBag('eliminar');
        }

        $antes = ['Estado' => $empresa->estado];
        $empresa->update(['estado' => EmpresaCliente::ELIMINADA, 'eliminada_en' => now(), 'motivo_estado' => $datos['motivo'], 'bloqueado_hasta' => null]);
        $cerradas = $this->cerrarSesionesSilencioso($empresa);

        BitacoraPlataforma::registrar('empresa_eliminada', "«{$empresa->nombre}» eliminado (lógico). Motivo: {$datos['motivo']}. Base {$empresa->base_datos} y pagos conservados. Sesiones cerradas: {$cerradas}.",
            $empresa->id_empresa, antes: $antes, despues: ['Estado' => EmpresaCliente::ELIMINADA, 'Motivo' => $datos['motivo']]);

        return redirect()->route('plataforma.empresas.index')->with('success', "«{$empresa->nombre}» quedó eliminado. Su base y sus pagos se conservan; puede restaurarlo desde «Eliminados».");
    }

    public function restaurar(EmpresaCliente $empresa)
    {
        if ($empresa->estado !== EmpresaCliente::ELIMINADA) {
            return back()->with('error', 'Ese restaurante no está eliminado.');
        }

        $empresa->update(['estado' => EmpresaCliente::INACTIVA, 'eliminada_en' => null, 'motivo_estado' => 'Restaurado tras eliminarse; revise antes de activar.']);
        BitacoraPlataforma::registrar('empresa_restaurada', "«{$empresa->nombre}» restaurado (queda desactivado hasta que se active).", $empresa->id_empresa,
            antes: ['Estado' => EmpresaCliente::ELIMINADA], despues: ['Estado' => EmpresaCliente::INACTIVA]);

        return redirect()->route('plataforma.empresas.show', $empresa)->with('success', "«{$empresa->nombre}» fue restaurado. Queda desactivado: actívelo cuando corresponda.");
    }

    public function contrataciones(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(['PAGADA', 'PENDIENTE', 'RECHAZADA', 'SIN_RESTAURANTE'])],
            'q' => ['nullable', 'string', 'max:100'],
        ]);
        $estado = $filtros['estado'] ?? null;

        $consulta = Contratacion::with('empresa')
            ->when($estado === 'SIN_RESTAURANTE', fn ($q) => $q->where('estado', Contratacion::PAGADA)->whereNull('id_empresa')->where('tipo', '<>', Contratacion::PREVIA))
            ->when($estado && $estado !== 'SIN_RESTAURANTE', fn ($q) => $q->where('estado', $estado))
            ->when(filled($filtros['q'] ?? null), function ($q) use ($filtros) {
                $texto = '%' . str_replace(['%', '_'], ['\%', '\_'], $filtros['q']) . '%';
                $q->where(fn ($w) => $w->where('numero_orden', 'like', $texto)->orWhere('nombre_restaurante', 'like', $texto)
                    ->orWhere('correo', 'like', $texto)->orWhere('nombre_contacto', 'like', $texto)->orWhere('apellido_contacto', 'like', $texto));
            });

        return view('plataforma.contrataciones', [
            'contrataciones' => (clone $consulta)->orderByDesc('fecha_creacion')->paginate(25)->withQueryString(),
            'total' => (float) (clone $consulta)->where('estado', Contratacion::PAGADA)->where('moneda', config('planes.moneda'))->sum('total'),
            'estado' => $estado,
            'q' => $filtros['q'] ?? '',
            'planes' => config('planes.lista'),
        ]);
    }

    /** Lista filtrada y ordenada (la comparten la pantalla y la exportación). */
    private function filtrar(Request $request): array
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'estado' => ['nullable', Rule::in(array_keys(self::SITUACIONES))],
            'plan' => ['nullable', Rule::in(array_keys(config('planes.lista')))],
            'orden' => ['nullable', Rule::in(self::ORDENES)],
        ]);

        $estado = $filtros['estado'] ?? null;
        $filas = DirectorioPlataforma::empresas(conEliminadas: $estado === 'eliminada');

        $filas = $filas->filter(function (array $fila) use ($filtros, $estado) {
            $empresa = $fila['empresa'];

            if (filled($filtros['q'] ?? null)) {
                $buscable = mb_strtolower(implode(' ', [
                    $empresa->id_empresa, $empresa->nombre, $empresa->base_datos,
                    $fila['propietarios']->map(fn ($p) => $p['nombre_completo'] . ' ' . $p['correo'])->implode(' '),
                ]));

                if (! str_contains($buscable, mb_strtolower(trim($filtros['q'])))) {
                    return false;
                }
            }

            if (filled($filtros['plan'] ?? null) && $empresa->plan !== $filtros['plan']) {
                return false;
            }

            return match ($estado) {
                null => true,
                'por_vencer' => $fila['situacion'] === 'vigente' && $empresa->diasParaVencer() !== null && $empresa->diasParaVencer() <= 7,
                default => $fila['situacion'] === $estado,
            };
        });

        // Por defecto, lo que vence antes primero (los que no vencen al final)
        $filas = match ($filtros['orden'] ?? 'vence') {
            'nombre' => $filas->sortBy(fn ($f) => mb_strtolower($f['empresa']->nombre)),
            'registro' => $filas->sortByDesc(fn ($f) => $f['empresa']->fecha_creacion?->getTimestamp() ?? 0),
            'actividad' => $filas->sortByDesc(fn ($f) => $f['ultima_actividad']?->getTimestamp() ?? 0),
            'usuarios' => $filas->sortByDesc(fn ($f) => $f['usuarios'] ?? -1),
            'mensual' => $filas->sortByDesc('mensual'),
            default => $filas->sortBy(fn ($f) => $f['empresa']->vence_en?->getTimestamp() ?? PHP_INT_MAX),
        };

        return [$filtros, $filas->values()];
    }

    /** Qué puede salir mal con el cambio de plan, en palabras del operador. */
    private function riesgosDelCambio(EmpresaCliente $actual, EmpresaCliente $nueva, bool $sinVencimiento): array
    {
        $riesgos = [];
        $enUso = null;

        try {
            $enUso = $actual->estado !== EmpresaCliente::CREANDO ? Inquilino::conEmpresa($actual, fn () => PlanEmpresa::enUso()) : null;
        } catch (Throwable) {
            // Sin acceso a la base no se puede calcular el uso
        }

        if ($enUso !== null) {
            $exceso = PlanEmpresa::extraEnUso($nueva, $enUso) - $nueva->usuarios_extra;

            if ($exceso > 0) {
                $riesgos[] = 'Con ' . $nueva->nombrePlan() . " y {$nueva->usuarios_extra} usuarios extra quedan {$exceso} "
                    . ($exceso === 1 ? 'usuario activo' : 'usuarios activos') . ' por encima del plan: no podrán activarse más cuentas hasta bajar el número.';
            }
        }

        if ($nueva->vence_en !== null && Carbon::parse($nueva->vence_en)->isPast() && ! Carbon::parse($nueva->vence_en)->isToday()) {
            $riesgos[] = 'La fecha de vencimiento ya pasó: el restaurante entrará en gracia o quedará solo de consulta.';
        }

        if ($sinVencimiento && $actual->vence_en !== null) {
            $riesgos[] = 'Sin vencimiento: el restaurante podrá usar el sistema sin pagar indefinidamente.';
        }

        if (array_search($nueva->plan, array_keys(config('planes.lista'))) < array_search($actual->plan, array_keys(config('planes.lista')))) {
            $riesgos[] = 'Baja de ' . $actual->nombrePlan() . ' a ' . $nueva->nombrePlan() . ': los módulos que el plan nuevo no incluye dejarán de estar disponibles.';
        }

        return $riesgos;
    }

    private function datosPlan(EmpresaCliente $empresa): array
    {
        return [
            'Plan' => $empresa->nombrePlan(),
            'Pago' => $empresa->periodo,
            'Usuarios extra' => (string) $empresa->usuarios_extra,
            'Vence' => $empresa->vence_en?->format('d/m/Y') ?? 'Sin vencimiento',
        ];
    }

    private function cerrarSesionesSilencioso(EmpresaCliente $empresa): int
    {
        try {
            return SesionesPlataforma::cerrarEmpresa($empresa);
        } catch (Throwable $e) {
            Log::warning('Consola: no se pudieron cerrar las sesiones', ['empresa' => $empresa->id_empresa, 'error' => $e->getMessage()]);

            // El acceso igual queda cerrado: IdentificarEmpresa corta la sesión en la siguiente petición
            return 0;
        }
    }

    private function exigirNoEliminada(EmpresaCliente $empresa): void
    {
        if ($empresa->estado === EmpresaCliente::ELIMINADA) {
            throw ValidationException::withMessages(['estado' => 'Ese restaurante está eliminado. Restáurelo primero.']);
        }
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
            // El correo identifica la cuenta en toda la plataforma: se comprueba antes de crear la base
            'correo_admin' => ['required', 'email', 'max:100', function (string $atributo, mixed $valor, \Closure $fallar) {
                if (CuentaEmpresa::find(Str::lower(trim((string) $valor)))) {
                    $fallar('Ese correo ya tiene una cuenta en otro restaurante. Use otro correo.');
                }
            }],
        ] : []), [], [
            'usuarios_extra' => 'usuarios extra',
            'vence_en' => 'vencimiento',
            'nombre_admin' => 'nombre',
            'apellido_admin' => 'apellidos',
            'correo_admin' => 'correo',
        ]);
    }
}

<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\Contratacion;
use App\Models\EmpresaCliente;
use App\Support\BitacoraPlataforma;
use App\Support\Plataforma\DirectorioPlataforma;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Panel de la consola: indicadores, alertas y gráficas. Todo sale de datos reales (base central,
 * la base de cada restaurante y la auditoría); si no hay datos, la gráfica lo dice.
 */
class PanelController extends Controller
{
    private const MESES = 12;

    public function index()
    {
        $todas = DirectorioPlataforma::empresas(conEliminadas: true);
        $vivas = $todas->filter(fn ($r) => $r['empresa']->estado !== EmpresaCliente::ELIMINADA)->values();
        $usuarios = DirectorioPlataforma::usuarios($vivas);
        $hace30 = now()->subDays(30);

        $situacion = $todas->countBy('situacion');
        $altasMes = $todas->filter(fn ($r) => $r['empresa']->fecha_creacion?->isSameMonth(now()))->count();
        $altasMesAnterior = $todas->filter(fn ($r) => $r['empresa']->fecha_creacion?->isSameMonth(now()->subMonthNoOverflow()))->count();

        $indicadores = [
            'restaurantes' => $vivas->count(),
            'activos' => $vivas->filter(fn ($r) => in_array($r['situacion'], ['vigente', 'gracia', 'vencida'], true))->count(),
            'inactivos' => $situacion->get('inactiva', 0),
            'suspendidos' => $situacion->get('suspendida', 0) + $situacion->get('bloqueada', 0),
            'eliminados' => $situacion->get('eliminada', 0),
            'usuarios' => $usuarios->count(),
            'usuarios_activos' => $usuarios->where('estado', 'activo')->count(),
            'usuarios_bloqueados' => $usuarios->where('estado', 'bloqueado')->count(),
            'propietarios' => $vivas->sum(fn ($r) => $r['propietarios']->count()),
            'en_linea' => $vivas->sum('sesiones'),
            'vigentes' => $situacion->get('vigente', 0),
            'gracia' => $situacion->get('gracia', 0),
            'vencidas' => $situacion->get('vencida', 0),
            'nuevos30' => $todas->filter(fn ($r) => $r['empresa']->fecha_creacion?->gte($hace30))->count(),
            'altas_mes' => $altasMes,
            'altas_mes_anterior' => $altasMesAnterior,
            'mensual' => $vivas->filter(fn ($r) => in_array($r['situacion'], ['vigente', 'gracia'], true))->sum('mensual'),
            'cobrado30' => (float) Contratacion::where('estado', Contratacion::PAGADA)->where('moneda', config('planes.moneda'))->where('fecha_pago', '>=', $hace30)->sum('total'),
        ];

        return view('plataforma.inicio', [
            'indicadores' => $indicadores,
            'alertas' => $this->alertas($vivas),
            'graficas' => $this->graficas($todas, $usuarios),
            'bitacora' => BitacoraPlataforma::recientes(10),
        ]);
    }

    /** Búsqueda global: restaurantes, cuentas del personal, contrataciones y operadores. */
    public function buscar(Request $request)
    {
        $q = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:100']])['q'] ?? ''));
        $texto = mb_strtolower($q);
        $resultados = ['restaurantes' => collect(), 'usuarios' => collect(), 'contrataciones' => collect()];

        if (mb_strlen($q) >= 2) {
            $empresas = DirectorioPlataforma::empresas(conEliminadas: true);
            $resultados['restaurantes'] = $empresas->filter(fn ($r) => str_contains(mb_strtolower($r['empresa']->id_empresa . ' ' . $r['empresa']->nombre . ' ' . $r['empresa']->base_datos), $texto))->take(20)->values();
            $resultados['usuarios'] = DirectorioPlataforma::usuarios($empresas->filter(fn ($r) => $r['empresa']->estado !== EmpresaCliente::ELIMINADA))
                ->filter(fn ($u) => str_contains(mb_strtolower($u['nombre_completo'] . ' ' . $u['correo']), $texto))->take(30)->values();
            $like = '%' . str_replace(['%', '_'], ['\%', '\_'], $q) . '%';
            $resultados['contrataciones'] = Contratacion::with('empresa')
                ->where(fn ($w) => $w->where('numero_orden', 'like', $like)->orWhere('correo', 'like', $like)->orWhere('nombre_restaurante', 'like', $like))
                ->orderByDesc('fecha_creacion')->limit(15)->get();
        }

        return view('plataforma.buscar', ['q' => $q, 'resultados' => $resultados]);
    }

    private function alertas(Collection $vivas): array
    {
        $alertas = [];
        $agregar = function (string $tipo, string $icono, string $texto, Collection $filas, ?string $filtro) use (&$alertas) {
            if ($filas->isNotEmpty()) {
                $alertas[] = ['tipo' => $tipo, 'icono' => $icono, 'texto' => $texto, 'filas' => $filas->take(5), 'total' => $filas->count(), 'filtro' => $filtro];
            }
        };

        $agregar('error', 'database-off', 'Base de datos sin respuesta', $vivas->where('situacion', 'inaccesible'), 'inaccesible');
        $agregar('error', 'calendar-x', 'Plan vencido (solo consulta)', $vivas->where('situacion', 'vencida'), 'vencida');
        $agregar('prueba', 'hourglass', 'En periodo de gracia', $vivas->where('situacion', 'gracia'), 'gracia');
        $agregar('prueba', 'calendar-due', 'Vencen en 7 días o menos', $vivas->filter(fn ($r) => $r['situacion'] === 'vigente' && $r['empresa']->diasParaVencer() !== null && $r['empresa']->diasParaVencer() <= 7), 'por_vencer');
        $agregar('neutra', 'player-pause', 'Suspendidos o bloqueados', $vivas->whereIn('situacion', ['suspendida', 'bloqueada']), 'suspendida');
        $agregar('prueba', 'loader', 'Creación pendiente o fallida', $vivas->where('situacion', 'creando'), 'creando');

        // Actividad sospechosa: intentos fallidos de entrar a la consola en las últimas 24 horas
        $fallidos = DB::connection('central')->table('BITACORA_PLATAFORMA')
            ->whereIn('accion', BitacoraPlataforma::SOSPECHOSAS)->where('fecha_hora', '>=', now()->subDay())
            ->selectRaw('direccion_ip, COUNT(*) as intentos')->groupBy('direccion_ip')->orderByDesc('intentos')->get();

        if ($fallidos->isNotEmpty()) {
            $alertas[] = [
                'tipo' => $fallidos->sum('intentos') >= 5 ? 'error' : 'prueba',
                'icono' => 'shield-exclamation',
                'texto' => 'Intentos fallidos de entrar a la consola (24 h)',
                'ips' => $fallidos->take(5),
                'total' => (int) $fallidos->sum('intentos'),
                'filtro' => null,
            ];
        }

        return $alertas;
    }

    private function graficas(Collection $todas, Collection $usuarios): array
    {
        $meses = collect(range(self::MESES - 1, 0))->map(fn ($n) => now()->startOfMonth()->subMonthsNoOverflow($n));
        $etiquetaMes = fn (Carbon $m) => ucfirst($m->locale('es')->translatedFormat('M y'));
        $inicio = $meses->first();

        // Restaurantes y cuentas acumulados al cierre de cada mes (por fecha de alta)
        $acumulado = fn (Collection $fechas) => $meses->map(fn (Carbon $m) => $fechas->filter(fn ($f) => $f && $f->lt($m->copy()->addMonthNoOverflow()))->count())->values();
        $fechasEmpresas = $todas->map(fn ($r) => $r['empresa']->fecha_creacion);
        $fechasUsuarios = $usuarios->pluck('fecha_ingreso');

        $cobros = Contratacion::where('estado', Contratacion::PAGADA)->where('moneda', config('planes.moneda'))->whereNotNull('fecha_pago')->where('fecha_pago', '>=', $inicio)
            ->get(['fecha_pago', 'total'])->groupBy(fn ($c) => $c->fecha_pago->format('Y-m'));

        $dias = collect(range(29, 0))->map(fn ($n) => now()->startOfDay()->subDays($n));
        $actividad = DB::connection('central')->table('BITACORA_PLATAFORMA')->where('fecha_hora', '>=', $dias->first())
            ->selectRaw('DATE(fecha_hora) as dia, COUNT(*) as eventos')->groupBy('dia')->pluck('eventos', 'dia');

        $etiquetasSituacion = ['vigente' => 'Vigentes', 'gracia' => 'En gracia', 'vencida' => 'Vencidos', 'bloqueada' => 'Bloqueados', 'suspendida' => 'Suspendidos',
            'inactiva' => 'Desactivados', 'creando' => 'Creando', 'inaccesible' => 'Sin respuesta', 'eliminada' => 'Eliminados'];
        $conteo = $todas->countBy('situacion');

        return [
            'restaurantes' => ['etiquetas' => $meses->map($etiquetaMes)->values(), 'valores' => $acumulado($fechasEmpresas)],
            'usuarios' => ['etiquetas' => $meses->map($etiquetaMes)->values(), 'valores' => $acumulado($fechasUsuarios)],
            'situacion' => [
                'etiquetas' => collect($etiquetasSituacion)->filter(fn ($t, $k) => $conteo->get($k, 0) > 0)->values(),
                'valores' => collect($etiquetasSituacion)->keys()->filter(fn ($k) => $conteo->get($k, 0) > 0)->map(fn ($k) => $conteo->get($k))->values(),
            ],
            'actividad' => ['etiquetas' => $dias->map(fn ($d) => $d->format('d/m'))->values(), 'valores' => $dias->map(fn ($d) => (int) ($actividad[$d->toDateString()] ?? 0))->values()],
            'ingresos' => [
                'etiquetas' => $meses->map($etiquetaMes)->values(),
                'valores' => $meses->map(fn ($m) => round((float) ($cobros->get($m->format('Y-m'))?->sum('total') ?? 0), 2))->values(),
            ],
        ];
    }
}

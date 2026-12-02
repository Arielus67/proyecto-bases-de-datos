<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\EmpresaCliente;
use App\Support\BitacoraPlataforma;
use App\Support\Plataforma\Csv;
use App\Support\Plataforma\DirectorioPlataforma;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/** Todas las cuentas del personal de todos los restaurantes, con búsqueda y filtros combinables. */
class UsuariosController extends Controller
{
    public const ESTADOS = ['activo' => 'Activos', 'inactivo' => 'Inactivos', 'bloqueado' => 'Bloqueados', 'en_linea' => 'Con sesión abierta'];

    public function index(Request $request)
    {
        [$filtros, $filas] = $this->filtrar($request);
        $pagina = LengthAwarePaginator::resolveCurrentPage();

        return view('plataforma.usuarios', [
            'filas' => new LengthAwarePaginator($filas->forPage($pagina, 30)->values(), $filas->count(), 30, $pagina, ['path' => $request->url(), 'query' => $request->query()]),
            'filtros' => $filtros,
            'estados' => self::ESTADOS,
            'grupos' => config('planes.roles'),
            'empresas' => EmpresaCliente::where('estado', '<>', EmpresaCliente::ELIMINADA)->orderBy('nombre')->pluck('nombre', 'id_empresa'),
        ]);
    }

    public function exportar(Request $request)
    {
        [, $filas] = $this->filtrar($request);
        BitacoraPlataforma::registrar('exportacion', 'Listado de usuarios exportado a CSV (' . $filas->count() . ' filas).');

        return Csv::descargar('usuarios', ['Restaurante', 'Nombre', 'Correo', 'Rol', 'Cuenta como', 'Estado', 'Ingreso', 'Último acceso', 'Sesión abierta'],
            $filas->map(fn (array $u) => [
                $u['empresa']->nombre,
                $u['nombre_completo'],
                $u['correo'],
                $u['rol'],
                $u['grupo'],
                ucfirst($u['estado']),
                $u['fecha_ingreso']?->format('Y-m-d'),
                $u['ultimo_acceso']?->format('Y-m-d H:i'),
                $u['sesion']?->vigente ? 'Sí' : 'No',
            ]));
    }

    private function filtrar(Request $request): array
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'empresa' => ['nullable', 'integer'],
            'grupo' => ['nullable', Rule::in(array_keys(config('planes.roles')))],
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
        ]);

        $empresas = DirectorioPlataforma::empresas()
            ->when(filled($filtros['empresa'] ?? null), fn ($c) => $c->filter(fn ($r) => (int) $r['empresa']->id_empresa === (int) $filtros['empresa']));

        $filas = DirectorioPlataforma::usuarios($empresas)->filter(function (array $u) use ($filtros) {
            if (filled($filtros['q'] ?? null)
                && ! str_contains(mb_strtolower($u['nombre_completo'] . ' ' . $u['correo'] . ' ' . $u['empresa']->nombre), mb_strtolower(trim($filtros['q'])))) {
                return false;
            }

            if (filled($filtros['grupo'] ?? null) && $u['grupo'] !== $filtros['grupo']) {
                return false;
            }

            if (filled($filtros['desde'] ?? null) && (! $u['fecha_ingreso'] || $u['fecha_ingreso']->lt(Carbon::parse($filtros['desde'])->startOfDay()))) {
                return false;
            }

            if (filled($filtros['hasta'] ?? null) && (! $u['fecha_ingreso'] || $u['fecha_ingreso']->gt(Carbon::parse($filtros['hasta'])->endOfDay()))) {
                return false;
            }

            return match ($filtros['estado'] ?? null) {
                null => true,
                'en_linea' => (bool) ($u['sesion']?->vigente),
                default => $u['estado'] === $filtros['estado'],
            };
        })->sortBy(fn ($u) => mb_strtolower($u['empresa']->nombre . ' ' . $u['apellido'] . ' ' . $u['nombre']))->values();

        return [$filtros, $filas];
    }
}

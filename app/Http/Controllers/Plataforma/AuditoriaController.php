<?php

namespace App\Http\Controllers\Plataforma;

use App\Http\Controllers\Controller;
use App\Models\EmpresaCliente;
use App\Models\OperadorPlataforma;
use App\Support\BitacoraPlataforma;
use App\Support\Plataforma\Csv;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Auditoría de la plataforma: solo lectura, con filtros y exportación. */
class AuditoriaController extends Controller
{
    public function index(Request $request)
    {
        [$filtros, $consulta] = $this->filtrar($request);

        return view('plataforma.auditoria', [
            'eventos' => $consulta->orderByDesc('b.id_evento')->paginate(40)->withQueryString(),
            'filtros' => $filtros,
            'acciones' => BitacoraPlataforma::ACCIONES,
            'operadores' => OperadorPlataforma::orderBy('nombre')->pluck('nombre', 'id_operador'),
            'empresas' => EmpresaCliente::orderBy('nombre')->pluck('nombre', 'id_empresa'),
        ]);
    }

    public function exportar(Request $request)
    {
        [, $consulta] = $this->filtrar($request);
        $eventos = $consulta->orderByDesc('b.id_evento')->limit(10000)->get();
        BitacoraPlataforma::registrar('exportacion', 'Auditoría exportada a CSV (' . $eventos->count() . ' eventos).');

        return Csv::descargar('auditoria', ['Fecha', 'Operador', 'Acción', 'Restaurante', 'Entidad', 'Detalle', 'Antes', 'Después', 'IP'],
            $eventos->map(fn ($e) => [
                $e->fecha_hora, $e->operador ?? 'Sistema', BitacoraPlataforma::nombreAccion($e->accion), $e->empresa,
                trim(($e->entidad ?? '') . ' ' . ($e->id_entidad ?? '')), $e->detalle, $e->antes, $e->despues, $e->direccion_ip,
            ]));
    }

    private function filtrar(Request $request): array
    {
        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'accion' => ['nullable', Rule::in(array_merge(array_keys(BitacoraPlataforma::ACCIONES), ['sospechosa', 'cambios']))],
            'operador' => ['nullable', 'integer'],
            'empresa' => ['nullable', 'integer'],
            'usuario' => ['nullable', 'string', 'max:30', 'regex:/^\d+:\d+$/'],
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date'],
        ]);

        $consulta = BitacoraPlataforma::consulta()
            ->when(($filtros['accion'] ?? null) === 'sospechosa', fn ($q) => $q->whereIn('b.accion', BitacoraPlataforma::SOSPECHOSAS))
            ->when(($filtros['accion'] ?? null) === 'cambios', fn ($q) => $q->whereNotIn('b.accion', array_merge(BitacoraPlataforma::DE_SESION, BitacoraPlataforma::SOSPECHOSAS)))
            ->when(filled($filtros['accion'] ?? null) && ! in_array($filtros['accion'], ['sospechosa', 'cambios'], true), fn ($q) => $q->where('b.accion', $filtros['accion']))
            ->when(filled($filtros['operador'] ?? null), fn ($q) => $q->where('b.id_operador', $filtros['operador']))
            ->when(filled($filtros['empresa'] ?? null), fn ($q) => $q->where('b.id_empresa', $filtros['empresa']))
            ->when(filled($filtros['usuario'] ?? null), fn ($q) => $q->where('b.entidad', 'usuario')->where('b.id_entidad', $filtros['usuario']))
            ->when(filled($filtros['desde'] ?? null), fn ($q) => $q->where('b.fecha_hora', '>=', $filtros['desde'] . ' 00:00:00'))
            ->when(filled($filtros['hasta'] ?? null), fn ($q) => $q->where('b.fecha_hora', '<=', $filtros['hasta'] . ' 23:59:59'))
            ->when(filled($filtros['q'] ?? null), function ($q) use ($filtros) {
                $texto = '%' . str_replace(['%', '_'], ['\%', '\_'], $filtros['q']) . '%';
                $q->where(fn ($w) => $w->where('b.detalle', 'like', $texto)->orWhere('b.direccion_ip', 'like', $texto));
            });

        return [$filtros, $consulta];
    }
}

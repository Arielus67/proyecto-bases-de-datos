<?php

namespace App\Http\Controllers;

use App\Support\Sp;
use Illuminate\Http\Request;

/**
 * Reporte de ventas: delega en el procedimiento sp_reporte_ventas (la lógica de agrupación vive en MySQL).
 */
class ReporteVentasController extends Controller
{
    private const DIAS_MAXIMOS = 731;

    private const AGRUPACIONES = [
        'FACTURA'  => 'Por factura (cada venta)',
        'DIA'      => 'Por día',
        'PRODUCTO' => 'Por producto',
        'MESERO'   => 'Por mesero',
        'PAGO'     => 'Por método de pago',
        'MODALIDAD' => 'Por modalidad (mesas o mostrador)',
    ];

    /** Columnas con montos en colones (se suman en la fila de totales). */
    private const COLUMNAS_DINERO = ['Subtotal', 'Descuento', 'IVA', 'Servicio', 'Total', 'Subtotal_Acumulado',
        'IVA_Acumulado', 'Servicio_Acumulado', 'Venta_Total', 'Total_Recaudado', 'Total_Vendido'];

    /** Columnas con cantidades enteras (se suman en la fila de totales). */
    private const COLUMNAS_CANTIDAD = ['Total_Facturas', 'Unidades_Vendidas', 'Pedidos_Atendidos', 'Transacciones'];

    /** Columnas enteras que no tiene sentido sumar. */
    private const COLUMNAS_ENTERAS = ['Mesa', 'Ranking'];

    private const POR_PAGINA = 50;

    public function index(Request $request)
    {
        $reporte = $this->generar($request);

        // Los totales se calculan sobre todas las filas; la tabla muestra una página
        $reporte['pagina'] = new \Illuminate\Pagination\LengthAwarePaginator(
            $reporte['filas']->forPage(\Illuminate\Pagination\Paginator::resolveCurrentPage(), self::POR_PAGINA)->values(),
            $reporte['filas']->count(),
            self::POR_PAGINA,
            null,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('admin.reportes.ventas', $reporte);
    }

    /** CSV para Excel (separador «;», coma decimal y BOM UTF-8 para que las tildes se vean bien). */
    public function exportar(Request $request)
    {
        $reporte = $this->generar($request);

        if ($reporte['error']) {
            return back()->with('error', $reporte['error']);
        }

        $nombre = 'ventas_' . strtolower($reporte['agrupar']) . '_' . $reporte['inicio'] . '_' . $reporte['fin'] . '.csv';

        return response()->streamDownload(function () use ($reporte) {
            $salida = fopen('php://output', 'w');
            fwrite($salida, "﻿");
            fputcsv($salida, array_map(fn ($c) => str_replace('_', ' ', $c), $reporte['columnas']), ';');

            foreach ($reporte['filas'] as $fila) {
                fputcsv($salida, array_map(
                    fn ($columna) => in_array($reporte['tipos'][$columna], ['dinero'], true)
                        ? number_format((float) $fila[$columna], 2, ',', '')
                        : self::celdaSegura((string) $fila[$columna]),
                    $reporte['columnas']
                ), ';');
            }

            fclose($salida);
        }, $nombre, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Evita la inyección de fórmulas al abrir el CSV en Excel (=, +, -, @ al inicio). */
    private static function celdaSegura(string $valor): string
    {
        return preg_match('/^[=+\-@	
]/', $valor) && ! is_numeric($valor) ? "'" . $valor : $valor;
    }

    private function generar(Request $request): array
    {
        $datos = $request->validate([
            'fecha_inicio' => ['nullable', 'date'],
            'fecha_fin'    => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'agrupar_por'  => ['nullable', 'in:' . implode(',', array_keys(self::AGRUPACIONES))],
        ]);

        $inicio = $datos['fecha_inicio'] ?? now(config('app.timezone'))->startOfMonth()->toDateString();
        $fin = $datos['fecha_fin'] ?? now(config('app.timezone'))->toDateString();

        // Un rango sin tope obliga a la base a recorrer años de facturas en cada consulta
        if (\Carbon\Carbon::parse($inicio)->diffInDays(\Carbon\Carbon::parse($fin)) > self::DIAS_MAXIMOS) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'fecha_fin' => 'El reporte abarca como máximo ' . self::DIAS_MAXIMOS . ' días. Acorte el rango de fechas.',
            ]);
        }
        $agrupar = $datos['agrupar_por'] ?? 'FACTURA';

        $filas = [];
        $error = null;

        try {
            // Fin inclusivo: DATETIME de MySQL guarda segundos enteros, así que el día termina en 23:59:59
            $filas = Sp::consultar('sp_reporte_ventas', [
                'fecha_inicio' => $inicio . ' 00:00:00',
                'fecha_fin'    => $fin . ' 23:59:59',
                'agrupar_por'  => $agrupar,
            ]);
        } catch (\Throwable $e) {
            report($e);
            $error = $this->mensajeSql($e);
        }

        $filas = collect($filas)->map(fn ($f) => (array) $f);
        $columnas = $filas->isEmpty() ? [] : array_keys($filas->first());

        $tipos = collect($columnas)->mapWithKeys(fn ($c) => [$c => match (true) {
            in_array($c, self::COLUMNAS_DINERO, true)    => 'dinero',
            in_array($c, self::COLUMNAS_CANTIDAD, true)  => 'cantidad',
            in_array($c, self::COLUMNAS_ENTERAS, true)   => 'entero',
            $c === 'Fecha_Hora'                          => 'fecha_hora',
            default                                      => 'texto',
        }])->all();

        $totales = collect($tipos)
            ->filter(fn ($tipo) => in_array($tipo, ['dinero', 'cantidad'], true))
            ->map(fn ($tipo, $c) => $filas->sum(fn ($f) => (float) $f[$c]))
            ->all();

        return [
            'filas'        => $filas,
            'columnas'     => $columnas,
            'tipos'        => $tipos,
            'totales'      => $totales,
            'inicio'       => $inicio,
            'fin'          => $fin,
            'agrupar'      => $agrupar,
            'agrupaciones' => self::AGRUPACIONES,
            'error'        => $error,
        ];
    }
}

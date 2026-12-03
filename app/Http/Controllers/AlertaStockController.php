<?php

namespace App\Http\Controllers;

use App\Models\AlertaStock;

class AlertaStockController extends Controller
{
    // ---------- Listado: primero las pendientes, luego las más recientes ----------
    public function index()
    {
        $items = AlertaStock::with('insumo')
            ->orderBy('atendida')
            ->orderByDesc('fecha_hora')
            ->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['insumo.nombre_insumo']))
                ->paginate(15)->withQueryString();

        return view('admin.alertas.index', compact('items'));
    }

    // ---------- Marcar una alerta como atendida ----------
    public function atender($id)
    {
        AlertaStock::findOrFail($id)->forceFill(['atendida' => 1])->save();

        return back()->with('success', 'Alerta marcada como atendida.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditoriaPedido;
use Illuminate\Http\Request;

class AuditoriaController extends Controller
{
    // ---------- Bitácora de pedidos (solo lectura, la llena un trigger) ----------
    public function index(Request $request)
    {
        $request->validate(['id_pedido' => ['nullable', 'integer', 'min:1']]);

        $items = AuditoriaPedido::when($request->filled('id_pedido'), fn ($q) => $q->where('id_pedido', $request->id_pedido))
            ->orderByDesc('fecha_hora')
            ->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['accion', 'usuario_bd', 'estado_anterior', 'estado_nuevo', 'id_pedido']))
                ->paginate(20)->withQueryString();

        return view('admin.auditoria.index', compact('items'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Models\Factura;
use App\Support\Fe\Emisor;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class FacturaController extends Controller
{
    // ---------- Listado con filtros (estado y fecha) ----------
    public function index(Request $request)
    {
        $items = Factura::with(['cliente', 'cajero'])
            ->when($request->filled('estado'), fn ($q) => $q->where('estado', $request->estado))
            ->when($request->filled('fecha'), fn ($q) => $q->whereDate('fecha_hora', $request->fecha))
            ->orderByDesc('fecha_hora')
            ->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['numero_factura', 'id_pedido', 'estado', 'cliente.nombre', 'cliente.apellido', 'cajero.nombre', 'cajero.apellido']))
                ->paginate(15)->withQueryString();

        return view('admin.facturas.index', compact('items'));
    }

    // ---------- Detalle de la factura con sus pagos ----------
    public function show($id)
    {
        $item = Factura::with(['cliente', 'cajero', 'pagos.metodo', 'anuladaPor'])->findOrFail($id);

        return view('admin.facturas.show', compact('item'));
    }

    // ---------- Anular factura (solo si está cobrada; exige motivo y queda registrado quién y cuándo) ----------
    public function anular(Request $request, $id)
    {
        $factura = Factura::findOrFail($id);

        if ($factura->estado !== 'COBRADA') {
            return back()->with('error', 'Esta factura ya está anulada.');
        }

        $datos = $request->validate([
            'motivo_anulacion' => ['required', 'string', 'max:255'],
        ]);

        // En MySQL la anulación la hace sp_anular_factura: valida el permiso, bloquea la
        // factura (SELECT ... FOR UPDATE) y la marca ANULADA en una transacción. Si otra persona
        // la anuló un instante antes, el procedimiento responde con su SIGNAL.
        if (Sp::disponibles()) {
            try {
                Sp::salida('sp_anular_factura', [
                    'id_factura'  => (int) $factura->id_factura,
                    'id_empleado' => (int) auth()->id(),
                    'motivo'      => $datos['motivo_anulacion'],
                ], 'numero_factura');
            } catch (\Throwable $e) {
                return back()->with('error', $this->mensajeSql($e));
            }

            $this->registrarAnulacionEnBitacora($factura, $datos['motivo_anulacion']);

            return redirect()->route('admin.facturas.show', $factura->id_factura)->with('success', $this->emitirNotaCredito($factura, $datos['motivo_anulacion']));
        }

        // Pruebas automáticas (SQLite, sin procedimientos): misma regla con un UPDATE condicionado
        $anulada = DB::transaction(function () use ($factura, $datos) {
            $cobrada = Factura::where('id_factura', $factura->id_factura)
                ->where('estado', 'COBRADA')
                ->lockForUpdate()
                ->exists();

            if (! $cobrada) {
                return false;
            }

            Factura::where('id_factura', $factura->id_factura)->update([
                'estado'           => 'ANULADA',
                'motivo_anulacion' => $datos['motivo_anulacion'],
                'anulada_por'      => auth()->id(),
                'fecha_anulacion'  => now(),
            ]);

            return true;
        });

        if (! $anulada) {
            return back()->with('error', 'Esta factura ya está anulada.');
        }

        $this->registrarAnulacionEnBitacora($factura, $datos['motivo_anulacion']);

        return redirect()->route('admin.facturas.show', $factura->id_factura)->with('success', $this->emitirNotaCredito($factura, $datos['motivo_anulacion']));
    }

    /**
     * Si la factura tenía comprobante electrónico, la anulación ante Hacienda es una nota de
     * crédito. Se emite aquí y se envía después de responder; devuelve el mensaje para el usuario.
     */
    private function emitirNotaCredito(Factura $factura, string $motivo): string
    {
        try {
            $idNota = Emisor::emitirNotaCredito((int) $factura->id_factura, $motivo);
        } catch (\Throwable $e) {
            Log::error('Factura electrónica: no se pudo crear la nota de crédito', ['factura' => $factura->numero_factura, 'error' => $e->getMessage()]);

            return 'Factura anulada. No se pudo crear la nota de crédito electrónica: revísela en Facturación electrónica.';
        }

        if (! $idNota) {
            return 'Factura anulada correctamente.';
        }

        Emisor::enviarDespues($idNota);

        return 'Factura anulada. Se emitió la nota de crédito electrónica y se enviará a Hacienda.';
    }

    // ---------- Evento en la bitácora ----------
    private function registrarAnulacionEnBitacora(Factura $factura, string $motivo): void
    {
        BitacoraEvento::registrar('FACTURA_ANULADA', 'Factura ' . $factura->numero_factura . ' anulada. Motivo: ' . $motivo);
    }
}

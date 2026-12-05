<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Support\Empresa;
use App\Support\Modalidad;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Modalidad de servicio: cómo trabaja el negocio (restaurante con meseros o soda/cafetería de
 * mostrador), cómo le llegan los pedidos a la cocina (pantalla, comandera impresa o nada) y si
 * se venden también productos para llevar. Se guarda con sp_empresa_modalidad.
 */
class ModalidadController extends Controller
{
    public function edit()
    {
        return view('admin.modalidad.edit', [
            'operacion' => Modalidad::operacion(),
            'cocina' => Modalidad::cocina(),
            'ventaRapida' => (int) (Empresa::datos()->venta_rapida ?? 0) === 1,
            'disponible' => $this->disponible(),
            'estaciones' => $this->estaciones(),
        ]);
    }

    public function update(Request $request)
    {
        if (! $this->disponible()) {
            return back()->with('error', 'Falta la actualización 010 de la base de datos. Ejecute php artisan restaurante:actualizar.');
        }

        $datos = $request->validate([
            'modo_operacion' => ['required', Rule::in(array_keys(Modalidad::OPERACIONES))],
            'modo_cocina' => ['required', Rule::in(array_keys(Modalidad::COCINAS))],
            'venta_rapida' => ['nullable', 'boolean'],
        ]);

        try {
            Sp::ejecutar('sp_empresa_modalidad', [
                'modo_operacion' => $datos['modo_operacion'],
                'modo_cocina' => $datos['modo_cocina'],
                'venta_rapida' => $request->boolean('venta_rapida') ? 1 : 0,
            ]);
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $this->mensajeSql($e));
        }

        Empresa::olvidar();

        BitacoraEvento::registrar('MODALIDAD_CAMBIADA', 'Modalidad: ' . $datos['modo_operacion'] . ', cocina: ' . $datos['modo_cocina']
            . ', venta rápida: ' . (Modalidad::ventaRapida() ? 'sí' : 'no'));

        return redirect()->route('admin.modalidad.edit')->with('success', 'Modalidad guardada. El menú y las pantallas del personal ya se ajustaron.');
    }

    private function disponible(): bool
    {
        if (! Sp::disponibles()) {
            return false;
        }

        try {
            DB::connection()->table('EMPRESA')->limit(1)->value('modo_cocina');

            return true;
        } catch (\Throwable) {
            return false;
        }
    }

    /** Estaciones (cocina, bar...): con comandera, cada una recibe su propia comanda. */
    private function estaciones(): array
    {
        try {
            return DB::connection()->table('ESTACION')->orderBy('nombre_estacion')->pluck('nombre_estacion')->all();
        } catch (\Throwable) {
            return [];
        }
    }
}

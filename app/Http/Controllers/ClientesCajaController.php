<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Support\Padron;
use App\Support\Sp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Clientes desde la caja: buscar por nombre o cédula, consultar la cédula en el padrón
 * (Registro Civil, vía App\Support\Padron) y registrar un cliente nuevo sin salir del cobro.
 *
 * Corre con el rol SQL del cajero, que no lee la tabla CLIENTE completa: la búsqueda va por
 * sp_cliente_buscar (devuelve solo los últimos 4 dígitos de la cédula) y el alta por
 * sp_cliente_insertar (actualización 007).
 */
class ClientesCajaController extends Controller
{
    public function buscar(Request $request): JsonResponse
    {
        $texto = trim((string) $request->validate(['q' => ['required', 'string', 'min:3', 'max:100']])['q']);
        // Los comodines de LIKE no son parte de un nombre
        $texto = str_replace(['%', '_', '\\'], '', $texto);

        if (mb_strlen($texto) < 3) {
            return response()->json(['resultados' => []]);
        }

        try {
            $filas = Sp::disponibles()
                ? Sp::consultar('sp_cliente_buscar', ['texto' => $texto])
                : $this->buscarSinProcedimientos($texto);
        } catch (\Throwable $e) {
            Log::warning('Caja: no se pudo buscar clientes', ['error' => $e->getMessage()]);

            return response()->json(['error' => $this->mensajeSql($e)], 422);
        }

        return response()->json(['resultados' => array_map(fn ($c) => $this->resumen($c), $filas)]);
    }

    /** Busca la cédula en el padrón; si el cliente ya está registrado, lo devuelve. */
    public function padron(Request $request, string $cedula): JsonResponse
    {
        $cedula = Padron::normalizar($cedula);

        if (! preg_match('/^\d{9,12}$/', $cedula)) {
            return response()->json(['error' => 'La cédula debe tener entre 9 y 12 dígitos, sin guiones.'], 422);
        }

        if (Sp::disponibles()) {
            $existente = Sp::consultar('sp_cliente_buscar', ['texto' => $cedula])[0] ?? null;

            if ($existente) {
                return response()->json(['registrado' => $this->resumen($existente)]);
            }
        }

        try {
            $datos = Padron::consultar($cedula);
        } catch (\RuntimeException $e) {
            return response()->json(['error' => $e->getMessage()], 503);
        }

        if ($datos === null) {
            return response()->json(['error' => 'La cédula no aparece en el padrón. Revise el número o escriba el nombre a mano.'], 404);
        }

        return response()->json(['padron' => $datos]);
    }

    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'cedula' => ['required', 'string', 'max:20', 'regex:/^[0-9][0-9 \-]{7,18}[0-9]$/'],
            'nombre' => ['required', 'string', 'max:50'],
            'apellido' => ['required', 'string', 'max:50'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'correo' => ['nullable', 'email', 'max:100'],
            'acepta_privacidad' => ['nullable', 'boolean'],
        ], [
            'cedula.regex' => 'La cédula debe tener entre 9 y 12 dígitos.',
        ]);

        $cedula = Padron::normalizar($datos['cedula']);

        if (! preg_match('/^\d{9,12}$/', $cedula)) {
            return response()->json(['message' => 'La cédula debe tener entre 9 y 12 dígitos.', 'errors' => ['cedula' => ['La cédula debe tener entre 9 y 12 dígitos.']]], 422);
        }

        $cliente = [
            'cedula' => $cedula,
            'nombre' => trim($datos['nombre']),
            'apellido' => trim($datos['apellido']),
            'telefono' => $datos['telefono'] ?? null,
            'correo' => $datos['correo'] ?? null,
        ];

        try {
            // sp_cliente_insertar maneja su propia transacción (y rechaza cédulas repetidas)
            if (Sp::disponibles()) {
                $id = Sp::insertar('sp_cliente_insertar', $cliente, 'id_cliente');
                Sp::ejecutar('sp_cliente_consentimiento', ['id_cliente' => $id, 'acepta' => (int) $request->boolean('acepta_privacidad')]);
            } else {
                $id = $this->insertarSinProcedimientos($cliente, $request->boolean('acepta_privacidad'));
            }
        } catch (\Throwable $e) {
            Log::warning('Caja: no se pudo registrar el cliente', ['error' => $e->getMessage()]);

            return response()->json(['message' => $this->mensajeSql($e)], 422);
        }

        BitacoraEvento::registrar('CLIENTE_CREADO', 'Cliente #' . $id . ' registrado desde la caja');

        return response()->json(['cliente' => $this->resumen((object) [
            'id_cliente' => $id,
            'nombre' => $cliente['nombre'],
            'apellido' => $cliente['apellido'],
            'cedula_final' => substr($cedula, -4),
            'correo' => $cliente['correo'],
        ])], 201);
    }

    private function resumen(object $c): array
    {
        return [
            'id' => (int) $c->id_cliente,
            'nombre' => trim($c->nombre . ' ' . $c->apellido),
            'cedula' => $c->cedula_final ? '•••' . $c->cedula_final : null,
            'correo' => $this->ocultarCorreo($c->correo ?? null),
        ];
    }

    /** ana.mora@example.com → an•••@example.com: el cajero confirma el correo sin verlo entero. */
    private function ocultarCorreo(?string $correo): ?string
    {
        if (! $correo || ! str_contains($correo, '@')) {
            return null;
        }

        [$usuario, $dominio] = explode('@', $correo, 2);

        return mb_substr($usuario, 0, 2) . '•••@' . $dominio;
    }

    /** Pruebas automáticas (SQLite, sin procedimientos): busca solo por nombre. */
    private function buscarSinProcedimientos(string $texto): array
    {
        return DB::table('CLIENTE')
            ->whereRaw("(nombre || ' ' || apellido) LIKE ?", ['%' . $texto . '%'])
            ->orderBy('apellido')->orderBy('nombre')
            ->limit(15)
            ->get(['id_cliente', 'nombre', 'apellido', 'correo'])
            ->map(fn ($c) => (object) [...(array) $c, 'cedula_final' => null])
            ->all();
    }

    /** Pruebas automáticas (SQLite, sin procedimientos). */
    private function insertarSinProcedimientos(array $cliente, bool $acepta): int
    {
        if (Schema::hasColumn('CLIENTE', 'fecha_consentimiento')) {
            $cliente['fecha_consentimiento'] = $acepta ? now() : null;
        }

        return (int) DB::table('CLIENTE')->insertGetId($cliente, 'id_cliente');
    }
}

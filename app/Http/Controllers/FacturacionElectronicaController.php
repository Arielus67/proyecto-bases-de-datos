<?php

namespace App\Http\Controllers;

use App\Models\BitacoraEvento;
use App\Support\Fe\Configuracion;
use App\Support\Fe\Correo;
use App\Support\Fe\Documento;
use App\Support\Fe\Emisor;
use App\Support\Fe\Firmador;
use App\Support\Fe\Hacienda;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\Rule;

/**
 * Factura electrónica de Hacienda: configuración del emisor (credenciales del ATV, llave
 * criptográfica, sucursal y terminal) y panel de comprobantes con su estado ante Hacienda.
 */
class FacturacionElectronicaController extends Controller
{
    public const ESTADOS = [
        Emisor::PENDIENTE => 'Pendiente de envío',
        Emisor::ENVIADO => 'Enviado, esperando respuesta',
        Emisor::ACEPTADO => 'Aceptado',
        Emisor::RECHAZADO => 'Rechazado por Hacienda',
        Emisor::ERROR => 'Error, requiere revisión',
    ];

    public function edit()
    {
        $config = Configuracion::actual();

        return view('admin.facturacion-electronica.configuracion', [
            'config' => $config,
            'faltantes' => $config ? Emisor::faltantes($config) : [],
        ]);
    }

    public function update(Request $request)
    {
        $config = Configuracion::actual();

        if (! $config) {
            return back()->with('error', 'Falta la tabla de facturación electrónica. Ejecute php artisan restaurante:actualizar.');
        }

        $datos = $request->validate([
            'activa' => ['required', 'boolean'],
            'ambiente' => ['required', Rule::in(['sandbox', 'produccion'])],
            'usuario_atv' => ['nullable', 'string', 'max:150'],
            'clave_atv' => ['nullable', 'string', 'max:255'],
            'llave_p12' => ['nullable', 'file', 'max:100'],
            'pin_p12' => ['nullable', 'required_with:llave_p12', 'string', 'max:50'],
            'sucursal' => ['required', 'regex:/^\d{1,3}$/'],
            'terminal' => ['required', 'regex:/^\d{1,5}$/'],
        ], [
            'pin_p12.required_with' => 'Escriba el PIN de la llave criptográfica.',
            'llave_p12.max' => 'La llave criptográfica no puede pesar más de 100 KB.',
            'sucursal.regex' => 'La sucursal es un número de hasta 3 dígitos.',
            'terminal.regex' => 'La terminal es un número de hasta 5 dígitos.',
        ]);

        $datos['sucursal'] = str_pad($datos['sucursal'], 3, '0', STR_PAD_LEFT);
        $datos['terminal'] = str_pad($datos['terminal'], 5, '0', STR_PAD_LEFT);

        if ($request->hasFile('llave_p12')) {
            $contenido = (string) file_get_contents($request->file('llave_p12')->getRealPath());

            try {
                $llave = Firmador::leerLlave($contenido, (string) $datos['pin_p12']);
            } catch (\Throwable $e) {
                return back()->withInput()->withErrors(['llave_p12' => $e->getMessage()]);
            }

            if ($llave['vence'] < now()) {
                return back()->withInput()->withErrors(['llave_p12' => 'Esta llave venció el ' . $llave['vence']->format('d/m/Y') . '.']);
            }

            $datos['llave_p12'] = $contenido;
            $datos['certificado_titular'] = mb_substr($llave['titular'], 0, 255);
            $datos['certificado_vence'] = $llave['vence']->format('Y-m-d H:i:s');
        } else {
            unset($datos['llave_p12'], $datos['pin_p12']);
        }

        Configuracion::guardar($datos);

        // Solo se activa con todo completo: si no, cada cobro quedaría en ERROR
        $faltan = Emisor::faltantes(Configuracion::actual());

        if ($datos['activa'] && $faltan) {
            Configuracion::guardar(['activa' => 0] + $datos);

            return redirect()->route('admin.fe.edit')->with('error', 'Se guardó la configuración, pero la emisión sigue apagada. Falta: ' . implode(' ', $faltan));
        }

        BitacoraEvento::registrar('FE_CONFIGURACION', 'Facturación electrónica ' . ($datos['activa'] ? 'activa' : 'apagada') . ' (' . $datos['ambiente'] . ', sucursal ' . $datos['sucursal'] . ', terminal ' . $datos['terminal'] . ')'
            . ($request->hasFile('llave_p12') ? '. Se cargó una llave criptográfica nueva.' : '.'));

        return redirect()->route('admin.fe.edit')->with('success', 'Configuración de facturación electrónica guardada.');
    }

    /** Pide un token a Hacienda con las credenciales guardadas. */
    public function probar()
    {
        $config = Configuracion::actual();

        if (! $config) {
            return back()->with('error', 'Falta la tabla de facturación electrónica.');
        }

        try {
            Hacienda::desdeConfiguracion($config)->probarCredenciales();
        } catch (\Throwable $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Conexión correcta: Hacienda aceptó las credenciales del ATV (' . ($config->ambiente() === 'produccion' ? 'producción' : 'pruebas') . ').');
    }

    public function index(Request $request)
    {
        $filtros = $request->validate([
            'estado' => ['nullable', Rule::in(array_keys(self::ESTADOS))],
            'tipo' => ['nullable', Rule::in(Documento::TIPOS)],
            'fecha' => ['nullable', 'date'],
        ]);

        try {
            $items = DB::connection()->table('COMPROBANTE_ELECTRONICO as c')
                ->join('FACTURA as f', 'f.id_factura', '=', 'c.id_factura')
                ->when($filtros['estado'] ?? null, fn ($q, $v) => $q->where('c.estado', $v))
                ->when($filtros['tipo'] ?? null, fn ($q, $v) => $q->where('c.tipo', $v))
                ->when($filtros['fecha'] ?? null, fn ($q, $v) => $q->whereDate('c.fecha_emision', $v))
                ->orderByDesc('c.id_comprobante')
                ->select('c.id_comprobante', 'c.tipo', 'c.consecutivo', 'c.fecha_emision', 'c.estado', 'c.total', 'c.receptor_nombre', 'c.ambiente', 'c.detalle_estado', 'f.numero_factura', 'f.id_factura')
                ->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['c.consecutivo', 'c.clave', 'c.receptor_nombre', 'f.numero_factura']))
                ->paginate(20)->withQueryString();

            $conteo = DB::connection()->table('COMPROBANTE_ELECTRONICO')
                ->selectRaw('estado, COUNT(*) AS total')
                ->groupBy('estado')
                ->pluck('total', 'estado');
        } catch (\Throwable) {
            return redirect()->route('admin.fe.edit')->with('error', 'Falta la tabla de facturación electrónica. Ejecute php artisan restaurante:actualizar.');
        }

        return view('admin.facturacion-electronica.index', compact('items', 'conteo'));
    }

    public function show($id)
    {
        $item = $this->comprobante((int) $id);

        $relacionados = DB::connection()->table('COMPROBANTE_ELECTRONICO')
            ->where('id_factura', $item->id_factura)
            ->where('id_comprobante', '<>', $item->id_comprobante)
            ->get(['id_comprobante', 'tipo', 'consecutivo', 'estado']);

        return view('admin.facturacion-electronica.show', compact('item', 'relacionados'));
    }

    public function xml($id, string $documento)
    {
        $item = $this->comprobante((int) $id);
        $contenido = $documento === 'respuesta' ? $item->xml_respuesta : $item->xml_firmado;

        abort_if(blank($contenido), 404, 'Este comprobante todavía no tiene ese XML.');

        return response($contenido, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $item->clave . ($documento === 'respuesta' ? '-respuesta' : '') . '.xml"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function reintentar($id)
    {
        $item = $this->comprobante((int) $id);

        if (in_array($item->estado, [Emisor::ACEPTADO, Emisor::RECHAZADO], true)) {
            return back()->with('error', 'Este comprobante ya tiene respuesta definitiva de Hacienda.');
        }

        Emisor::reintentar($item->id_comprobante);
        $estado = Emisor::procesar($item->id_comprobante);

        BitacoraEvento::registrar('FE_REINTENTO', 'Reintento del comprobante ' . $item->consecutivo . ': ' . $estado);

        return back()->with($estado === Emisor::ERROR ? 'error' : 'success', 'Comprobante procesado. Estado: ' . (self::ESTADOS[$estado] ?? $estado) . '.');
    }

    public function reenviarCorreo($id)
    {
        $item = $this->comprobante((int) $id);

        if ($item->estado !== Emisor::ACEPTADO || ! filter_var($item->receptor_correo, FILTER_VALIDATE_EMAIL)) {
            return back()->with('error', 'Solo se envían por correo los comprobantes aceptados de clientes con correo.');
        }

        if (! Correo::enviar($item->id_comprobante, forzar: true)) {
            return back()->with('error', 'No se pudo enviar el correo. Revise la configuración de correo (MAIL_*) y el registro del sistema.');
        }

        BitacoraEvento::registrar('FE_CORREO', 'Comprobante ' . $item->consecutivo . ' reenviado a ' . $item->receptor_correo);

        return back()->with('success', 'Comprobante enviado a ' . $item->receptor_correo . '.');
    }

    /**
     * Busca en el catálogo CABYS de Hacienda (API pública) por texto o por código. Pasa por el
     * servidor porque la política de seguridad del sitio no deja al navegador llamar a otros
     * dominios. Resultados en caché un día.
     */
    public function buscarCabys(Request $request)
    {
        abort_unless($request->user()->can('productos.crear') || $request->user()->can('productos.editar'), 403);

        $q = trim((string) $request->validate(['q' => ['required', 'string', 'min:3', 'max:80']])['q']);
        $parametro = preg_match('/^\d{13}$/', $q) ? ['codigo' => $q] : ['q' => $q, 'top' => 15];

        try {
            $resultados = Cache::remember('fe.cabys.' . md5(json_encode($parametro)), now()->addDay(), function () use ($parametro) {
                $respuesta = Http::timeout(10)->connectTimeout(5)->acceptJson()->get((string) config('factura_electronica.cabys_url'), $parametro);

                if (! $respuesta->successful()) {
                    throw new \RuntimeException('HTTP ' . $respuesta->status());
                }

                // Por código responde una lista; por texto, {cabys: [...]}
                $lista = isset($parametro['codigo']) ? (array) $respuesta->json() : (array) $respuesta->json('cabys', []);

                return collect($lista)
                    ->filter(fn ($c) => is_array($c) && preg_match('/^\d{13}$/', (string) ($c['codigo'] ?? '')))
                    ->map(fn ($c) => ['codigo' => $c['codigo'], 'descripcion' => (string) ($c['descripcion'] ?? ''), 'impuesto' => $c['impuesto'] ?? null])
                    ->values()
                    ->all();
            });
        } catch (\Throwable) {
            return response()->json(['error' => 'No se pudo consultar el catálogo CABYS de Hacienda. Intente de nuevo o escriba el código.'], 502);
        }

        return response()->json(['resultados' => $resultados]);
    }

    private function comprobante(int $id): object
    {
        $item = DB::connection()->table('COMPROBANTE_ELECTRONICO as c')
            ->join('FACTURA as f', 'f.id_factura', '=', 'c.id_factura')
            ->where('c.id_comprobante', $id)
            ->select('c.*', 'f.numero_factura', 'f.estado as estado_factura')
            ->first();

        abort_if(! $item, 404);

        return $item;
    }
}

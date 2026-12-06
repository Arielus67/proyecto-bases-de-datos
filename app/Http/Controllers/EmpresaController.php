<?php

namespace App\Http\Controllers;

use App\Support\Empresa;
use App\Support\ImagenSegura;
use App\Support\Pais;
use App\Support\Sp;
use App\Support\Ubicaciones;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;

/**
 * Configuración de la empresa: nombre comercial, datos fiscales, contacto, logo, tasas de
 * IVA y servicio, y datos del responsable de privacidad. Se guarda con sp_empresa_actualizar.
 * El nombre comercial reemplaza a APP_NAME en todo el sistema (login, menú, ticket, títulos).
 */
class EmpresaController extends Controller
{
    private const CARPETA_LOGO = 'img/empresa';

    public const TIPOS_IDENTIFICACION = [
        'JURIDICA' => 'Cédula jurídica',
        'FISICA' => 'Cédula física',
        'DIMEX' => 'DIMEX',
        'NITE' => 'NITE',
    ];

    public function edit()
    {
        return view('admin.empresa.edit', [
            'datos' => Empresa::datos(),
            'disponible' => Sp::disponibles() && $this->tablaExiste(),
        ]);
    }

    public function update(Request $request)
    {
        if (! Sp::disponibles() || ! $this->tablaExiste()) {
            return back()->with('error', 'Falta la tabla EMPRESA. Ejecute php artisan restaurante:actualizar.');
        }

        $datos = $request->validate([
            'nombre_comercial' => ['required', 'string', 'max:100'],
            'razon_social' => ['nullable', 'string', 'max:150'],
            'tipo_identificacion' => ['required', Rule::in(array_keys(self::TIPOS_IDENTIFICACION))],
            'identificacion' => ['nullable', 'string', 'max:20', 'regex:/^[0-9A-Za-z-]+$/'],
            'actividad_economica' => ['nullable', 'string', 'max:20', 'regex:/^[0-9.]+$/'],
            'telefono' => ['nullable', 'string', 'max:30', 'regex:/^[0-9+() -]+$/'],
            'correo' => ['nullable', 'email', 'max:100'],
            'sitio_web' => ['nullable', 'url:http,https', 'max:150'],
            'pais' => ['required', Rule::in(array_keys(Pais::lista()))],
            'tipo_cambio' => ['nullable', 'numeric', 'decimal:0,4', 'gt:0', 'max:100000'],
            'provincia' => ['nullable', 'string', 'max:50'],
            'canton' => ['nullable', 'string', 'max:50'],
            'distrito' => ['nullable', 'string', 'max:50'],
            'direccion' => ['nullable', 'string', 'max:255'],
            'tasa_iva' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'tasa_servicio' => ['required', 'numeric', 'decimal:0,2', 'min:0', 'max:100'],
            'mensaje_ticket' => ['nullable', 'string', 'max:255'],
            'responsable_datos' => ['nullable', 'string', 'max:150'],
            'correo_privacidad' => ['nullable', 'email', 'max:100'],
            'dias_retencion_bitacora' => ['required', 'integer', 'min:30', 'max:3650'],
            'logo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:1024', 'dimensions:max_width=4000,max_height=4000'],
            'quitar_logo' => ['nullable', 'boolean'],
        ], [
            'identificacion.regex' => 'La identificación solo puede tener números, letras y guiones.',
            'actividad_economica.regex' => 'El código de actividad económica solo lleva números y puntos.',
            'telefono.regex' => 'El teléfono solo puede tener números, espacios, +, paréntesis y guiones.',
            'logo.max' => 'El logo no puede pesar más de 1 MB.',
        ]);

        // En los países con división cargada (Costa Rica), provincia, cantón y distrito deben existir y coincidir
        if ($campo = Ubicaciones::validar($datos['pais'], $datos['provincia'] ?? null, $datos['canton'] ?? null, $datos['distrito'] ?? null)) {
            $nivel = mb_strtolower(Ubicaciones::niveles($datos['pais'])[array_search($campo, ['provincia', 'canton', 'distrito'], true)]);

            return back()->withInput()->withErrors([$campo => "Seleccione un {$nivel} válido de la lista."]);
        }

        $logoAnterior = Empresa::datos()->logo ?? null;
        $logo = $logoAnterior;

        if ($request->boolean('quitar_logo')) {
            $logo = null;
        }

        if ($request->hasFile('logo')) {
            $logo = ImagenSegura::guardar($request->file('logo'), self::CARPETA_LOGO, 600);
        }

        // El país cambia moneda y formas de pago; las tasas, solo si no se tocaron en el formulario
        $anterior = Empresa::datos();
        $cambioPais = $datos['pais'] !== Pais::codigo();
        $tasasSinTocar = (float) $datos['tasa_iva'] === (float) $anterior->tasa_iva
            && (float) $datos['tasa_servicio'] === (float) $anterior->tasa_servicio;
        $tipoCambio = $request->filled('tipo_cambio') ? (float) $datos['tipo_cambio'] : null;

        unset($datos['quitar_logo'], $datos['tipo_cambio']);
        $datos['logo'] = $logo;

        try {
            Sp::ejecutar('sp_empresa_actualizar', $datos);
        } catch (\Throwable $e) {
            // El procedimiento rechazó los datos: el logo recién subido no se usa
            if ($logo && $logo !== $logoAnterior) {
                File::delete(public_path($logo));
            }

            return back()->withInput()->with('error', $this->mensajeSql($e));
        }

        Empresa::olvidar();

        try {
            if ($cambioPais) {
                Pais::configurar($datos['pais'], $tasasSinTocar);
            } elseif (Pais::moneda() !== 'USD') {
                // El tipo de cambio escrito era de la moneda del país que se mostraba
                Sp::disponibles()
                    ? Sp::ejecutar('sp_empresa_tipo_cambio', ['tipo_cambio' => $tipoCambio])
                    : \Illuminate\Support\Facades\DB::connection()->table('EMPRESA')->where('id_empresa', 1)->update(['tipo_cambio' => $tipoCambio]);
            }
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $this->mensajeSql($e));
        } finally {
            Empresa::olvidar();
        }

        if ($logoAnterior && $logoAnterior !== $logo && str_starts_with($logoAnterior, self::CARPETA_LOGO . '/')) {
            File::delete(public_path($logoAnterior));
        }

        return redirect()->route('admin.empresa.edit')->with('success', $cambioPais
            ? 'Datos guardados. El sistema quedó configurado para ' . Pais::datos()['nombre'] . ': montos en ' . Pais::datos()['nombre_moneda'] . ' y sus formas de pago.' . ($tasasSinTocar ? ' También se pusieron sus tasas de impuesto y servicio.' : '')
            : 'Datos de la empresa guardados. El nombre y las tasas ya se aplican en todo el sistema.');
    }

    private function tablaExiste(): bool
    {
        try {
            \Illuminate\Support\Facades\DB::connection()->table('EMPRESA')->limit(1)->exists();

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}

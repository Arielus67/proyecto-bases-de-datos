<?php

namespace App\Http\Controllers;

use App\Support\Comercial;
use App\Support\Seo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Solicitud de demostración desde la página comercial. No se guarda en la base: se envía por
 * correo a ventas (SISTEMA_MARCA_CORREO) y, si el correo falla, se ofrece WhatsApp con los
 * mismos datos para que la solicitud no se pierda.
 */
class DemostracionController extends Controller
{
    public const PROVINCIAS = ['San José', 'Alajuela', 'Cartago', 'Heredia', 'Guanacaste', 'Puntarenas', 'Limón'];

    public const NEGOCIOS = ['Restaurante', 'Soda', 'Cafetería', 'Bar', 'Comida rápida', 'Otro'];

    public const HORARIOS = ['Mañana', 'Tarde', 'Cualquier momento'];

    public function formulario(Request $request)
    {
        abort_unless(Seo::comercial(), 404);

        return view('demostracion.formulario', [
            'provincias' => self::PROVINCIAS,
            'negocios' => self::NEGOCIOS,
            'horarios' => self::HORARIOS,
            'cliente' => ContratacionController::clienteDe($request),
        ]);
    }

    public function enviar(Request $request)
    {
        abort_unless(Seo::comercial(), 404);

        // Campo trampa: las personas no lo ven; los robots que llenan todo, sí. Se responde como si
        // se hubiera enviado para no darles pistas.
        if (filled($request->input('sitio_web'))) {
            return redirect()->route('demostracion')->with('demostracion_enviada', true);
        }

        $datos = $request->validate([
            'nombre' => ['required', 'string', 'max:80'],
            'restaurante' => ['required', 'string', 'max:100'],
            'telefono' => ['required', 'string', 'max:20', 'regex:/^[0-9+()\s-]{8,20}$/'],
            'correo' => ['nullable', 'email', 'max:100'],
            'provincia' => ['required', 'in:' . implode(',', self::PROVINCIAS)],
            'negocio' => ['required', 'in:' . implode(',', self::NEGOCIOS)],
            'horario' => ['nullable', 'in:' . implode(',', self::HORARIOS)],
            'mensaje' => ['nullable', 'string', 'max:500'],
            'acepta' => ['accepted'],
        ], [
            'nombre.required' => 'Escriba su nombre.',
            'restaurante.required' => 'Escriba el nombre de su negocio.',
            'telefono.required' => 'Escriba un teléfono para coordinar la demostración.',
            'telefono.regex' => 'Escriba el teléfono solo con números (por ejemplo 8888 8888).',
            'correo.email' => 'Revise el correo: parece incompleto.',
            'provincia.required' => 'Elija su provincia.',
            'provincia.in' => 'Elija su provincia de la lista.',
            'negocio.required' => 'Elija el tipo de negocio.',
            'negocio.in' => 'Elija el tipo de negocio de la lista.',
            'acepta.accepted' => 'Necesitamos su permiso para usar estos datos y contactarle.',
        ]);

        $lineas = [
            'Nueva solicitud de demostración desde la página comercial.',
            '',
            "Nombre: {$datos['nombre']}",
            "Negocio: {$datos['restaurante']} ({$datos['negocio']})",
            "Provincia: {$datos['provincia']}",
            "Teléfono: {$datos['telefono']}",
            'Correo: ' . ($datos['correo'] ?? '—'),
            'Horario preferido: ' . ($datos['horario'] ?? '—'),
            'Mensaje: ' . ($datos['mensaje'] ?? '—'),
            '',
            'Enviada el ' . now()->format('d/m/Y H:i') . '. La persona aceptó que la contacten para coordinar la demostración.',
        ];

        $destino = Comercial::correo();

        try {
            throw_unless($destino, new \RuntimeException('No hay correo de ventas configurado (SISTEMA_MARCA_CORREO).'));

            Mail::send([
                'html' => 'correos.solicitud-demostracion',
                'raw' => implode("\n", $lineas),
            ], ['datos' => $datos, 'marca' => Comercial::marca(), 'fecha' => now()], function ($mensaje) use ($destino, $datos) {
                $mensaje->to($destino)->subject("Demostración: {$datos['restaurante']} ({$datos['provincia']})");
                if (! empty($datos['correo'])) {
                    $mensaje->replyTo($datos['correo'], $datos['nombre']);
                }
            });
        } catch (Throwable $e) {
            Log::warning('No se pudo enviar la solicitud de demostración', ['error' => $e->getMessage()]);

            $whatsapp = Comercial::enlaceWhatsapp(implode("\n", [
                '¡Hola, equipo de ' . Comercial::marca() . '! 👋',
                'Quiero agendar una demostración del sistema.',
                '',
                "*Nombre:* {$datos['nombre']}",
                "*Negocio:* {$datos['restaurante']} ({$datos['provincia']})",
                "*Teléfono:* {$datos['telefono']}",
            ]));

            return back()->withInput()->with('demostracion_error', $whatsapp ?? true);
        }

        return redirect()->route('demostracion')->with('demostracion_enviada', true);
    }
}

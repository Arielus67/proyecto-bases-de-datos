<?php

namespace App\Support\Fe;

use App\Support\Empresa;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Entrega del comprobante al cliente: cuando Hacienda lo acepta y el receptor tiene correo, se le
 * envía el XML firmado, la respuesta de Hacienda y, en el cuerpo, la representación del
 * comprobante (emisor, clave, consecutivo, líneas y totales).
 */
final class Correo
{
    /** Envía el comprobante si corresponde. Devuelve true si se envió. */
    public static function enviar(int $idComprobante, bool $forzar = false): bool
    {
        $bd = DB::connection();
        $c = $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->first();

        if (! $c || $c->estado !== Emisor::ACEPTADO || ! filter_var($c->receptor_correo, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if ($c->correo_enviado && ! $forzar) {
            return false;
        }

        try {
            $datos = self::datosVista($c);

            Mail::send('correos.comprobante-electronico', $datos, function ($m) use ($c, $datos) {
                $m->to($c->receptor_correo, $c->receptor_nombre)
                    ->subject($datos['titulo'] . ' ' . $c->consecutivo . ' · ' . $datos['empresa']->nombre_comercial)
                    ->attachData($c->xml_firmado, $c->clave . '.xml', ['mime' => 'application/xml']);

                if ($c->xml_respuesta) {
                    $m->attachData($c->xml_respuesta, $c->clave . '-respuesta.xml', ['mime' => 'application/xml']);
                }

                if (filter_var($datos['empresa']->correo ?? null, FILTER_VALIDATE_EMAIL)) {
                    $m->replyTo($datos['empresa']->correo, $datos['empresa']->nombre_comercial);
                }
            });
        } catch (\Throwable $e) {
            Log::warning('Factura electrónica: no se pudo enviar el comprobante por correo', ['comprobante' => $idComprobante, 'error' => $e->getMessage()]);

            return false;
        }

        $bd->table('COMPROBANTE_ELECTRONICO')->where('id_comprobante', $idComprobante)->update(['correo_enviado' => now()->format('Y-m-d H:i:s')]);

        return true;
    }

    private static function datosVista(object $c): array
    {
        $bd = DB::connection();
        $datos = Emisor::datos($c);
        $xml = XmlComprobante::construir($datos);

        return [
            'comprobante' => $c,
            'titulo' => Documento::nombre($c->tipo),
            'empresa' => Empresa::datos(),
            'fecha' => Carbon::parse($c->fecha_emision),
            'lineas' => $datos['lineas'],
            'servicio' => $datos['servicio'],
            'resumen' => $xml->resumen(),
            'referencia' => $datos['referencia'],
            'factura' => $bd->table('FACTURA')->where('id_factura', $c->id_factura)->value('numero_factura'),
        ];
    }
}

<?php

namespace App\Http\Middleware;

use App\Support\SesionSql;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Le dice a MySQL quién hace la petición (variables @app_id_empleado y @app_usuario) para
 * que los triggers trg_pedido_auditoria_* registren al empleado real y no la cuenta de
 * conexión compartida de la aplicación.
 */
class IdentificarUsuarioSql
{
    public function handle(Request $request, Closure $next): Response
    {
        $empleado = $request->user();

        if ($empleado) {
            SesionSql::establecer('id_empleado', (int) $empleado->id_empleado);
            SesionSql::establecer('usuario', 'app:' . $empleado->correo);
        }

        return $next($request);
    }
}

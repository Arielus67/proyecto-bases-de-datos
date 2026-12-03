<?php

namespace App\Http\Controllers;

use App\Models\RespaldoBd;
use App\Support\ActualizadorEsquema;
use App\Support\Empresa;
use App\Support\Restauracion;
use App\Support\SesionUnica;
use App\Support\RespaldoMysql;
use App\Support\Sp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class RespaldoController extends Controller
{
    public function index()
    {
        try {
            $items = RespaldoBd::with('empleado')->orderByDesc('fecha_hora')->tap(fn ($consulta) => \App\Support\Busqueda::en(request(), $consulta, ['nombre_archivo', 'resultado', 'empleado.nombre', 'empleado.apellido']))
                ->paginate(15)->withQueryString();
        } catch (\Throwable $e) {
            Log::warning('No se pudo leer el historial de respaldos', ['error' => $e->getMessage()]);

            $items = null;
        }

        return view('admin.respaldos.index', [
            'items' => $items,
            'ruta' => $this->carpetaRespaldos(),
            'rutaEnv' => config('restaurante.respaldos.ruta'),
        ]);
    }

    public function store(Request $request)
    {
        try {
            $archivo = $this->generarRespaldo((int) $request->user()->id_empleado);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Error al generar respaldo', ['error' => $e->getMessage()]);

            return back()->with('error', 'No se pudo generar el respaldo: ' . $this->mensajeSql($e));
        }

        return back()->with('success', 'Respaldo generado y verificado correctamente: ' . $archivo);
    }

    public function verificar($id)
    {
        $respaldo = RespaldoBd::findOrFail($id);

        $fallo = RespaldoMysql::verificar($respaldo->ruta_completa, $respaldo->hash_sha256);

        try {
            $this->marcarVerificacion($respaldo, $fallo);
        } catch (\Throwable $e) {
            Log::warning('No se pudo guardar el resultado de la verificación', ['respaldo' => $respaldo->id_respaldo, 'error' => $e->getMessage()]);
        }

        if ($fallo !== null) {
            Log::error('Falló la verificación del respaldo', ['respaldo' => $respaldo->id_respaldo, 'error' => $fallo]);

            return back()->with('error', 'El respaldo no pasó la verificación: ' . $fallo . '.');
        }

        return back()->with('success', 'El respaldo ' . $respaldo->nombre_archivo . ' está íntegro.');
    }

    public function confirmarRestauracion(Request $request)
    {
        $respaldos = RespaldoBd::with('empleado')
            ->where('verificado', 1)
            ->orderByDesc('fecha_hora')
            ->get();

        if ($respaldos->isEmpty()) {
            return redirect()->route('admin.respaldos.index')
                ->with('error', 'No hay respaldos verificados para restaurar. Genera uno primero.');
        }

        $elegido = (int) $request->query('respaldo', $respaldos->first()->id_respaldo);

        return view('admin.respaldos.restaurar', compact('respaldos', 'elegido'));
    }

    public function restaurar(Request $request)
    {
        $datos = $request->validate([
            'id_respaldo' => ['required', 'integer'],
            'contrasena' => ['required', 'string', 'max:100'],
            'confirmo' => ['accepted'],
        ], [
            'confirmo.accepted' => 'Marca la casilla para confirmar que entiendes que los datos actuales se reemplazan.',
        ]);

        $administrador = $request->user();

        if (! Hash::check($datos['contrasena'], $administrador->getAuthPassword())) {
            throw ValidationException::withMessages(['contrasena' => 'La contraseña no es correcta.']);
        }

        $respaldo = RespaldoBd::where('id_respaldo', $datos['id_respaldo'])->where('verificado', 1)->first();

        if (! $respaldo) {
            return back()->with('error', 'Ese respaldo no existe o no está verificado.');
        }

        if (! Sp::disponibles()) {
            return back()->with('error', 'La restauración solo está disponible con MySQL.');
        }

        $candado = Cache::store('file')->lock('restaurando-base-de-datos', 900);

        if (! $candado->get()) {
            return back()->with('error', 'Ya hay una restauración en curso. Espera a que termine.');
        }

        @set_time_limit(0);

        // Los demás usuarios reciben 503 hasta que termine (no se pierden pedidos ni cobros a medias)
        Restauracion::iniciar((int) $administrador->id_empleado);
        $actualizaciones = [];

        try {
            $previo = $this->generarRespaldo((int) $administrador->id_empleado, 'Respaldo automático antes de restaurar ' . $respaldo->nombre_archivo . '.');
            $historial = DB::connection()->table('RESPALDO_BD')->get()->map(fn ($fila) => (array) $fila)->all();

            $this->ejecutarRestauracion($respaldo->ruta_completa);

            $this->recuperarHistorial($historial, $respaldo->nombre_archivo, $administrador->nombre . ' ' . $administrador->apellido);

            // Un respaldo de una versión anterior queda al día con las actualizaciones pendientes
            $actualizaciones = ActualizadorEsquema::aplicarPendientes();
            Empresa::olvidar();
            $faltantes = $this->objetosFaltantes();
            $this->reiniciarSesiones($request);
        } catch (\RuntimeException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\Throwable $e) {
            Log::error('Falló la restauración de la base de datos', ['respaldo' => $respaldo->nombre_archivo, 'error' => $e->getMessage()]);
            DB::purge();

            return back()->with('error', 'No se pudo restaurar la base de datos: ' . $this->mensajeSql($e));
        } finally {
            Restauracion::terminar();
            $candado->release();
        }

        if (! Auth::check()) {
            return redirect()->route('login')->withErrors(['correo' => 'La base de datos se restauró, pero tu usuario no existe en ese respaldo. Entra con una cuenta que sí exista.']);
        }

        $mensaje = 'Base de datos restaurada con el respaldo ' . $respaldo->nombre_archivo
            . '. Antes se guardó el estado anterior en ' . basename(str_replace('\\', '/', $previo))
            . '. Todos los demás usuarios deben volver a iniciar sesión.'
            . ($actualizaciones ? ' Se aplicaron las actualizaciones: ' . implode(', ', $actualizaciones) . '.' : '');

        $redireccion = redirect()->route('admin.respaldos.index')->with('success', $mensaje);

        if ($faltantes !== []) {
            $redireccion->with('error', 'Ese respaldo es de una versión anterior de la base y le faltan: ' . implode(', ', $faltantes)
                . '. Ejecuta otra vez 1_RestauranteDB_estructura.sql y 2_RestauranteDB_programacion.sql para recrearlos sin perder los datos restaurados.');
        }

        return $redireccion;
    }

    private function generarRespaldo(int $idEmpleado, ?string $nota = null): string
    {
        $ruta = $this->carpetaRespaldos();

        if (blank($ruta)) {
            throw new \RuntimeException('No hay carpeta de respaldos: escribe DB_BACKUP_PATH en el archivo .env.');
        }

        if ($this->rutaPublica($ruta)) {
            throw new \RuntimeException('La carpeta de respaldos no puede estar dentro de la carpeta pública del proyecto.');
        }

        if (! Sp::disponibles()) {
            throw new \RuntimeException('Los respaldos solo están disponibles con MySQL.');
        }

        // mysqldump genera el archivo; sp_respaldo_registrar deja constancia en el historial
        $archivo = RespaldoMysql::generar($ruta);

        Sp::insertar('sp_respaldo_registrar', [
            'nombre_archivo' => $archivo['nombre'],
            'ruta_completa'  => $archivo['ruta'],
            'id_empleado'    => $idEmpleado,
            'tamano_bytes'   => $archivo['tamano'],
            'hash_sha256'    => $archivo['hash'],
            'verificado'     => true,
            'resultado'      => $nota ?? 'Respaldo completo generado con mysqldump y verificado.',
        ], 'id_respaldo');

        return $archivo['ruta'];
    }

    private function marcarVerificacion(RespaldoBd $respaldo, ?string $fallo): void
    {
        $resultado = $fallo === null
            ? 'Verificado el ' . now()->format('d/m/Y H:i') . ': archivo íntegro.'
            : 'Falló la verificación del ' . now()->format('d/m/Y H:i') . ': ' . $fallo . '.';

        if (Sp::disponibles()) {
            Sp::ejecutar('sp_respaldo_marcar_verificacion', [
                'id_respaldo' => $respaldo->id_respaldo,
                'verificado'  => $fallo === null,
                'resultado'   => $resultado,
            ]);

            return;
        }

        $respaldo->forceFill(['verificado' => $fallo === null ? 1 : 0, 'resultado' => $resultado])->save();
    }

    private function ejecutarRestauracion(string $archivo): void
    {
        $fallo = RespaldoMysql::verificar($archivo);

        if ($fallo !== null) {
            throw new \RuntimeException('El respaldo no se puede restaurar: ' . $fallo . '.');
        }

        // La conexión de la aplicación se cierra para no retener bloqueos mientras mysql reemplaza las tablas
        DB::disconnect();

        try {
            RespaldoMysql::restaurar($archivo);
        } finally {
            DB::purge();
        }
    }

    private function recuperarHistorial(array $historial, string $archivoRestaurado, string $responsable): void
    {
        $tabla = DB::connection()->table('RESPALDO_BD');
        $existentes = $tabla->pluck('nombre_archivo')->map(fn ($nombre) => (string) $nombre)->all();

        foreach ($historial as $fila) {
            if (in_array((string) $fila['nombre_archivo'], $existentes, true)) {
                continue;
            }

            unset($fila['id_respaldo']);
            DB::connection()->table('RESPALDO_BD')->insert($fila);
        }

        DB::connection()->table('RESPALDO_BD')
            ->where('nombre_archivo', $archivoRestaurado)
            ->update(['resultado' => mb_substr('Restaurado el ' . now()->format('d/m/Y H:i') . ' por ' . $responsable . '.', 0, 500)]);
    }

    private function objetosFaltantes(): array
    {
        $tablas = ['SESION_ACTIVA', 'TIEMPO_COCINA', 'BITACORA_EVENTO'];
        $procedimientos = ['sp_sesion_abrir', 'sp_sesion_validar', 'sp_sesion_cerrar', 'sp_respaldo_registrar'];

        $existentes = collect(DB::select(
            'SELECT TABLE_NAME AS nombre FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()
             UNION ALL
             SELECT ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = DATABASE()'
        ))->map(fn ($fila) => strtolower($fila->nombre))->all();

        return array_values(array_filter(
            [...$tablas, ...$procedimientos],
            fn ($nombre) => ! in_array(strtolower($nombre), $existentes, true)
        ));
    }

    private function reiniciarSesiones(Request $request): void
    {
        $administrador = $request->user();
        $vigente = DB::connection()->table('EMPLEADO')
            ->where('id_empleado', $administrador->id_empleado)
            ->where('activo', 1)
            ->exists();

        try {
            DB::connection()->table('SESION_ACTIVA')->delete();
        } catch (\Throwable $e) {
            Log::warning('No se pudo limpiar SESION_ACTIVA después de restaurar', ['error' => $e->getMessage()]);
        }

        $request->session()->forget(SesionUnica::CLAVE);

        if (! $vigente) {
            \App\Support\CierreSesion::restaurante($request);

            return;
        }

        try {
            SesionUnica::abrir($administrador->fresh(), $request);
        } catch (\Throwable $e) {
            Log::warning('No se pudo registrar la sesión después de restaurar', ['error' => $e->getMessage()]);
        }
    }

    private function carpetaRespaldos(): ?string
    {
        $ruta = config('restaurante.respaldos.ruta');

        return filled($ruta) ? (string) $ruta : null;
    }

    private function rutaPublica(string $ruta): bool
    {
        $normalizar = fn (string $valor) => rtrim(mb_strtolower(str_replace('\\', '/', $valor)), '/');

        return str_starts_with($normalizar($ruta) . '/', $normalizar(public_path()) . '/');
    }
}

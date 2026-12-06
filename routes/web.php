<?php

use App\Http\Controllers\AlertaStockController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BlogController;
use App\Http\Controllers\DemostracionController;
use App\Http\Controllers\SolucionController;
use App\Http\Controllers\CategoriaController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\ClientesCajaController;
use App\Http\Controllers\ControllerCaja;
use App\Http\Controllers\ControllerCocina;
use App\Http\Controllers\ControllerMesa;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DosPasosController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\EmpresaController;
use App\Http\Controllers\LegalController;
use App\Http\Controllers\PaginaInicialController;
use App\Http\Controllers\PwaController;
use App\Http\Controllers\ContratacionController;
use App\Http\Controllers\RestablecerContrasenaController;
use App\Http\Controllers\EstacionController;
use App\Http\Controllers\FacturaController;
use App\Http\Controllers\FacturacionElectronicaController;
use App\Http\Controllers\InsumoController;
use App\Http\Controllers\MesaController;
use App\Http\Controllers\MetodoPagoController;
use App\Http\Controllers\ComanderaController;
use App\Http\Controllers\ModalidadController;
use App\Http\Controllers\VentaRapidaController;
use App\Http\Controllers\PagoController;
use App\Http\Controllers\PedidoController;
use App\Http\Controllers\PlanEmpresaController;
use App\Http\Controllers\ProductoController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\RecetaController;
use App\Http\Controllers\ReporteVentasController;
use App\Http\Controllers\RespaldoController;
use App\Http\Controllers\RolController;
use App\Http\Controllers\TurnoCajaController;
use App\Http\Controllers\UbicacionController;
use Illuminate\Support\Facades\Route;

// Páginas públicas: idioma (español o inglés) y moneda (colones o dólares) que eligió el visitante
Route::middleware('preferencias')->group(function () {
    Route::middleware('guest')->group(function () {
        Route::get('/login', [AuthController::class, 'create'])->name('login');
        Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');

        // Recuperación de contraseña: enlace firmado que vence en 30 minutos y sirve una sola vez
        Route::get('/contrasena/olvido', [RestablecerContrasenaController::class, 'solicitar'])->name('contrasena.solicitar');
        Route::post('/contrasena/olvido', [RestablecerContrasenaController::class, 'enviar'])->middleware('throttle:5,10')->name('contrasena.enviar');
        Route::get('/contrasena/restablecer/{empleado}/{huella}', [RestablecerContrasenaController::class, 'formulario'])->middleware('signed')->name('contrasena.restablecer');
        Route::post('/contrasena/restablecer/{empleado}/{huella}', [RestablecerContrasenaController::class, 'guardar'])->middleware(['signed', 'throttle:5,10'])->name('contrasena.guardar');

        // Segundo paso del inicio de sesión (después de una contraseña correcta)
        Route::get('/login/verificacion', [DosPasosController::class, 'desafio'])->name('dos-pasos.desafio');
        Route::post('/login/verificacion', [DosPasosController::class, 'verificarDesafio'])->middleware('throttle:10,1')->name('dos-pasos.verificar');
    });

    // Documentos legales (públicos)
    Route::get('/privacidad', [LegalController::class, 'privacidad'])->name('legal.privacidad');
    // «/»: página de planes para visitantes; con sesión, redirige al módulo de inicio del empleado
    Route::get('/', PaginaInicialController::class)->middleware('publica')->name('inicio');
    Route::get('/robots.txt', [\App\Http\Controllers\SeoController::class, 'robots'])->name('seo.robots');
    Route::get('/sitemap.xml', [\App\Http\Controllers\SeoController::class, 'sitemap'])->name('seo.sitemap');
    Route::get('/terminos', [LegalController::class, 'terminos'])->name('legal.terminos');
    Route::get('/condiciones-de-contratacion', [LegalController::class, 'contratacion'])->middleware('publica')->name('legal.contratacion');

    // Páginas comerciales que se dejan indexar (middleware «publica»). Con PAGINA_COMERCIAL=false
    // responden 404: la instalación de un restaurante no muestra publicidad.
    Route::middleware('publica')->group(function () {
        foreach (config('soluciones.paginas') as $clave => $solucion) {
            Route::get($solucion['ruta'], SolucionController::class)->defaults('clave', $clave)->name("soluciones.{$clave}");
        }
        Route::get('/blog', [BlogController::class, 'indice'])->name('blog.indice');
        Route::get('/blog/{slug}', [BlogController::class, 'articulo'])->where('slug', '[a-z0-9-]+')->name('blog.articulo');
        Route::get('/demostracion', [DemostracionController::class, 'formulario'])->name('demostracion');
        Route::get('/aviso-de-privacidad', [LegalController::class, 'sitio'])->name('legal.sitio');
    });
    Route::post('/demostracion', [DemostracionController::class, 'enviar'])->middleware('throttle:5,10')->name('demostracion.enviar');

    // Contratación de planes con pago con tarjeta (ONVO Pay) desde la página comercial
    // Aplicación instalable (PWA): manifiesto con el nombre del restaurante y pantalla «Sin conexión»
    Route::get('/manifest.webmanifest', [PwaController::class, 'manifiesto'])->name('pwa.manifiesto');
    Route::get('/sin-conexion', [PwaController::class, 'sinConexion'])->name('pwa.sin-conexion');

    // Cliente que ya pagó su plan: se reconoce por una cookie cifrada o por el enlace firmado del comprobante
    Route::get('/mi-plan', [ContratacionController::class, 'miPlan'])->name('mi-plan');
    Route::get('/mi-plan/acceso/{orden}', [ContratacionController::class, 'accesoMiPlan'])
        ->middleware(['signed', 'throttle:20,1'])->where('orden', 'ARQ-[0-9]{6}-[A-Z0-9]{8}')->name('mi-plan.acceso');
    Route::post('/mi-plan/olvidar', [ContratacionController::class, 'olvidarMiPlan'])->name('mi-plan.olvidar');

    // Avisos de ONVO (firmados; sin sesión ni token CSRF)
    Route::post('/contratar/webhook/onvo', [ContratacionController::class, 'webhook'])
        ->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class)
        ->middleware('throttle:120,1')->name('contratar.webhook');

    Route::prefix('contratar')->name('contratar.')->group(function () {
        Route::get('/', [ContratacionController::class, 'formulario'])->name('formulario');
        Route::post('/', [ContratacionController::class, 'crear'])->middleware('throttle:6,10')->name('crear');
        Route::get('/retorno', [ContratacionController::class, 'retorno'])->middleware('throttle:30,1')->name('retorno');
        // PayPal vuelve aquí con ?token={orden}: aprobada (se captura) o cancelada
        Route::get('/paypal/retorno', [ContratacionController::class, 'paypalRetorno'])->middleware('throttle:30,1')->name('paypal.retorno');
        Route::get('/paypal/cancelado', [ContratacionController::class, 'paypalCancelado'])->middleware('throttle:30,1')->name('paypal.cancelado');
        Route::get('/resultado/{orden}', [ContratacionController::class, 'resultado'])->where('orden', 'ARQ-[0-9]{6}-[A-Z0-9]{8}')->name('resultado');
        Route::get('/pagar/{orden}', [ContratacionController::class, 'pagar'])->where('orden', 'ARQ-[0-9]{6}-[A-Z0-9]{8}')->name('pagar');
        Route::get('/simulador/{orden}', [ContratacionController::class, 'simulador'])->where('orden', 'ARQ-[0-9]{6}-[A-Z0-9]{8}')->name('simulador');
    });
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    // Seguridad de la cuenta: verificación en dos pasos (cada empleado gestiona la suya)
    Route::get('/cuenta/seguridad', [DosPasosController::class, 'cuenta'])->name('cuenta.seguridad');
    Route::post('/cuenta/seguridad/activar', [DosPasosController::class, 'activar'])->middleware('throttle:10,1')->name('cuenta.seguridad.activar');
    Route::post('/cuenta/seguridad/codigos', [DosPasosController::class, 'regenerarCodigos'])->middleware('throttle:5,1')->name('cuenta.seguridad.codigos');
    Route::delete('/cuenta/seguridad', [DosPasosController::class, 'desactivar'])->middleware('throttle:5,1')->name('cuenta.seguridad.desactivar');

    // Plataforma multiempresa: nombre de la empresa la primera vez y el plan contratado
    Route::middleware('can:empresa.configurar')->group(function () {
        Route::get('/bienvenida', [PlanEmpresaController::class, 'bienvenida'])->name('bienvenida');
        Route::post('/bienvenida', [PlanEmpresaController::class, 'guardarBienvenida'])->name('bienvenida.guardar');
        Route::get('/admin/mi-plan', [PlanEmpresaController::class, 'plan'])->name('mi-cuenta.plan');
    });

    Route::get('/sesion/latido', fn () => response()->noContent())->name('sesion.latido');
    // Token vigente para enviar lo que se guardó sin conexión (la página guardada puede tener uno vencido)
    Route::get('/sesion/token', fn () => response()->json(['csrf' => csrf_token(), 'usuario' => auth()->id()])
        ->header('Cache-Control', 'no-store'))->name('sesion.token');

    // Buscador del catálogo CABYS de Hacienda (formulario de productos)
    Route::get('api/cabys', [FacturacionElectronicaController::class, 'buscarCabys'])->middleware(['can:productos.ver', 'throttle:60,1', \App\Http\Middleware\SoloCostaRica::class])->name('api.cabys');

    // API interna de ubicaciones (listas en cascada país → provincia → cantón → distrito)
    Route::prefix('api/ubicaciones')->name('api.ubicaciones.')->middleware(['can:empresa.configurar', 'throttle:120,1'])->group(function () {
        Route::get('paises', [UbicacionController::class, 'paises'])->name('paises');
        Route::get('{pais}/provincias', [UbicacionController::class, 'provincias'])->where('pais', '[A-Za-z]{2}')->name('provincias');
        Route::get('{pais}/provincias/{provincia}/cantones', [UbicacionController::class, 'cantones'])->where('pais', '[A-Za-z]{2}')->name('cantones');
        Route::get('{pais}/provincias/{provincia}/cantones/{canton}/distritos', [UbicacionController::class, 'distritos'])->where('pais', '[A-Za-z]{2}')->name('distritos');
    });
});

Route::prefix('admin')->name('admin.')->middleware('auth')->group(function () {
    Route::get('/', [DashboardController::class, 'index'])->middleware('can:dashboard.ver')->name('dashboard');

    $catalogos = [
        'roles' => [RolController::class, 'rol', 'roles'],
        'empleados' => [EmpleadoController::class, 'empleado', 'empleados'],
        'categorias' => [CategoriaController::class, 'categoria', 'categorias'],
        'estaciones' => [EstacionController::class, 'estacion', 'estaciones'],
        'productos' => [ProductoController::class, 'producto', 'productos'],
        'insumos' => [InsumoController::class, 'insumo', 'insumos'],
        'proveedores' => [ProveedorController::class, 'proveedor', 'proveedores'],
        'recetas' => [RecetaController::class, 'receta', 'recetas'],
        'mesas' => [MesaController::class, 'mesa', 'mesas'],
        'clientes' => [ClienteController::class, 'cliente', 'clientes'],
        'metodos-pago' => [MetodoPagoController::class, 'metodo', 'metodos_pago'],
    ];

    foreach ($catalogos as $modulo => [$controlador, $parametro, $permiso]) {
        Route::resource($modulo, $controlador)
            ->except('show')
            ->parameters([$modulo => $parametro])
            ->middlewareFor('index', "can:{$permiso}.ver")
            ->middlewareFor(['create', 'store'], "can:{$permiso}.crear")
            ->middlewareFor(['edit', 'update'], "can:{$permiso}.editar")
            ->middlewareFor('destroy', "can:{$permiso}.eliminar");
    }

    Route::delete('empleados/{empleado}/dos-pasos', [DosPasosController::class, 'restablecer'])->middleware('can:empleados.editar')->name('empleados.dos-pasos.restablecer');
    Route::get('empresa', [EmpresaController::class, 'edit'])->middleware('can:empresa.configurar')->name('empresa.edit');
    Route::put('empresa', [EmpresaController::class, 'update'])->middleware('can:empresa.configurar')->name('empresa.update');
    // Modalidad de servicio: restaurante o mostrador, pantalla de cocina o comandera, ventas para llevar
    Route::get('modalidad', [ModalidadController::class, 'edit'])->middleware('can:empresa.configurar')->name('modalidad.edit');
    Route::put('modalidad', [ModalidadController::class, 'update'])->middleware('can:empresa.configurar')->name('modalidad.update');

    Route::get('clientes/{cliente}/exportar', [ClienteController::class, 'exportar'])->middleware('can:clientes.privacidad')->name('clientes.exportar');
    Route::patch('clientes/{cliente}/anonimizar', [ClienteController::class, 'anonimizar'])->middleware('can:clientes.privacidad')->name('clientes.anonimizar');

    Route::delete('empleados/{empleado}/sesion', [EmpleadoController::class, 'cerrarSesion'])->middleware('can:empleados.editar')->name('empleados.cerrar-sesion');

    Route::resource('turnos', TurnoCajaController::class)
        ->only(['index', 'create', 'store', 'edit', 'update'])
        ->middlewareFor('index', 'can:turnos.ver')
        ->middlewareFor(['create', 'store'], 'can:turnos.crear')
        ->middlewareFor(['edit', 'update'], 'can:turnos.editar');

    Route::middleware('can:pedidos.ver')->group(function () {
        Route::get('pedidos', [PedidoController::class, 'index'])->name('pedidos.index');
        Route::get('pedidos/{pedido}', [PedidoController::class, 'show'])->name('pedidos.show');
    });
    Route::patch('pedidos/{pedido}/anular', [PedidoController::class, 'anular'])->middleware('can:pedidos.anular')->name('pedidos.anular');

    Route::middleware('can:facturas.ver')->group(function () {
        Route::get('facturas', [FacturaController::class, 'index'])->name('facturas.index');
        Route::get('facturas/{factura}', [FacturaController::class, 'show'])->name('facturas.show');
    });
    Route::patch('facturas/{factura}/anular', [FacturaController::class, 'anular'])->middleware('can:facturas.anular')->name('facturas.anular');

    // Factura electrónica de Hacienda: configuración (credenciales y llave) y panel de comprobantes
    Route::prefix('facturacion-electronica')->name('fe.')->middleware(\App\Http\Middleware\SoloCostaRica::class)->group(function () {
        Route::middleware('can:empresa.configurar')->group(function () {
            Route::get('configuracion', [FacturacionElectronicaController::class, 'edit'])->name('edit');
            Route::put('configuracion', [FacturacionElectronicaController::class, 'update'])->name('update');
            Route::post('configuracion/probar', [FacturacionElectronicaController::class, 'probar'])->middleware('throttle:10,1')->name('probar');
            Route::post('comprobantes/{comprobante}/reintentar', [FacturacionElectronicaController::class, 'reintentar'])->middleware('throttle:30,1')->name('reintentar');
            Route::post('comprobantes/{comprobante}/correo', [FacturacionElectronicaController::class, 'reenviarCorreo'])->middleware('throttle:10,1')->name('correo');
        });
        Route::middleware('can:facturas.ver')->group(function () {
            Route::get('comprobantes', [FacturacionElectronicaController::class, 'index'])->name('index');
            Route::get('comprobantes/{comprobante}', [FacturacionElectronicaController::class, 'show'])->name('show');
            Route::get('comprobantes/{comprobante}/xml/{documento}', [FacturacionElectronicaController::class, 'xml'])->whereIn('documento', ['firmado', 'respuesta'])->name('xml');
        });
    });

    Route::get('pagos', [PagoController::class, 'index'])->middleware('can:pagos.ver')->name('pagos.index');
    Route::get('reportes/ventas', [ReporteVentasController::class, 'index'])->middleware('can:reportes.ver')->name('reportes.ventas');
    Route::get('reportes/ventas/exportar', [ReporteVentasController::class, 'exportar'])->middleware(['can:reportes.ver', 'throttle:10,1'])->name('reportes.ventas.exportar');
    Route::get('auditoria', [AuditoriaController::class, 'index'])->middleware('can:auditoria.ver')->name('auditoria.index');
    Route::get('alertas', [AlertaStockController::class, 'index'])->middleware('can:alertas.ver')->name('alertas.index');
    Route::patch('alertas/{alerta}/atender', [AlertaStockController::class, 'atender'])->middleware('can:alertas.atender')->name('alertas.atender');

    Route::get('respaldos', [RespaldoController::class, 'index'])->middleware('can:respaldos.ver')->name('respaldos.index');
    Route::post('respaldos', [RespaldoController::class, 'store'])->middleware(['can:respaldos.generar', 'throttle:3,1'])->name('respaldos.store');
    Route::post('respaldos/{respaldo}/verificar', [RespaldoController::class, 'verificar'])->middleware(['can:respaldos.generar', 'throttle:10,1'])->name('respaldos.verificar');
    Route::get('respaldos/restaurar', [RespaldoController::class, 'confirmarRestauracion'])->middleware('can:respaldos.restaurar')->name('respaldos.restaurar');
    Route::post('respaldos/restaurar', [RespaldoController::class, 'restaurar'])->middleware(['can:respaldos.restaurar', 'throttle:3,1'])->name('respaldos.restaurar.ejecutar');
});

Route::middleware(['auth', 'can:mesero.usar', 'rol.sql:mesero'])->group(function () {
    Route::get('/mesero', [ControllerMesa::class, 'index'])->middleware('sin.conexion')->name('mesero.index');
    Route::get('/mesero/mesas/{id}/productos', [ControllerMesa::class, 'productosMesa'])->name('mesero.mesas.productos');
    Route::post('/mesero/guardar-pedido', [ControllerMesa::class, 'store'])->middleware('idempotente')->name('mesero.guardar');
    Route::post('/mesero/pedidos/{id}/agregar', [ControllerMesa::class, 'agregar'])->middleware('idempotente')->name('mesero.agregar');
    Route::patch('/mesero/pedidos/{id}/entregar', [ControllerMesa::class, 'entregar'])->middleware('idempotente')->name('mesero.entregar');
});

Route::middleware(['auth', 'can:cocina.usar', 'rol.sql:cocinero'])->group(function () {
    Route::get('/cocina', [ControllerCocina::class, 'index'])->middleware('sin.conexion')->name('cocina.index');
    Route::put('/cocina/actualizar-estado/{id}', [ControllerCocina::class, 'update'])->middleware('idempotente')->name('cocina.actualizar');
});

Route::middleware(['auth', 'can:caja.usar', 'rol.sql:cajero'])->group(function () {
    Route::get('/caja', [ControllerCaja::class, 'index'])->middleware('sin.conexion')->name('caja.index');
    Route::get('/caja/facturas', [ControllerCaja::class, 'facturas'])->name('caja.facturas');
    Route::post('/caja/cobrar/{id}', [ControllerCaja::class, 'cobrar'])->middleware('idempotente')->name('caja.cobrar');
    Route::get('/caja/ticket/{numero}', [ControllerCaja::class, 'ticket'])->name('caja.ticket');
    // Clientes desde el cobro: buscar, consultar la cédula en el padrón y registrar
    Route::get('/caja/clientes', [ClientesCajaController::class, 'buscar'])->middleware('throttle:60,1')->name('caja.clientes.buscar');
    Route::get('/caja/clientes/padron/{cedula}', [ClientesCajaController::class, 'padron'])->middleware('throttle:20,1')->name('caja.clientes.padron');
    Route::post('/caja/clientes', [ClientesCajaController::class, 'store'])->middleware('throttle:20,1')->name('caja.clientes.store');
    Route::post('/caja/turnos/abrir', [ControllerCaja::class, 'abrirTurno'])->name('caja.turno.abrir');
    Route::get('/caja/turnos/{id}/resumen', [ControllerCaja::class, 'resumenTurno'])->name('caja.turno.resumen');
    Route::post('/caja/turnos/{id}/cerrar', [ControllerCaja::class, 'cerrarTurno'])->name('caja.turno.cerrar');
});

// Comandera: el equipo con la impresora de la cocina o del bar imprime cada pedido nuevo
Route::middleware(['auth', 'can:comandera.usar', 'rol.sql:cocinero'])->group(function () {
    Route::get('/comandera', [ComanderaController::class, 'index'])->name('comandera.index');
    Route::post('/comandera/{id}/impresa', [ComanderaController::class, 'impresa'])->whereNumber('id')->middleware('throttle:120,1')->name('comandera.impresa');
});

// Venta rápida de mostrador (sodas, cafeterías y para llevar): vender y cobrar en un paso
Route::middleware(['auth', 'can:venta_rapida.usar', 'rol.sql:cajero'])->group(function () {
    Route::get('/venta-rapida', [VentaRapidaController::class, 'index'])->name('venta-rapida.index');
    Route::post('/venta-rapida', [VentaRapidaController::class, 'store'])->middleware('idempotente')->name('venta-rapida.store');
    Route::patch('/venta-rapida/{id}/entregar', [VentaRapidaController::class, 'entregar'])->whereNumber('id')->middleware('idempotente')->name('venta-rapida.entregar');
});

/*
| Consola de la plataforma multiempresa (desarrollador): todas las empresas, sus planes y su personal.
| Guard propio («plataforma»), separado de los empleados de los restaurantes. Cuentas con:
|   php artisan plataforma:operador correo@dominio.com --nombre="Nombre"
*/
Route::prefix('plataforma')->name('plataforma.')->middleware(\App\Http\Middleware\SoloMultiempresa::class)->group(function () {
    $acceso = \App\Http\Controllers\Plataforma\AccesoController::class;
    $empresas = \App\Http\Controllers\Plataforma\EmpresasController::class;
    $personal = \App\Http\Controllers\Plataforma\PersonalController::class;

    // Acceso: contraseña y, después, el código de verificación en dos pasos
    Route::middleware('guest:plataforma')->group(function () use ($acceso) {
        Route::get('/acceso', [$acceso, 'create'])->name('acceso');
        Route::post('/acceso', [$acceso, 'store'])->middleware('throttle:consola-acceso')->name('acceso.store');
        Route::get('/acceso/codigo', [$acceso, 'desafio'])->name('dos-pasos.desafio');
        Route::post('/acceso/codigo', [$acceso, 'verificar'])->middleware('throttle:consola-acceso')->name('dos-pasos.verificar');
    });

    // Todo lo demás: operador con sesión, activo, sin inactividad larga y con el segundo paso hecho
    Route::middleware(['auth:plataforma', \App\Http\Middleware\VerificarOperador::class, 'throttle:consola'])->group(function () use ($acceso, $empresas, $personal) {
        Route::post('/salir', [$acceso, 'destroy'])->name('salir');
        Route::get('/seguridad/dos-pasos', [$acceso, 'configurar'])->name('dos-pasos.configurar');
        Route::post('/seguridad/dos-pasos', [$acceso, 'activar'])->middleware('throttle:consola-acceso')->name('dos-pasos.activar');

        Route::get('/', [\App\Http\Controllers\Plataforma\PanelController::class, 'index'])->name('inicio');
        Route::get('/buscar', [\App\Http\Controllers\Plataforma\PanelController::class, 'buscar'])->name('buscar');

        // Restaurantes
        Route::get('/restaurantes', [$empresas, 'index'])->name('empresas.index');
        Route::get('/restaurantes/exportar', [$empresas, 'exportar'])->middleware('throttle:consola-exportar')->name('empresas.exportar');
        Route::get('/restaurantes/nuevo', [$empresas, 'create'])->name('empresas.create');
        Route::post('/restaurantes', [$empresas, 'store'])->middleware('throttle:consola-cambios')->name('empresas.store');
        Route::get('/restaurantes/{empresa}', [$empresas, 'show'])->whereNumber('empresa')->name('empresas.show');
        Route::put('/restaurantes/{empresa}', [$empresas, 'update'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('empresas.update');
        Route::patch('/restaurantes/{empresa}/estado', [$empresas, 'estado'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('empresas.estado');
        Route::patch('/restaurantes/{empresa}/bloqueo', [$empresas, 'bloquear'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('empresas.bloquear');
        Route::delete('/restaurantes/{empresa}/bloqueo', [$empresas, 'desbloquear'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('empresas.desbloquear');
        Route::post('/restaurantes/{empresa}/sesiones/cerrar', [$empresas, 'cerrarSesiones'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('empresas.sesiones');
        Route::delete('/restaurantes/{empresa}', [$empresas, 'destroy'])->whereNumber('empresa')->middleware('throttle:consola-critica')->name('empresas.destroy');
        Route::post('/restaurantes/{empresa}/restaurar', [$empresas, 'restaurar'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('empresas.restaurar');

        // Cuentas del personal de cualquier restaurante
        Route::post('/restaurantes/{empresa}/usuarios', [$personal, 'store'])->whereNumber('empresa')->middleware('throttle:consola-cambios')->name('personal.store');
        Route::get('/restaurantes/{empresa}/usuarios/{empleado}', [$personal, 'show'])->whereNumber(['empresa', 'empleado'])->name('personal.show');
        Route::put('/restaurantes/{empresa}/usuarios/{empleado}', [$personal, 'update'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.update');
        Route::patch('/restaurantes/{empresa}/usuarios/{empleado}/activo', [$personal, 'activo'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.activo');
        Route::patch('/restaurantes/{empresa}/usuarios/{empleado}/bloqueo', [$personal, 'bloquear'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.bloquear');
        Route::delete('/restaurantes/{empresa}/usuarios/{empleado}/bloqueo', [$personal, 'desbloquear'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.desbloquear');
        Route::post('/restaurantes/{empresa}/usuarios/{empleado}/sesion/cerrar', [$personal, 'cerrarSesion'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.sesion');
        Route::put('/restaurantes/{empresa}/usuarios/{empleado}/contrasena', [$personal, 'contrasena'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.contrasena');
        Route::post('/restaurantes/{empresa}/usuarios/{empleado}/enlace', [$personal, 'enlace'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.enlace');
        Route::delete('/restaurantes/{empresa}/usuarios/{empleado}', [$personal, 'destroy'])->whereNumber(['empresa', 'empleado'])->middleware('throttle:consola-cambios')->name('personal.destroy');

        Route::get('/usuarios', [\App\Http\Controllers\Plataforma\UsuariosController::class, 'index'])->name('usuarios');
        Route::get('/usuarios/exportar', [\App\Http\Controllers\Plataforma\UsuariosController::class, 'exportar'])->middleware('throttle:consola-exportar')->name('usuarios.exportar');

        Route::get('/sesiones', [\App\Http\Controllers\Plataforma\SesionesController::class, 'index'])->name('sesiones');
        Route::delete('/sesiones/{empresa}/{sesion}', [\App\Http\Controllers\Plataforma\SesionesController::class, 'destroy'])->whereNumber(['empresa', 'sesion'])->middleware('throttle:consola-cambios')->name('sesiones.destroy');

        Route::get('/planes', [\App\Http\Controllers\Plataforma\PlanesController::class, 'index'])->name('planes');
        Route::get('/planes/nuevo', [\App\Http\Controllers\Plataforma\PlanesController::class, 'crear'])->name('planes.crear');
        Route::post('/planes', [\App\Http\Controllers\Plataforma\PlanesController::class, 'guardarNuevo'])->middleware('throttle:consola-cambios')->name('planes.guardar');
        Route::get('/planes/{plan}/editar', [\App\Http\Controllers\Plataforma\PlanesController::class, 'editar'])->where('plan', '[a-z][a-z0-9_]*')->name('planes.editar');
        Route::put('/planes/{plan}', [\App\Http\Controllers\Plataforma\PlanesController::class, 'actualizar'])->where('plan', '[a-z][a-z0-9_]*')->middleware('throttle:consola-cambios')->name('planes.actualizar');
        Route::delete('/planes/{plan}', [\App\Http\Controllers\Plataforma\PlanesController::class, 'restablecer'])->where('plan', '[a-z][a-z0-9_]*')->middleware('throttle:consola-cambios')->name('planes.restablecer');
        Route::get('/contrataciones', [$empresas, 'contrataciones'])->name('contrataciones');

        Route::get('/auditoria', [\App\Http\Controllers\Plataforma\AuditoriaController::class, 'index'])->name('auditoria');
        Route::get('/auditoria/exportar', [\App\Http\Controllers\Plataforma\AuditoriaController::class, 'exportar'])->middleware('throttle:consola-exportar')->name('auditoria.exportar');

        Route::get('/operadores', [\App\Http\Controllers\Plataforma\OperadoresController::class, 'index'])->name('operadores');
        Route::patch('/operadores/{operador}/activo', [\App\Http\Controllers\Plataforma\OperadoresController::class, 'activo'])->whereNumber('operador')->middleware('throttle:consola-cambios')->name('operadores.activo');
    });
});

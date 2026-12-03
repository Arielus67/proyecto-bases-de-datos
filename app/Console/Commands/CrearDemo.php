<?php

namespace App\Console\Commands;

use App\Models\EmpresaCliente;
use App\Support\AprovisionadorEmpresa;
use App\Support\Inquilino;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Empresa de demostración para mostrar el sistema: plan Premium sin vencimiento, menú completo con
 * CABYS reales, inventario con recetas, mesas, personal con acceso por rol y un año de operación
 * (pedidos, cocina, facturas, pagos, turnos, clientes, alertas de stock y bitácora).
 *
 * Solo trabaja sobre una empresa APARTE y recién creada (sin productos ni pedidos): nunca toca la
 * base principal ni la de un cliente. Por eso puede ejecutarse en producción.
 *
 *   php artisan restaurante:demo --correo=demo@dominio.com
 *
 * No genera comprobantes electrónicos: serían documentos de Hacienda inventados. El módulo de
 * facturación electrónica queda listo para configurarse con credenciales de pruebas.
 */
class CrearDemo extends Command
{
    protected $signature = 'restaurante:demo
        {--correo= : Correo del administrador de la demo (también su usuario de ingreso)}
        {--nombre=Restaurante Demo : Nombre del restaurante de demostración}
        {--dias=365 : Días de historial}
        {--semilla=2026 : Semilla aleatoria (misma semilla, mismos datos)}
        {--force : No pedir confirmación}';

    protected $description = 'Crea una empresa de demostración con un año de operación (aparte de los clientes reales)';

    /** Códigos CABYS tomados del catálogo de Hacienda (api.hacienda.go.cr/fe/cabys), IVA 13 %. */
    private const CABYS_COMIDA = '6331000000000';      // Suministro de comida, servicio de restaurante con mesero

    private const CABYS_CAFE = '6340001000100';        // Café caliente, vendido en restaurantes

    private const CABYS_CHOCOLATE = '6340001000300';   // Chocolate caliente, vendido en restaurantes

    private const CABYS_NATURAL_AGUA = '6340002020200'; // Bebidas naturales preparadas en agua

    private const CABYS_NATURAL_LECHE = '6340002020300'; // Bebidas naturales preparadas en leche

    private const CABYS_AGUA = '6340002020100';        // Agua embotellada, vendida en restaurantes

    private const CABYS_FRIA = '6340002029900';        // Bebidas frías sin alcohol, n.c.p.

    private const CABYS_CERVEZA = '6340002010100';     // Cerveza nacional, vendida en restaurantes

    public function handle(): int
    {
        if (! Inquilino::habilitado()) {
            $this->error('La demo es una empresa aparte: active la plataforma multiempresa (php artisan empresas:preparar).');

            return self::FAILURE;
        }

        if (! filled(config('restaurante.respaldos.usuario'))) {
            $this->error('Configure DB_BACKUP_USERNAME y DB_BACKUP_PASSWORD (cuenta administradora de MySQL).');

            return self::FAILURE;
        }

        $correo = Str::lower(trim((string) $this->option('correo')));
        $nombre = trim((string) $this->option('nombre'));

        if (! filter_var($correo, FILTER_VALIDATE_EMAIL) || $nombre === '') {
            $this->error('Indique --correo con un correo válido y --nombre.');

            return self::FAILURE;
        }

        $dias = max(30, min(730, (int) $this->option('dias')));

        if (! $this->option('force') && ! $this->confirm("Se creará la empresa «{$nombre}» con {$dias} días de operación ficticia. ¿Continuar?", true)) {
            return self::FAILURE;
        }

        $this->info('Creando la empresa de demostración…');
        $empresa = AprovisionadorEmpresa::crearManual([
            'nombre' => $nombre,
            'plan' => 'premium',
            'periodo' => 'anual',
            'usuarios_extra' => 10,
            'vence_en' => null,
            'nombre_admin' => 'Administración',
            'apellido_admin' => 'Demo',
            'correo_admin' => $correo,
        ]);

        if (Inquilino::esPrincipal($empresa)) {
            $this->error('La empresa creada apunta a la base principal: se cancela.');

            return self::FAILURE;
        }

        $contrasena = Str::password(16, symbols: false);

        $resumen = Inquilino::conEmpresa($empresa, function () use ($empresa, $nombre, $correo, $contrasena, $dias) {
            $this->usarCuentaAdministradora();

            if (DB::table('PEDIDO')->exists() || DB::table('PRODUCTO')->exists()) {
                throw new \RuntimeException('La base de la empresa ya tiene productos o pedidos: la demo solo se crea sobre una base nueva.');
            }

            $hoy = CarbonImmutable::today();
            $inicio = $hoy->subDays($dias);

            $this->info('Cargando la empresa, el menú, el inventario, las mesas y el personal…');
            DB::transaction(function () use ($nombre, $correo, $contrasena, $inicio) {
                $this->empresa($nombre, $correo);
                $productos = $this->menu();
                $this->inventario($productos);
                $this->mesas();
                $this->personal($correo, $contrasena, $inicio);
            });

            $this->info('Generando el historial de operación…');
            $codigo = Artisan::call('restaurante:historial', [
                '--dias' => $dias,
                '--semilla' => (int) $this->option('semilla'),
                '--force' => true,
                '--demo' => true,
            ]);
            $this->output->write(Artisan::output());

            if ($codigo !== self::SUCCESS) {
                throw new \RuntimeException('No se pudo generar el historial.');
            }

            $this->usarCuentaAdministradora();
            $this->info('Agregando alertas de stock y bitácora…');
            $alertas = $this->alertasStock($inicio, $hoy);
            $eventos = $this->bitacora();

            Inquilino::sincronizarCuentas();

            // Respaldo real de la demo: queda en Respaldos y verificado
            if (Artisan::call('restaurante:respaldar') !== self::SUCCESS) {
                $this->warn('El respaldo de la demo no se pudo hacer: ' . trim(Artisan::output()));
            }

            return [
                'pedidos' => DB::table('PEDIDO')->count(),
                'facturas' => DB::table('FACTURA')->count(),
                'clientes' => DB::table('CLIENTE')->count(),
                'turnos' => DB::table('TURNO_CAJA')->count(),
                'productos' => DB::table('PRODUCTO')->count(),
                'alertas' => $alertas,
                'eventos' => $eventos,
            ];
        });

        $empresa->update(['configurada' => true]);

        $this->newLine();
        $this->info("Demo lista: «{$nombre}» (empresa {$empresa->id_empresa}, base {$empresa->base_datos}).");
        $this->line(sprintf(
            '  %s pedidos, %s facturas, %s clientes, %s turnos de caja, %s productos, %s alertas de stock, %s eventos de bitácora.',
            ...array_map(fn ($n) => number_format($n, 0, ',', ' '), array_values($resumen))
        ));
        $this->newLine();
        $this->warn('Accesos de la demo (la contraseña se muestra UNA sola vez):');
        foreach ($this->cuentasDemo($correo) as [$rol, $cuenta]) {
            $this->line(sprintf('  %-14s %s', $rol, $cuenta));
        }
        $this->line('  Contraseña:    ' . $contrasena);

        return self::SUCCESS;
    }

    /** Las inserciones directas (facturas, pagos, auditoría) necesitan la cuenta administradora. */
    private function usarCuentaAdministradora(): void
    {
        $conexion = (string) config('database.default');
        config([
            "database.connections.{$conexion}.username" => config('restaurante.respaldos.usuario'),
            "database.connections.{$conexion}.password" => (string) config('restaurante.respaldos.contrasena', ''),
        ]);
        DB::purge($conexion);
    }

    /** Correos de acceso por rol a partir del correo del administrador (demo+mesero@…). */
    private function cuentasDemo(string $correo): array
    {
        [$usuario, $dominio] = explode('@', $correo, 2);

        return [
            ['Administrador', $correo],
            ['Mesero', "{$usuario}+mesero@{$dominio}"],
            ['Cocina', "{$usuario}+cocina@{$dominio}"],
            ['Caja', "{$usuario}+caja@{$dominio}"],
        ];
    }

    private function empresa(string $nombre, string $correo): void
    {
        DB::table('EMPRESA')->where('id_empresa', 1)->update([
            'nombre_comercial' => Str::limit($nombre, 100, ''),
            'razon_social' => Str::limit($nombre . ' (demostración)', 150, ''),
            'correo' => $correo,
            'pais' => 'CR',
            'provincia' => 'San José',
            'canton' => 'San José',
            'distrito' => 'Carmen',
            'direccion' => 'Datos de demostración',
            'moneda' => 'CRC',
            'tasa_iva' => 13,
            'tasa_servicio' => 10,
            'mensaje_ticket' => '¡Gracias por su visita! Ticket de demostración.',
            // El año de bitácora no se depura mientras dure la demo
            'dias_retencion_bitacora' => 730,
            'fecha_actualizacion' => now(),
        ]);
    }

    /** @return array<string, int> nombre del producto => id */
    private function menu(): array
    {
        $categoria = fn (string $nombre, string $descripcion) => (int) (DB::table('CATEGORIA')->where('nombre_categoria', $nombre)->value('id_categoria')
            ?? DB::table('CATEGORIA')->insertGetId(['nombre_categoria' => $nombre, 'descripcion' => $descripcion]));
        $estacion = fn (string $nombre) => (int) (DB::table('ESTACION')->where('nombre_estacion', $nombre)->value('id_estacion')
            ?? DB::table('ESTACION')->insertGetId(['nombre_estacion' => $nombre]));

        $fuertes = $categoria('Platos fuertes', 'Platos principales de la casa');
        $entradas = $categoria('Entradas', 'Para compartir');
        $desayunos = $categoria('Desayunos', 'Hasta las 11 de la mañana');
        $bebidas = $categoria('Bebidas', 'Naturales y calientes');
        $cervezas = $categoria('Cervezas', 'Nacionales, bien frías');
        $postres = $categoria('Postres', 'Dulces de la casa');

        $caliente = $estacion('Cocina caliente');
        $barra = $estacion('Bebidas');
        $reposteria = $estacion('Repostería');

        $foto = fn (string $archivo) => 'img/productos/predeterminadas/' . $archivo . '.svg';

        // [nombre, descripción, precio, categoría, estación, CABYS, foto]
        $lista = [
            ['Casado con pollo', 'Arroz, frijoles, ensalada, plátano maduro y pollo en salsa', 4500, $fuertes, $caliente, self::CABYS_COMIDA, $foto('casado-con-pollo')],
            ['Casado con bistec', 'Arroz, frijoles, ensalada, plátano maduro y bistec encebollado', 5200, $fuertes, $caliente, self::CABYS_COMIDA, $foto('casado-con-bistec')],
            ['Casado con pescado', 'Arroz, frijoles, ensalada, plátano y filete de pescado', 5400, $fuertes, $caliente, self::CABYS_COMIDA, null],
            ['Casado vegetariano', 'Arroz, frijoles, picadillo del día, ensalada y huevo', 4200, $fuertes, $caliente, self::CABYS_COMIDA, null],
            ['Arroz con pollo', 'Arroz amarillo con pollo, papas tostadas y ensalada', 4200, $fuertes, $caliente, self::CABYS_COMIDA, $foto('arroz-con-pollo')],
            ['Arroz con camarones', 'Arroz salteado con camarones y vegetales', 6500, $fuertes, $caliente, self::CABYS_COMIDA, null],
            ['Olla de carne', 'Sopa tradicional con carne de res y verduras', 4800, $fuertes, $caliente, self::CABYS_COMIDA, null],
            ['Chifrijo', 'Arroz, frijoles, chicharrón, pico de gallo y tortillas', 4300, $fuertes, $caliente, self::CABYS_COMIDA, null],
            ['Lomito a la plancha', 'Lomito de res con puré de papa y vegetales', 8900, $fuertes, $caliente, self::CABYS_COMIDA, null],
            ['Patacones', 'Patacones con frijoles molidos y pico de gallo', 2800, $entradas, $caliente, self::CABYS_COMIDA, $foto('patacones')],
            ['Ceviche de pescado', 'Pescado curtido en limón con culantro y galletas', 3800, $entradas, $caliente, self::CABYS_COMIDA, null],
            ['Nachos de la casa', 'Totopos con frijoles, queso, carne y pico de gallo', 4200, $entradas, $caliente, self::CABYS_COMIDA, null],
            ['Gallo pinto con huevo', 'Gallo pinto, huevo frito, plátano y natilla', 3200, $desayunos, $caliente, self::CABYS_COMIDA, $foto('gallo-pinto-con-huevo')],
            ['Desayuno típico', 'Gallo pinto, huevos, queso frito, plátano y tortilla', 3900, $desayunos, $caliente, self::CABYS_COMIDA, null],
            ['Pancakes con frutas', 'Tres pancakes con frutas de temporada y miel', 3400, $desayunos, $caliente, self::CABYS_COMIDA, null],
            ['Refresco natural', 'Fruta de temporada en agua', 1500, $bebidas, $barra, self::CABYS_NATURAL_AGUA, $foto('refresco-natural')],
            ['Batido en leche', 'Fresa, mora o banano', 2000, $bebidas, $barra, self::CABYS_NATURAL_LECHE, null],
            ['Café chorreado', 'Café de la casa', 1200, $bebidas, $barra, self::CABYS_CAFE, $foto('cafe-chorreado')],
            ['Capuchino', 'Espresso con leche espumada', 1800, $bebidas, $barra, self::CABYS_CAFE, null],
            ['Chocolate caliente', 'Chocolate en leche', 1600, $bebidas, $barra, self::CABYS_CHOCOLATE, null],
            ['Agua embotellada', 'Botella de 600 ml', 1000, $bebidas, $barra, self::CABYS_AGUA, null],
            ['Gaseosa', 'Lata de 355 ml', 1200, $bebidas, $barra, self::CABYS_FRIA, null],
            ['Cerveza nacional', 'Botella de 350 ml', 1800, $cervezas, $barra, self::CABYS_CERVEZA, null],
            ['Tres leches', 'Queque tres leches de la casa', 2500, $postres, $reposteria, self::CABYS_COMIDA, $foto('tres-leches')],
            ['Arroz con leche', 'Con canela y pasas', 1800, $postres, $reposteria, self::CABYS_COMIDA, null],
            ['Flan de coco', 'Flan casero con caramelo', 2200, $postres, $reposteria, self::CABYS_COMIDA, null],
        ];

        $ids = [];
        foreach ($lista as [$nombre, $descripcion, $precio, $idCategoria, $idEstacion, $cabys, $imagen]) {
            $ids[$nombre] = (int) DB::table('PRODUCTO')->insertGetId([
                'nombre_producto' => $nombre,
                'descripcion' => $descripcion,
                'precio' => $precio,
                'id_categoria' => $idCategoria,
                'id_estacion' => $idEstacion,
                'activo' => 1,
                'foto' => $imagen,
                'cabys' => $cabys,
            ]);
        }

        return $ids;
    }

    /** Insumos con stock holgado y las recetas de cada producto. */
    private function inventario(array $productos): void
    {
        // [nombre, unidad, stock actual, stock mínimo, costo unitario]
        $insumos = [
            ['Arroz', 'kg', 48, 10, 900], ['Frijoles', 'kg', 30, 6, 1400], ['Pollo', 'kg', 26, 6, 3200],
            ['Carne de res', 'kg', 22, 5, 5500], ['Lomito de res', 'kg', 9, 2, 9800], ['Filete de pescado', 'kg', 12, 3, 6200],
            ['Camarones', 'kg', 6, 1.5, 9500], ['Chicharrón', 'kg', 8, 2, 4800], ['Plátano maduro', 'unidad', 90, 20, 250],
            ['Plátano verde', 'unidad', 60, 15, 220], ['Huevo', 'unidad', 180, 36, 120], ['Queso fresco', 'kg', 7, 2, 4200],
            ['Natilla', 'kg', 5, 1, 2600], ['Tortillas', 'unidad', 200, 40, 90], ['Papa', 'kg', 25, 5, 1100],
            ['Verduras surtidas', 'kg', 30, 6, 1300], ['Limón', 'kg', 10, 2, 1200], ['Harina', 'kg', 15, 3, 850],
            ['Café molido', 'kg', 8, 1.5, 6000], ['Leche', 'L', 40, 10, 900], ['Fruta natural', 'kg', 25, 5, 1500],
            ['Azúcar', 'kg', 20, 4, 800], ['Chocolate en polvo', 'kg', 4, 1, 5200], ['Coco rallado', 'kg', 4, 1, 3800],
            ['Agua embotellada', 'unidad', 96, 24, 450], ['Gaseosa en lata', 'unidad', 120, 24, 520], ['Cerveza nacional', 'unidad', 144, 36, 900],
        ];

        $id = [];
        foreach ($insumos as [$nombre, $unidad, $stock, $minimo, $costo]) {
            $id[$nombre] = (int) DB::table('INSUMO')->insertGetId([
                'nombre_insumo' => $nombre, 'unidad_medida' => $unidad, 'stock_actual' => $stock,
                'stock_minimo' => $minimo, 'costo_unitario' => $costo,
            ]);
        }

        // Producto => [insumo => cantidad por porción]
        $recetas = [
            'Casado con pollo' => ['Arroz' => 0.20, 'Frijoles' => 0.15, 'Plátano maduro' => 1, 'Pollo' => 0.25, 'Verduras surtidas' => 0.08],
            'Casado con bistec' => ['Arroz' => 0.20, 'Frijoles' => 0.15, 'Plátano maduro' => 1, 'Carne de res' => 0.25, 'Verduras surtidas' => 0.08],
            'Casado con pescado' => ['Arroz' => 0.20, 'Frijoles' => 0.15, 'Plátano maduro' => 1, 'Filete de pescado' => 0.22, 'Verduras surtidas' => 0.08],
            'Casado vegetariano' => ['Arroz' => 0.20, 'Frijoles' => 0.15, 'Verduras surtidas' => 0.20, 'Huevo' => 1],
            'Arroz con pollo' => ['Arroz' => 0.25, 'Pollo' => 0.20, 'Papa' => 0.10, 'Verduras surtidas' => 0.05],
            'Arroz con camarones' => ['Arroz' => 0.25, 'Camarones' => 0.15, 'Verduras surtidas' => 0.08],
            'Olla de carne' => ['Carne de res' => 0.25, 'Verduras surtidas' => 0.30, 'Papa' => 0.15],
            'Chifrijo' => ['Arroz' => 0.15, 'Frijoles' => 0.15, 'Chicharrón' => 0.15, 'Verduras surtidas' => 0.05, 'Tortillas' => 2],
            'Lomito a la plancha' => ['Lomito de res' => 0.25, 'Papa' => 0.20, 'Verduras surtidas' => 0.10],
            'Patacones' => ['Plátano verde' => 2, 'Frijoles' => 0.10, 'Verduras surtidas' => 0.05],
            'Ceviche de pescado' => ['Filete de pescado' => 0.15, 'Limón' => 0.10, 'Verduras surtidas' => 0.05],
            'Nachos de la casa' => ['Tortillas' => 4, 'Frijoles' => 0.10, 'Queso fresco' => 0.08, 'Carne de res' => 0.10],
            'Gallo pinto con huevo' => ['Arroz' => 0.15, 'Frijoles' => 0.10, 'Huevo' => 1, 'Plátano maduro' => 1, 'Natilla' => 0.03],
            'Desayuno típico' => ['Arroz' => 0.15, 'Frijoles' => 0.10, 'Huevo' => 2, 'Queso fresco' => 0.08, 'Plátano maduro' => 1, 'Tortillas' => 2],
            'Pancakes con frutas' => ['Harina' => 0.15, 'Huevo' => 1, 'Leche' => 0.15, 'Fruta natural' => 0.10, 'Azúcar' => 0.02],
            'Refresco natural' => ['Fruta natural' => 0.20, 'Azúcar' => 0.03],
            'Batido en leche' => ['Fruta natural' => 0.20, 'Leche' => 0.25, 'Azúcar' => 0.03],
            'Café chorreado' => ['Café molido' => 0.02, 'Azúcar' => 0.01],
            'Capuchino' => ['Café molido' => 0.02, 'Leche' => 0.15],
            'Chocolate caliente' => ['Chocolate en polvo' => 0.03, 'Leche' => 0.25],
            'Agua embotellada' => ['Agua embotellada' => 1],
            'Gaseosa' => ['Gaseosa en lata' => 1],
            'Cerveza nacional' => ['Cerveza nacional' => 1],
            'Tres leches' => ['Harina' => 0.06, 'Leche' => 0.15, 'Huevo' => 1, 'Azúcar' => 0.05],
            'Arroz con leche' => ['Arroz' => 0.06, 'Leche' => 0.20, 'Azúcar' => 0.04],
            'Flan de coco' => ['Leche' => 0.15, 'Huevo' => 1, 'Coco rallado' => 0.04, 'Azúcar' => 0.04],
        ];

        $filas = [];
        foreach ($recetas as $producto => $ingredientes) {
            foreach ($ingredientes as $insumo => $cantidad) {
                $filas[] = ['id_producto' => $productos[$producto], 'id_insumo' => $id[$insumo], 'cantidad' => $cantidad];
            }
        }
        DB::table('RECETA')->insert($filas);
    }

    private function mesas(): void
    {
        $filas = [];
        foreach ([[1, 2, 'Salón'], [2, 4, 'Salón'], [3, 4, 'Salón'], [4, 4, 'Salón'], [5, 6, 'Salón'], [6, 8, 'Salón'],
            [7, 2, 'Terraza'], [8, 4, 'Terraza'], [9, 4, 'Terraza'], [10, 6, 'Terraza'],
            [11, 2, 'Barra'], [12, 2, 'Barra'], [13, 2, 'Barra'], [14, 4, 'Barra']] as [$numero, $capacidad, $zona]) {
            $filas[] = ['numero_mesa' => $numero, 'capacidad' => $capacidad, 'zona' => $zona, 'estado' => 'DISPONIBLE'];
        }
        DB::table('MESA')->insert($filas);
    }

    /** Administrador (ya creado al dar de alta la empresa) y una cuenta por rol, todas con la misma contraseña. */
    private function personal(string $correo, string $contrasena, CarbonImmutable $inicio): void
    {
        $hash = Hash::make($contrasena);
        $roles = DB::table('ROL')->pluck('id_rol', 'nombre_rol');
        [, $mesero, $cocina, $caja] = $this->cuentasDemo($correo);

        DB::table('EMPLEADO')->where('correo', $correo)->update(['contrasena_hash' => $hash, 'fecha_ingreso' => $inicio->subDays(60)]);

        $nuevo = fn (string $rol, string $nombre, string $apellido, string $cuenta) => (int) DB::table('EMPLEADO')->insertGetId([
            'nombre' => $nombre, 'apellido' => $apellido, 'correo' => $cuenta, 'contrasena_hash' => $hash,
            'id_rol' => $roles[$rol], 'fecha_ingreso' => $inicio->subDays(45), 'activo' => 1,
        ]);

        DB::table('MESERO')->insert(['id_empleado' => $nuevo('Mesero', 'Sofía', 'Mesero Demo', $mesero[1]), 'zona_asignada' => 'Salón']);
        DB::table('COCINERO')->insert([
            'id_empleado' => $nuevo('Cocinero', 'Esteban', 'Cocina Demo', $cocina[1]),
            'id_estacion' => DB::table('ESTACION')->where('nombre_estacion', 'Cocina caliente')->value('id_estacion'),
            'especialidad' => 'Cocina típica',
        ]);
        DB::table('CAJERO')->insert(['id_empleado' => $nuevo('Cajero', 'Laura', 'Caja Demo', $caja[1]), 'codigo_caja' => 'CAJA-01']);
    }

    /**
     * Alertas de stock: atendidas a lo largo del año y tres pendientes hoy. Las pendientes las crea el
     * trigger de INSUMO al bajar el stock por debajo del mínimo, igual que en la operación real.
     */
    private function alertasStock(CarbonImmutable $inicio, CarbonImmutable $hoy): int
    {
        $insumos = DB::table('INSUMO')->orderBy('id_insumo')->get(['id_insumo', 'stock_minimo'])->all();
        $filas = [];

        for ($fecha = $inicio->addDays(9); $fecha->lt($hoy->subDays(3)); $fecha = $fecha->addDays(mt_rand(9, 17))) {
            $insumo = $insumos[mt_rand(0, count($insumos) - 1)];
            $filas[] = [
                'id_insumo' => $insumo->id_insumo,
                'stock_actual' => round((float) $insumo->stock_minimo * mt_rand(40, 95) / 100, 2),
                'stock_minimo' => $insumo->stock_minimo,
                'fecha_hora' => $fecha->setTime(mt_rand(15, 21), mt_rand(0, 59)),
                'atendida' => 1,
            ];
        }
        DB::table('ALERTA_STOCK')->insert($filas);

        foreach (['Camarones' => 0.8, 'Natilla' => 0.6, 'Chocolate en polvo' => 0.7] as $nombre => $factor) {
            DB::table('INSUMO')->where('nombre_insumo', $nombre)->update(['stock_actual' => DB::raw('ROUND(stock_minimo * ' . $factor . ', 2)')]);
        }

        return DB::table('ALERTA_STOCK')->count();
    }

    /** Bitácora coherente con el historial: turnos, anulaciones y clientes registrados, con su fecha real. */
    private function bitacora(): int
    {
        $admin = (int) DB::table('EMPLEADO')->where('id_rol', 1)->orderBy('id_empleado')->value('id_empleado');

        $consultas = [
            "INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado, fecha_hora)
             SELECT 'TURNO_ABIERTO', CONCAT('Turno #', t.id_turno, ' abierto con ₡', FORMAT(t.monto_inicial, 2)), t.id_empleado, t.fecha_apertura FROM TURNO_CAJA t",
            "INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado, fecha_hora)
             SELECT 'TURNO_CERRADO', CONCAT('Turno #', t.id_turno, ' cerrado con ₡', FORMAT(t.monto_final, 2), ' en caja'), t.id_empleado, t.fecha_cierre FROM TURNO_CAJA t WHERE t.fecha_cierre IS NOT NULL",
            "INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado, fecha_hora)
             SELECT 'PEDIDO_ANULADO', LEFT(CONCAT('Pedido #', p.id_pedido, ' anulado. Motivo: ', p.motivo_anulacion), 500), p.anulado_por, DATE_ADD(p.fecha_hora, INTERVAL 3 MINUTE) FROM PEDIDO p WHERE p.estado = 'ANULADO'",
            "INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado, fecha_hora)
             SELECT 'FACTURA_ANULADA', LEFT(CONCAT('Factura ', f.numero_factura, ' anulada. Motivo: ', f.motivo_anulacion), 500), f.anulada_por, f.fecha_anulacion FROM FACTURA f WHERE f.estado = 'ANULADA'",
            "INSERT INTO BITACORA_EVENTO (evento, detalles, id_empleado, fecha_hora)
             SELECT 'CLIENTE_CREADO', CONCAT('Cliente #', c.id_cliente, ' registrado desde la caja'), {$admin}, c.fecha_consentimiento FROM CLIENTE c WHERE c.fecha_consentimiento IS NOT NULL",
        ];

        foreach ($consultas as $sql) {
            DB::statement($sql);
        }

        return DB::table('BITACORA_EVENTO')->count();
    }
}

<?php

namespace App\Console\Commands;

use App\Support\RespaldoMysql;
use App\Support\Sp;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Pruebas reales sobre una COPIA de RestauranteDB en MySQL (nunca sobre la base principal):
 *
 *   php artisan restaurante:pruebas-mysql
 *   php artisan restaurante:pruebas-mysql --solo=concurrencia,fallos
 *
 * Fases: preparar (copia la base con mysqldump), respaldos, concurrencia (procesos PHP en
 * paralelo contra los mismos datos), aislamiento (REPEATABLE READ frente a READ COMMITTED),
 * estres (pedidos y cobros simultáneos durante N segundos) y fallos (errores que deben
 * revertir todo). Al final escribe un informe en storage/app/pruebas/.
 */
class PruebasMysql extends Command
{
    protected $signature = 'restaurante:pruebas-mysql
        {--base=RestauranteDB_Pruebas : Base de datos de pruebas (nunca la principal)}
        {--usuarios=5,10,25 : Niveles de usuarios simultáneos para la prueba de estrés}
        {--segundos=10 : Duración de cada nivel de estrés}
        {--solo= : Fases separadas por coma: preparar,respaldos,concurrencia,aislamiento,estres,fallos,montos}
        {--trabajador= : Uso interno}
        {--datos= : Uso interno}';

    protected $description = 'Pruebas de concurrencia, aislamiento, estrés, respaldos y fallos sobre una COPIA de la base en MySQL';

    private const PRUEBAS = 'mysql_pruebas';

    private array $resultados = [];

    private array $estres = [];

    private string $base;

    private string $principal;

    public function handle(): int
    {
        $this->base = (string) $this->option('base');
        $this->principal = (string) config('database.connections.mysql.database');

        if (! preg_match('/^[A-Za-z0-9_]+$/', $this->base) || strcasecmp($this->base, $this->principal) === 0) {
            $this->error('La base de pruebas debe tener un nombre distinto de la base principal (' . $this->principal . ').');

            return self::FAILURE;
        }

        if (config('database.connections.mysql.driver') !== 'mysql') {
            $this->error('Este comando necesita MySQL.');

            return self::FAILURE;
        }

        // Crear y borrar la base de pruebas requiere la cuenta administradora (DB_BACKUP_USERNAME)
        if (filled(config('restaurante.respaldos.usuario'))) {
            config([
                'database.connections.mysql.username' => config('restaurante.respaldos.usuario'),
                'database.connections.mysql.password' => (string) config('restaurante.respaldos.contrasena', ''),
            ]);
            DB::purge('mysql');
        }

        config(['database.connections.' . self::PRUEBAS => array_merge(config('database.connections.mysql'), ['database' => $this->base])]);

        if ($this->option('trabajador')) {
            return $this->trabajar((string) $this->option('trabajador'), json_decode(base64_decode((string) $this->option('datos')), true) ?: []);
        }

        $fases = array_filter(explode(',', (string) ($this->option('solo') ?: 'preparar,respaldos,concurrencia,aislamiento,estres,fallos,montos')));
        $inicio = microtime(true);

        foreach ($fases as $fase) {
            $this->newLine();
            $this->info('== ' . mb_strtoupper($fase) . ' ==');

            try {
                match ($fase) {
                    'preparar' => $this->preparar(),
                    'respaldos' => $this->probarRespaldos(),
                    'concurrencia' => $this->probarConcurrencia(),
                    'aislamiento' => $this->probarAislamiento(),
                    'estres' => $this->probarEstres(),
                    'fallos' => $this->probarFallos(),
                    'montos' => $this->probarMontos(),
                    default => $this->warn('Fase desconocida: ' . $fase),
                };
            } catch (\Throwable $e) {
                $this->anotar($fase, 'La fase terminó sin errores inesperados', 'Sin excepción', $this->mensaje($e), false);
            }
        }

        $ruta = $this->escribirInforme(microtime(true) - $inicio);
        $aprobadas = count(array_filter($this->resultados, fn ($r) => $r['ok'] === true));

        $this->newLine();
        $this->info("Pruebas aprobadas: {$aprobadas} de " . count($this->resultados));
        $this->info('Informe: ' . $ruta);

        return $aprobadas === count($this->resultados) ? self::SUCCESS : self::FAILURE;
    }

    // ------------------------------------------------------------------ preparar

    /** Copia la base principal (estructura, datos y programación) en la base de pruebas. */
    private function preparar(): void
    {
        $carpeta = storage_path('app/pruebas');
        $copia = RespaldoMysql::generar($carpeta);

        DB::statement('DROP DATABASE IF EXISTS `' . $this->base . '`');
        DB::statement('CREATE DATABASE `' . $this->base . '` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_as_ci');

        $this->conBase($this->base, fn () => RespaldoMysql::restaurar($copia['ruta']));
        @unlink($copia['ruta']);
        DB::purge(self::PRUEBAS);

        $this->sembrarDatosDePrueba();

        $tablas = (int) $this->valor("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = '{$this->base}'");
        $rutinas = (int) $this->valor("SELECT COUNT(*) FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA = '{$this->base}'");

        $this->anotar('preparar', 'La copia tiene tablas, vistas y procedimientos', '> 0', "{$tablas} tablas/vistas, {$rutinas} rutinas", $tablas > 0 && $rutinas > 0);
    }

    /** Stock alto, mesas libres y un turno de caja abierto para poder cobrar. */
    private function sembrarDatosDePrueba(): void
    {
        $bd = DB::connection(self::PRUEBAS);
        $bd->table('INSUMO')->update(['stock_actual' => 100000]);

        for ($numero = 100; $numero < 160; $numero++) {
            if (! $bd->table('MESA')->where('numero_mesa', $numero)->exists()) {
                $bd->table('MESA')->insert(['numero_mesa' => $numero, 'capacidad' => 4, 'zona' => 'Pruebas', 'estado' => 'DISPONIBLE']);
            }
        }

        $c = $this->contexto();

        if (! $bd->table('TURNO_CAJA')->where('id_empleado', $c['cajero'])->whereNull('fecha_cierre')->exists()) {
            $this->enPruebas(fn () => Sp::insertar('sp_turno_caja_insertar', ['id_empleado' => $c['cajero'], 'monto_inicial' => 0], 'id_turno'));
        }
    }

    private function contexto(): array
    {
        $bd = DB::connection(self::PRUEBAS);

        return [
            'mesero' => (int) $bd->table('MESERO as m')->join('EMPLEADO as e', 'e.id_empleado', '=', 'm.id_empleado')->where('e.activo', 1)->value('m.id_empleado'),
            'cajero' => (int) $bd->table('CAJERO as c')->join('EMPLEADO as e', 'e.id_empleado', '=', 'c.id_empleado')->where('e.activo', 1)->value('c.id_empleado'),
            'admin' => (int) $bd->table('EMPLEADO')->where('id_rol', 1)->where('activo', 1)->value('id_empleado'),
            'producto' => (int) $bd->table('PRODUCTO')->where('activo', 1)->whereExists(fn ($q) => $q->from('RECETA')->whereColumn('RECETA.id_producto', 'PRODUCTO.id_producto'))->value('id_producto'),
            'mesas' => $bd->table('MESA')->where('zona', 'Pruebas')->orderBy('numero_mesa')->pluck('id_mesa')->map(fn ($id) => (int) $id)->all(),
        ];
    }

    /** Libera las mesas de prueba anulando los pedidos que quedaron abiertos. */
    private function liberarMesas(): void
    {
        $bd = DB::connection(self::PRUEBAS);
        $c = $this->contexto();

        $abiertos = $bd->table('PEDIDO')
            ->whereIn('id_mesa', $c['mesas'])
            ->whereIn('estado', ['ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO'])
            ->pluck('id_pedido');

        foreach ($abiertos as $id) {
            $this->enPruebas(fn () => Sp::ejecutar('sp_anular_pedido', ['id_pedido' => $id, 'id_empleado' => $c['admin'], 'motivo' => 'Limpieza de pruebas']));
        }
    }

    // ------------------------------------------------------------------ respaldos

    private function probarRespaldos(): void
    {
        $archivo = $this->conBase($this->base, fn () => RespaldoMysql::generar(storage_path('app/pruebas')));

        $this->anotar('respaldos', 'mysqldump genera un archivo completo', 'Termina con "-- Dump completed"', RespaldoMysql::verificar($archivo['ruta']) ?? 'Íntegro', RespaldoMysql::verificar($archivo['ruta']) === null);
        $this->anotar('respaldos', 'La huella SHA-256 coincide al verificar', 'Íntegro', RespaldoMysql::verificar($archivo['ruta'], $archivo['hash']) ?? 'Íntegro', RespaldoMysql::verificar($archivo['ruta'], $archivo['hash']) === null);

        $contenido = file_get_contents($archivo['ruta']);
        $incluye = str_contains($contenido, 'PROCEDURE `sp_registrar_pedido`') && str_contains($contenido, 'TRIGGER `trg_pedido_auditoria_insert`');
        $this->anotar('respaldos', 'El respaldo incluye procedimientos y triggers', 'Sí', $incluye ? 'Sí' : 'No', $incluye);
        // El nombre aparece dentro de fn_cifrar_cedula; lo que no debe viajar es la tabla ni la llave
        $conLlave = (bool) preg_match('/(CREATE TABLE|INSERT INTO) `LLAVE_CIFRADO`/i', $contenido);
        $this->anotar('respaldos', 'La llave de cifrado no viaja en el respaldo', 'Sin tabla ni datos de LLAVE_CIFRADO', $conLlave ? 'Aparece' : 'Sin tabla ni datos de LLAVE_CIFRADO', ! $conLlave);

        $antes = $this->conteos();
        DB::connection(self::PRUEBAS)->table('BITACORA_EVENTO')->insert(['evento' => 'PRUEBA', 'detalles' => 'Cambio posterior al respaldo']);
        $this->conBase($this->base, fn () => RespaldoMysql::restaurar($archivo['ruta']));
        DB::purge(self::PRUEBAS);
        $despues = $this->conteos();

        $this->anotar('respaldos', 'Restaurar devuelve los mismos conteos del respaldo', json_encode($antes), json_encode($despues), $antes === $despues);

        $danado = $archivo['ruta'] . '.danado.sql';
        file_put_contents($danado, substr($contenido, 0, (int) (strlen($contenido) / 2)));
        $this->anotar('respaldos', 'Un archivo truncado se detecta', 'Falla la verificación', RespaldoMysql::verificar($danado) ?? 'Pasó', RespaldoMysql::verificar($danado) !== null);

        @unlink($danado);
        @unlink($archivo['ruta']);
    }

    private function conteos(): array
    {
        $bd = DB::connection(self::PRUEBAS);

        return collect(['PEDIDO', 'DETALLE_PEDIDO', 'FACTURA', 'PAGO', 'BITACORA_EVENTO', 'AUDITORIA_PEDIDO'])
            ->mapWithKeys(fn ($t) => [$t => $bd->table($t)->count()])
            ->all();
    }

    // ------------------------------------------------------------------ concurrencia

    private function probarConcurrencia(): void
    {
        $this->liberarMesas();
        $c = $this->contexto();
        $mesa = $c['mesas'][0];

        // 1. Diez meseros abren pedido en la MISMA mesa a la vez: solo uno puede ganar
        $r = $this->enParalelo(10, 'pedido', fn ($i) => ['mesa' => $mesa, 'token' => 'conc-' . Str::uuid(), 'producto' => $c['producto'], 'mesero' => $c['mesero']]);
        $abiertos = DB::connection(self::PRUEBAS)->table('PEDIDO')->where('id_mesa', $mesa)->whereIn('estado', ['ABIERTO', 'EN_PREPARACION', 'LISTO', 'ENTREGADO'])->count();
        $this->anotar('concurrencia', '10 pedidos simultáneos en la misma mesa', '1 éxito, 9 rechazos, 1 pedido abierto', "{$r['ok']} éxitos, {$r['error']} rechazos, {$abiertos} abiertos", $r['ok'] === 1 && $abiertos === 1);

        // 2. El mismo token enviado 8 veces (doble clic): un solo pedido
        $token = 'idem-' . Str::uuid();
        $mesa2 = $c['mesas'][1];
        $this->enParalelo(8, 'pedido', fn ($i) => ['mesa' => $mesa2, 'token' => $token, 'producto' => $c['producto'], 'mesero' => $c['mesero']]);
        $conToken = DB::connection(self::PRUEBAS)->table('PEDIDO')->where('token_idempotencia', $token)->count();
        $this->anotar('concurrencia', 'Mismo token enviado 8 veces a la vez', '1 pedido', "{$conToken} pedido(s)", $conToken === 1);

        // 3. Cinco cajeros cobran el MISMO pedido a la vez: una sola factura
        $idPedido = (int) DB::connection(self::PRUEBAS)->table('PEDIDO')->where('id_mesa', $mesa)->whereIn('estado', ['ABIERTO'])->value('id_pedido');
        $r = $this->enParalelo(5, 'cobro', fn ($i) => ['pedido' => $idPedido, 'cajero' => $c['cajero']]);
        $facturas = DB::connection(self::PRUEBAS)->table('FACTURA')->where('id_pedido', $idPedido)->count();
        $this->anotar('concurrencia', '5 cobros simultáneos del mismo pedido', '1 factura', "{$r['ok']} éxitos, {$facturas} factura(s)", $r['ok'] === 1 && $facturas === 1);

        // 4. Stock justo para 5 pedidos y 12 meseros pidiendo a la vez: nunca queda negativo
        $insumo = (int) DB::connection(self::PRUEBAS)->table('RECETA')->where('id_producto', $c['producto'])->orderByDesc('cantidad')->value('id_insumo');
        $porUnidad = (float) DB::connection(self::PRUEBAS)->table('RECETA')->where('id_producto', $c['producto'])->where('id_insumo', $insumo)->value('cantidad');
        // Primero se liberan las mesas: anular pedidos devuelve stock al inventario
        $this->liberarMesas();
        DB::connection(self::PRUEBAS)->table('INSUMO')->where('id_insumo', $insumo)->update(['stock_actual' => round($porUnidad * 5, 2)]);

        $r = $this->enParalelo(12, 'pedido', fn ($i) => ['mesa' => $c['mesas'][10 + $i], 'token' => 'stock-' . Str::uuid(), 'producto' => $c['producto'], 'mesero' => $c['mesero']]);
        $stock = (float) DB::connection(self::PRUEBAS)->table('INSUMO')->where('id_insumo', $insumo)->value('stock_actual');
        $this->anotar('concurrencia', '12 pedidos simultáneos con stock para 5', '5 éxitos y stock >= 0', "{$r['ok']} éxitos, stock final {$stock}", $r['ok'] === 5 && $stock >= 0);

        DB::connection(self::PRUEBAS)->table('INSUMO')->update(['stock_actual' => 100000]);
        $this->liberarMesas();
    }

    /** Lanza N procesos PHP a la vez y cuenta cuántos terminaron bien. */
    private function enParalelo(int $cantidad, string $escenario, \Closure $datos): array
    {
        $procesos = [];

        for ($i = 0; $i < $cantidad; $i++) {
            $procesos[] = $this->lanzar($escenario, $datos($i));
        }

        $ok = 0;
        $error = 0;
        $salidas = [];

        foreach ($procesos as $proceso) {
            $proceso->wait();
            $salida = json_decode(trim($proceso->getOutput()), true) ?? ['ok' => false, 'error' => trim($proceso->getErrorOutput())];
            $salidas[] = $salida;
            ($salida['ok'] ?? false) ? $ok++ : $error++;
        }

        return ['ok' => $ok, 'error' => $error, 'salidas' => $salidas];
    }

    private function lanzar(string $escenario, array $datos): Process
    {
        $proceso = new Process([
            PHP_BINARY, base_path('artisan'), 'restaurante:pruebas-mysql',
            '--base=' . $this->base,
            '--trabajador=' . $escenario,
            '--datos=' . base64_encode(json_encode($datos)),
        ], base_path());
        $proceso->setTimeout(600);
        $proceso->start();

        return $proceso;
    }

    /** Código que corre cada proceso hijo: imprime un JSON con el resultado. */
    private function trabajar(string $escenario, array $d): int
    {
        config(['database.default' => self::PRUEBAS]);

        try {
            $resultado = match ($escenario) {
                'pedido' => Sp::salida('sp_registrar_pedido', [
                    'token_idempotencia' => $d['token'],
                    'id_mesa' => $d['mesa'],
                    'id_empleado' => $d['mesero'],
                    'json_lineas' => json_encode([['num_linea' => 1, 'id_producto' => $d['producto'], 'cantidad' => 1, 'notas' => null]]),
                ], 'nuevo_id_pedido'),
                'cobro' => Sp::salida('sp_cobrar_cuenta', [
                    'id_pedido' => $d['pedido'],
                    'id_cajero' => $d['cajero'],
                    'json_pagos' => json_encode([['id_metodo_pago' => 1, 'monto' => 1000000]]),
                ], 'numero_factura_out'),
                'estres' => $this->bucleDeEstres($d),
            };

            $this->line(json_encode(['ok' => true, 'resultado' => $resultado]));
        } catch (\Throwable $e) {
            $this->line(json_encode(['ok' => false, 'error' => $this->mensaje($e)]));
        }

        return self::SUCCESS;
    }

    // ------------------------------------------------------------------ aislamiento

    /**
     * Con REPEATABLE READ (predeterminado de InnoDB) una transacción ve siempre la misma
     * foto aunque otra confirme cambios; con READ COMMITTED ve el cambio confirmado.
     */
    private function probarAislamiento(): void
    {
        $insumo = (int) DB::connection(self::PRUEBAS)->table('INSUMO')->value('id_insumo');

        foreach (['REPEATABLE READ' => true, 'READ COMMITTED' => false] as $nivel => $debeRepetir) {
            DB::purge('lectora');
            DB::purge('escritora');
            config(['database.connections.lectora' => config('database.connections.' . self::PRUEBAS)]);
            config(['database.connections.escritora' => config('database.connections.' . self::PRUEBAS)]);

            $lectora = DB::connection('lectora');
            $escritora = DB::connection('escritora');

            $lectora->statement('SET SESSION TRANSACTION ISOLATION LEVEL ' . $nivel);
            $lectora->beginTransaction();
            $primera = (float) $lectora->table('INSUMO')->where('id_insumo', $insumo)->value('stock_actual');

            $escritora->table('INSUMO')->where('id_insumo', $insumo)->update(['stock_actual' => $primera + 7]);

            $segunda = (float) $lectora->table('INSUMO')->where('id_insumo', $insumo)->value('stock_actual');
            $actual = (float) $lectora->table('INSUMO')->where('id_insumo', $insumo)->lockForUpdate()->value('stock_actual');
            $lectora->commit();

            $repitio = $primera === $segunda;
            $this->anotar('aislamiento', $nivel . ': segunda lectura dentro de la transacción', $debeRepetir ? 'Igual a la primera' : 'Ve el cambio confirmado', "1.ª {$primera}, 2.ª {$segunda}", $repitio === $debeRepetir);

            if ($debeRepetir) {
                $this->anotar('aislamiento', 'REPEATABLE READ: una lectura con bloqueo (FOR UPDATE) ve el valor actual', (string) ($primera + 7), (string) $actual, $actual === $primera + 7);
            }

            $escritora->table('INSUMO')->where('id_insumo', $insumo)->update(['stock_actual' => 100000]);
        }

        DB::purge('lectora');
        DB::purge('escritora');
    }

    // ------------------------------------------------------------------ estrés

    private function probarEstres(): void
    {
        $niveles = array_map('intval', array_filter(explode(',', (string) $this->option('usuarios'))));
        $segundos = max(1, (int) $this->option('segundos'));

        foreach ($niveles as $usuarios) {
            $this->liberarMesas();
            $c = $this->contexto();

            if ($usuarios > count($c['mesas'])) {
                $this->warn("Solo hay " . count($c['mesas']) . " mesas de prueba: se omite el nivel de {$usuarios} usuarios.");

                continue;
            }

            $inicio = microtime(true);
            $r = $this->enParalelo($usuarios, 'estres', fn ($i) => $c + ['mesa' => $c['mesas'][$i], 'segundos' => $segundos]);
            $duracion = microtime(true) - $inicio;

            $operaciones = 0;
            $errores = 0;
            $tiempos = [];

            foreach ($r['salidas'] as $salida) {
                $operaciones += $salida['resultado']['operaciones'] ?? 0;
                $errores += $salida['resultado']['errores'] ?? 0;
                array_push($tiempos, ...($salida['resultado']['tiempos'] ?? []));
            }

            sort($tiempos);
            $p95 = $tiempos ? $tiempos[(int) floor(count($tiempos) * 0.95) - (count($tiempos) > 1 ? 1 : 0)] : 0;
            $promedio = $tiempos ? array_sum($tiempos) / count($tiempos) : 0;

            $this->estres[] = [
                'usuarios' => $usuarios,
                'operaciones' => $operaciones,
                'errores' => $errores,
                'por_segundo' => round($operaciones / max(0.001, $duracion), 1),
                'promedio_ms' => round($promedio, 1),
                'p95_ms' => round($p95, 1),
            ];

            $this->line(sprintf('  %3d usuarios: %d operaciones, %d errores, %.1f op/s, promedio %.1f ms, p95 %.1f ms', $usuarios, $operaciones, $errores, $operaciones / max(0.001, $duracion), $promedio, $p95));

            $this->anotar('estres', "{$usuarios} usuarios durante {$segundos} s sin errores", '0 errores', "{$errores} errores en {$operaciones} operaciones", $errores === 0 && $operaciones > 0);
        }

        $this->liberarMesas();
    }

    /** Cada usuario repite: abrir pedido, agregar ronda, cobrar. */
    private function bucleDeEstres(array $d): array
    {
        $fin = microtime(true) + $d['segundos'];
        $operaciones = 0;
        $errores = 0;
        $tiempos = [];

        while (microtime(true) < $fin) {
            $inicio = microtime(true);

            try {
                $id = (int) Sp::salida('sp_registrar_pedido', [
                    'token_idempotencia' => 'estres-' . Str::uuid(),
                    'id_mesa' => $d['mesa'],
                    'id_empleado' => $d['mesero'],
                    'json_lineas' => json_encode([['num_linea' => 1, 'id_producto' => $d['producto'], 'cantidad' => 2, 'notas' => 'estrés']]),
                ], 'nuevo_id_pedido');

                Sp::ejecutar('sp_agregar_items_pedido', ['id_pedido' => $id, 'json_lineas' => json_encode([['id_producto' => $d['producto'], 'cantidad' => 1]])]);

                Sp::salida('sp_cobrar_cuenta', [
                    'id_pedido' => $id,
                    'id_cajero' => $d['cajero'],
                    'json_pagos' => json_encode([['id_metodo_pago' => 1, 'monto' => 1000000]]),
                ], 'numero_factura_out');

                $operaciones++;
            } catch (\Throwable $e) {
                $errores++;
            }

            $tiempos[] = round((microtime(true) - $inicio) * 1000, 2);
        }

        return ['operaciones' => $operaciones, 'errores' => $errores, 'tiempos' => $tiempos];
    }

    // ------------------------------------------------------------------ fallos

    // ------------------------------------------------------------------ montos

    /**
     * Montos exactos del cobro (descuento, IVA y servicio tomados de EMPRESA, pago mixto y
     * vuelto), cambio de tasas, anulación de factura, anonimización de un cliente y
     * privilegios de rol_administrador.
     */
    private function probarMontos(): void
    {
        $this->liberarMesas();
        $c = $this->contexto();
        $bd = DB::connection(self::PRUEBAS);
        $precio = (float) $bd->table('PRODUCTO')->where('id_producto', $c['producto'])->value('precio');

        $cobrar = function (int $mesa, int $cantidad, float $descuento, array $pagos, ?int $cliente = null) use ($c) {
            $id = (int) $this->enPruebas(fn () => Sp::salida('sp_registrar_pedido', [
                'token_idempotencia' => 'monto-' . Str::uuid(), 'id_mesa' => $mesa, 'id_empleado' => $c['mesero'],
                'json_lineas' => json_encode([['num_linea' => 1, 'id_producto' => $c['producto'], 'cantidad' => $cantidad]]),
            ], 'nuevo_id_pedido'));
            $this->enPruebas(fn () => Sp::salida('sp_cobrar_cuenta', [
                'id_pedido' => $id, 'id_cliente' => $cliente, 'id_cajero' => $c['cajero'], 'descuento' => $descuento, 'json_pagos' => json_encode($pagos),
            ], 'numero_factura_out'));

            return DB::connection(self::PRUEBAS)->table('FACTURA')->where('id_pedido', $id)->first();
        };

        $esperado = function (float $subtotal, float $descuento, float $iva, float $servicio): array {
            $montoDescuento = round($subtotal * $descuento / 100, 2);
            $base = round($subtotal - $montoDescuento, 2);
            $impuesto = round($base * $iva / 100, 2);
            $cargo = round($base * $servicio / 100, 2);

            return [$montoDescuento, $impuesto, $cargo, round($base + $impuesto + $cargo, 2)];
        };

        // 1. Tasas de EMPRESA, 10 % de descuento y pago mixto con ₡1 000 de vuelto
        $tasas = $bd->table('EMPRESA')->where('id_empresa', 1)->first(['tasa_iva', 'tasa_servicio']);
        [$desc, $iva, $serv, $total] = $esperado($precio * 3, 10, (float) $tasas->tasa_iva, (float) $tasas->tasa_servicio);
        $factura = $cobrar($c['mesas'][3], 3, 10, [['id_metodo_pago' => 2, 'monto' => 1000], ['id_metodo_pago' => 1, 'monto' => $total]]);
        $obtenido = [(float) $factura->descuento, (float) $factura->impuesto_ventas, (float) $factura->servicio, (float) $factura->total, (float) $factura->vuelto];
        $this->anotar('montos', "Cobro con descuento 10 %, IVA {$tasas->tasa_iva} % y servicio {$tasas->tasa_servicio} %",
            implode(' / ', [$desc, $iva, $serv, $total, 1000.0]), implode(' / ', $obtenido), $obtenido === [$desc, $iva, $serv, $total, 1000.0]);

        // 2. Las tasas cambian desde la configuración de la empresa
        $bd->table('EMPRESA')->where('id_empresa', 1)->update(['tasa_iva' => 8, 'tasa_servicio' => 0]);
        [, $iva, $serv, $total] = $esperado($precio, 0, 8, 0);
        $factura = $cobrar($c['mesas'][4], 1, 0, [['id_metodo_pago' => 1, 'monto' => $total]]);
        $bd->table('EMPRESA')->where('id_empresa', 1)->update(['tasa_iva' => $tasas->tasa_iva, 'tasa_servicio' => $tasas->tasa_servicio]);
        $obtenido = [(float) $factura->impuesto_ventas, (float) $factura->servicio, (float) $factura->total];
        $this->anotar('montos', 'Cobro después de cambiar las tasas a 8 % y 0 %', implode(' / ', [$iva, $serv, $total]), implode(' / ', $obtenido), $obtenido === [$iva, $serv, $total]);

        // 3. Anular una factura emitida
        $error = $this->capturar(fn () => Sp::salida('sp_anular_factura', [
            'id_factura' => $factura->id_factura, 'id_empleado' => $c['admin'], 'motivo' => 'Prueba de anulación',
        ], 'numero_factura'));
        $estado = $bd->table('FACTURA')->where('id_factura', $factura->id_factura)->value('estado');
        $this->anotar('montos', 'Anular una factura', 'Sin error y estado ANULADA', ($error ?? 'sin error') . ' · ' . $estado, $error === null && $estado === 'ANULADA');

        // 4. Derecho de supresión: se borran los datos personales y la factura se conserva
        $cedula = 'P' . random_int(10000000, 99999999);
        $cliente = (int) $this->enPruebas(fn () => Sp::insertar('sp_cliente_insertar', [
            'cedula' => $cedula, 'nombre' => 'Ana', 'apellido' => 'Prueba', 'telefono' => '8888-8888', 'correo' => 'ana@prueba.test',
        ], 'id_cliente'));
        $factura = $cobrar($c['mesas'][5], 1, 0, [['id_metodo_pago' => 1, 'monto' => 1000000]], $cliente);
        $error = $this->capturar(fn () => Sp::ejecutar('sp_cliente_anonimizar', ['id_cliente' => $cliente]));
        $fila = $bd->table('vw_cliente')->where('id_cliente', $cliente)->first();
        $conserva = $bd->table('FACTURA')->where('id_cliente', $cliente)->exists();
        $ok = $error === null && $fila->nombre === 'Cliente' && $fila->correo === null && $fila->telefono === null && $fila->cedula === 'ANON-' . $cliente && $conserva;
        $this->anotar('montos', 'Anonimizar un cliente con facturas', 'Datos borrados, factura conservada',
            ($error ?? 'sin error') . " · {$fila->nombre} {$fila->apellido} · cédula {$fila->cedula} · factura " . ($conserva ? 'conservada' : 'PERDIDA'), $ok);

        // 5. La cuenta de la aplicación ya no puede borrar facturas ni pagos, ni alterar la bitácora
        $permisos = collect(DB::select('SHOW GRANTS FOR rol_administrador'))->map(fn ($f) => strtolower((string) array_values((array) $f)[0]));
        $peligrosos = $permisos->filter(fn ($g) => ((str_contains($g, '`factura`') || str_contains($g, '`pago`')) && str_contains($g, 'delete'))
            || (str_contains($g, '`bitacora_evento`') && (str_contains($g, 'delete') || str_contains($g, 'update'))));
        $this->anotar('montos', 'rol_administrador sin DELETE en facturas/pagos ni UPDATE/DELETE en la bitácora', '0 privilegios peligrosos', $peligrosos->count() . ' encontrados', $peligrosos->isEmpty());

        $this->liberarMesas();
    }

    private function probarFallos(): void
    {
        $this->liberarMesas();
        $c = $this->contexto();
        $bd = DB::connection(self::PRUEBAS);

        // 1. Un producto inexistente en la 2.ª línea: no queda NADA del pedido ni se descuenta stock
        $antes = [$bd->table('PEDIDO')->count(), (float) $bd->table('INSUMO')->sum('stock_actual')];
        $error = $this->capturar(fn () => Sp::salida('sp_registrar_pedido', [
            'token_idempotencia' => 'fallo-' . Str::uuid(),
            'id_mesa' => $c['mesas'][0],
            'id_empleado' => $c['mesero'],
            'json_lineas' => json_encode([
                ['num_linea' => 1, 'id_producto' => $c['producto'], 'cantidad' => 1],
                ['num_linea' => 2, 'id_producto' => 999999, 'cantidad' => 1],
            ]),
        ], 'nuevo_id_pedido'));
        $despues = [$bd->table('PEDIDO')->count(), (float) $bd->table('INSUMO')->sum('stock_actual')];
        $this->anotar('fallos', 'Pedido con un producto inexistente', 'Error 50045 y nada guardado', ($error ?? 'Sin error') . ' · ' . ($antes === $despues ? 'sin cambios' : 'CAMBIÓ'), $error !== null && str_starts_with($error, '50045') && $antes === $despues);

        // 2. JSON roto
        $error = $this->capturar(fn () => Sp::salida('sp_registrar_pedido', [
            'token_idempotencia' => 'json-' . Str::uuid(), 'id_mesa' => $c['mesas'][0], 'id_empleado' => $c['mesero'], 'json_lineas' => '{roto',
        ], 'nuevo_id_pedido'));
        $this->anotar('fallos', 'Líneas con JSON inválido', 'Error 50041', $error ?? 'Sin error', $error !== null && str_starts_with($error, '50041'));

        // 3. Pago insuficiente: la factura no se crea y el pedido sigue abierto
        $id = (int) $this->enPruebas(fn () => Sp::salida('sp_registrar_pedido', [
            'token_idempotencia' => 'pago-' . Str::uuid(), 'id_mesa' => $c['mesas'][1], 'id_empleado' => $c['mesero'],
            'json_lineas' => json_encode([['num_linea' => 1, 'id_producto' => $c['producto'], 'cantidad' => 1]]),
        ], 'nuevo_id_pedido'));
        $error = $this->capturar(fn () => Sp::salida('sp_cobrar_cuenta', [
            'id_pedido' => $id, 'id_cajero' => $c['cajero'], 'json_pagos' => json_encode([['id_metodo_pago' => 1, 'monto' => 1]]),
        ], 'numero_factura_out'));
        $estado = $bd->table('PEDIDO')->where('id_pedido', $id)->value('estado');
        $facturas = $bd->table('FACTURA')->where('id_pedido', $id)->count();
        $this->anotar('fallos', 'Cobro con pago insuficiente', 'Error 50005, sin factura, pedido ABIERTO', ($error ?? 'Sin error') . " · {$facturas} factura(s), {$estado}", $error !== null && str_starts_with($error, '50005') && $facturas === 0 && $estado === 'ABIERTO');

        // 4. Triggers de protección
        $this->enPruebas(fn () => Sp::salida('sp_cobrar_cuenta', [
            'id_pedido' => $id, 'id_cajero' => $c['cajero'], 'json_pagos' => json_encode([['id_metodo_pago' => 1, 'monto' => 1000000]]),
        ], 'numero_factura_out'));
        $error = $this->capturar(fn () => $bd->table('FACTURA')->where('id_pedido', $id)->delete());
        $this->anotar('fallos', 'Borrar una factura', 'Bloqueado (50010)', $error ?? 'Se borró', $error !== null && str_contains($error, '50010'));

        $error = $this->capturar(fn () => $bd->table('FACTURA')->where('id_pedido', $id)->update(['total' => 1]));
        $this->anotar('fallos', 'Cambiar el total de una factura emitida', 'Bloqueado (50011)', $error ?? 'Se cambió', $error !== null && str_contains($error, '50011'));

        $error = $this->capturar(fn () => $bd->table('PAGO')->limit(1)->delete());
        $this->anotar('fallos', 'Borrar un pago', 'Bloqueado (50012)', $error ?? 'Se borró', $error !== null && str_contains($error, '50012'));

        // 5. Proceso que muere a mitad de una transacción: MySQL la revierte sola
        $mesa = $c['mesas'][2];
        $proceso = new Process([PHP_BINARY, '-r', $this->scriptInterrumpido($mesa)], base_path());
        $proceso->run();
        $quedo = $bd->table('MESA')->where('id_mesa', $mesa)->value('estado');
        $this->anotar('fallos', 'Conexión que se corta sin COMMIT', 'El cambio se revierte (DISPONIBLE)', (string) $quedo, $quedo === 'DISPONIBLE');

        $this->liberarMesas();
    }

    /** PHP aparte que abre una transacción, cambia la mesa y termina sin confirmar. */
    private function scriptInterrumpido(int $mesa): string
    {
        $c = config('database.connections.' . self::PRUEBAS);
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $c['host'], $c['port'], $c['database']);

        return sprintf(
            '$p = new PDO(%s, %s, %s); $p->beginTransaction(); $p->exec("UPDATE MESA SET estado = \'MANTENIMIENTO\' WHERE id_mesa = %d"); exit(1);',
            var_export($dsn, true),
            var_export((string) $c['username'], true),
            var_export((string) $c['password'], true),
            $mesa
        );
    }

    // ------------------------------------------------------------------ utilidades

    /** Ejecuta con la conexión de pruebas como predeterminada (Sp usa la predeterminada). */
    private function enPruebas(\Closure $accion): mixed
    {
        $anterior = config('database.default');
        config(['database.default' => self::PRUEBAS]);

        try {
            return $accion();
        } finally {
            config(['database.default' => $anterior]);
        }
    }

    /** RespaldoMysql trabaja con la conexión predeterminada: se apunta a la base indicada. */
    private function conBase(string $base, \Closure $accion): mixed
    {
        return $this->enPruebas(function () use ($base, $accion) {
            config(['database.connections.' . self::PRUEBAS . '.database' => $base]);

            return $accion();
        });
    }

    /** Devuelve "código mensaje" del error, o null si no hubo error. */
    private function capturar(\Closure $accion): ?string
    {
        try {
            $this->enPruebas($accion);
        } catch (\Throwable $e) {
            return $this->mensaje($e);
        }

        return null;
    }

    private function valor(string $sql): mixed
    {
        return array_values((array) DB::selectOne($sql))[0] ?? null;
    }

    private function mensaje(\Throwable $e): string
    {
        $info = $e->errorInfo ?? null;

        if (is_array($info) && isset($info[1], $info[2])) {
            return $info[1] . ' ' . $info[2];
        }

        return $e->getMessage();
    }

    private function anotar(string $fase, string $prueba, string $esperado, string $obtenido, ?bool $ok): void
    {
        $this->resultados[] = compact('fase', 'prueba', 'esperado', 'obtenido', 'ok');
        $marca = $ok === true ? '<info>OK</info>' : ($ok === false ? '<error>FALLA</error>' : '<comment>INFO</comment>');
        $this->line("  [{$marca}] {$prueba}: {$obtenido}");
    }

    private function escribirInforme(float $segundos): string
    {
        $lineas = [
            '# Pruebas de MySQL — ' . now()->format('d/m/Y H:i'),
            '',
            'Base de pruebas: `' . $this->base . '` (copia de `' . $this->principal . '`). Duración: ' . round($segundos, 1) . ' s.',
            '',
            '| Fase | Prueba | Esperado | Obtenido | Resultado |',
            '|---|---|---|---|---|',
        ];

        foreach ($this->resultados as $r) {
            $estado = $r['ok'] === true ? 'OK' : ($r['ok'] === false ? 'FALLA' : 'INFO');
            $lineas[] = '| ' . implode(' | ', array_map(fn ($v) => str_replace('|', '\|', (string) $v), [$r['fase'], $r['prueba'], $r['esperado'], $r['obtenido'], $estado])) . ' |';
        }

        if ($this->estres !== []) {
            $lineas[] = '';
            $lineas[] = '## Estrés';
            $lineas[] = '';
            $lineas[] = '| Usuarios | Operaciones | Errores | Op/s | Promedio (ms) | p95 (ms) |';
            $lineas[] = '|---|---|---|---|---|---|';

            foreach ($this->estres as $e) {
                $lineas[] = "| {$e['usuarios']} | {$e['operaciones']} | {$e['errores']} | {$e['por_segundo']} | {$e['promedio_ms']} | {$e['p95_ms']} |";
            }
        }

        $carpeta = storage_path('app/pruebas');

        if (! is_dir($carpeta)) {
            mkdir($carpeta, 0750, true);
        }

        $ruta = $carpeta . DIRECTORY_SEPARATOR . 'informe_mysql_' . now()->format('Ymd_His') . '.md';
        file_put_contents($ruta, implode(PHP_EOL, $lineas) . PHP_EOL);

        return $ruta;
    }
}

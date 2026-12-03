<?php

namespace App\Console\Commands;

use App\Support\Inquilino;
use App\Support\Sp;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Genera un historial ficticio y coherente (pedidos, cocina, facturas, pagos, turnos y clientes)
 * para probar reportes, rendimiento y volumen. Solo para desarrollo y demostraciones.
 *
 * Las filas se insertan ya en su estado final y con fechas pasadas: así no se dispara ninguna
 * regla de inmutabilidad (facturas y pagos nunca se modifican). Los montos se calculan igual que
 * sp_cobrar_cuenta (descuento, luego IVA y servicio sobre la base, redondeados a 2 decimales).
 * No descuenta inventario: el stock actual queda como está.
 */
class GenerarHistorial extends Command
{
    protected $signature = 'restaurante:historial
        {--dias=365 : Días hacia atrás a partir de ayer}
        {--semilla=2026 : Semilla aleatoria (misma semilla, mismos datos)}
        {--force : No pedir confirmación}
        {--demo : Uso interno de restaurante:demo (empresa de demostración aparte; permitido en producción)}';

    protected $description = 'Genera un historial de ventas ficticio para pruebas (nunca en producción)';

    private const NOMBRES = ['María', 'José', 'Ana', 'Luis', 'Carmen', 'Carlos', 'Sofía', 'Andrés', 'Valeria', 'Diego', 'Daniela', 'Jorge', 'Fernanda', 'Pablo', 'Gabriela', 'Esteban', 'Natalia', 'Ricardo', 'Laura', 'Mauricio', 'Paula', 'Óscar', 'Lucía', 'Felipe', 'Adriana', 'Rodrigo', 'Silvia', 'Mario', 'Andrea', 'Kevin'];

    private const APELLIDOS = ['Rodríguez', 'Vargas', 'Jiménez', 'Mora', 'Rojas', 'Solano', 'Araya', 'Castro', 'Chaves', 'Sánchez', 'Ramírez', 'Quesada', 'Alvarado', 'Calderón', 'Gómez', 'Villalobos', 'Herrera', 'Salazar', 'Brenes', 'Campos', 'Arias', 'Zúñiga', 'Montero', 'Ulate', 'Fallas'];

    private const MOTIVOS_PEDIDO = ['El cliente se retiró antes de ordenar', 'Pedido duplicado por error', 'Mesa equivocada'];

    private const MOTIVOS_FACTURA = ['Error en el método de pago', 'Se cobró a la mesa equivocada', 'Reclamo del cliente'];

    public function handle(): int
    {
        // En producción solo para la empresa de demostración que prepara restaurante:demo: una empresa
        // aparte de la plataforma, nunca la base principal (las demás salvaguardas exigen una base sin pedidos)
        $empresaDemo = $this->option('demo') && ($actual = Inquilino::actual()) !== null && ! Inquilino::esPrincipal($actual);

        if (app()->environment('production') && ! $empresaDemo) {
            $this->error('Este comando no se ejecuta en producción.');

            return self::FAILURE;
        }

        if (config('database.connections.mysql.driver') !== 'mysql') {
            $this->error('Este comando necesita MySQL.');

            return self::FAILURE;
        }

        // Insertar directamente en FACTURA y PAGO requiere la cuenta administradora
        if (filled(config('restaurante.respaldos.usuario'))) {
            config([
                'database.connections.mysql.username' => config('restaurante.respaldos.usuario'),
                'database.connections.mysql.password' => (string) config('restaurante.respaldos.contrasena', ''),
            ]);
            DB::purge('mysql');
        }

        $dias = max(1, (int) $this->option('dias'));
        $hoy = CarbonImmutable::today();
        $inicio = $hoy->subDays($dias);

        if (DB::table('PEDIDO')->where('fecha_hora', '<', $hoy)->exists()) {
            $this->error('La base ya tiene pedidos anteriores a hoy: el historial se generaría encima. Use una base limpia.');

            return self::FAILURE;
        }

        if (DB::table('PEDIDO')->exists()) {
            $this->error('Hay pedidos de hoy: genere el historial antes de empezar a operar (los números de factura deben quedar en orden).');

            return self::FAILURE;
        }

        if (! $this->option('force') && ! $this->confirm("Se agregarán {$dias} días de ventas ficticias a " . DB::getDatabaseName() . '. ¿Continuar?', true)) {
            return self::FAILURE;
        }

        mt_srand((int) $this->option('semilla'));

        $admin = (int) DB::table('EMPLEADO')->where('id_rol', 1)->orderBy('id_empleado')->value('id_empleado');
        [$meseros, $cajeros, $cocineros] = $this->personal($inicio);
        $clientes = $this->clientes($inicio, $hoy);
        $productos = DB::table('PRODUCTO')->where('activo', 1)->get(['id_producto', 'precio'])->all();
        $mesas = DB::table('MESA')->orderBy('id_mesa')->get(['id_mesa', 'capacidad'])->all();
        $tasaIva = (float) (DB::table('EMPRESA')->value('tasa_iva') ?? 13);
        $tasaServicio = (float) (DB::table('EMPRESA')->value('tasa_servicio') ?? 10);

        $idPedido = (int) DB::table('PEDIDO')->max('id_pedido') + 1;
        $idTurno = (int) DB::table('TURNO_CAJA')->max('id_turno') + 1;
        $primerPedido = $idPedido;
        $totales = ['pedidos' => 0, 'facturas' => 0, 'anulados' => 0, 'ventas' => 0];
        $barra = $this->output->createProgressBar($dias);

        for ($dia = $inicio; $dia->lt($hoy); $dia = $dia->addDay()) {
            $barra->advance();

            // Cerrado el 1.º de enero y el 25 de diciembre
            if ($dia->format('m-d') === '01-01' || $dia->format('m-d') === '12-25') {
                continue;
            }

            $lote = ['PEDIDO' => [], 'DETALLE_PEDIDO' => [], 'TIEMPO_COCINA' => [], 'FACTURA' => [], 'PAGO' => []];

            // Un turno de caja por día, alternando cajeros
            $cajero = $cajeros[$dia->dayOfYear % count($cajeros)];
            $apertura = $dia->setTime(10, 30);
            $cierre = $dia->setTime(22, 45);
            $efectivo = 0;
            $turno = $idTurno++;

            // Más clientes los fines de semana, en diciembre y con una tendencia de crecimiento
            $factor = match ($dia->dayOfWeekIso) { 1 => 0.75, 5 => 1.25, 6 => 1.45, 7 => 1.3, default => 1.0 };
            $factor *= $dia->month === 12 ? 1.25 : ($dia->month === 9 ? 0.85 : 1.0);
            $factor *= 0.85 + 0.3 * ($dia->diffInDays($inicio, true) / $dias);
            $cantidad = max(8, (int) round((34 + mt_rand(-6, 6)) * $factor));

            // Los precios subieron un 6 % a mitad del período
            $ajuste = $dia->lt($inicio->addDays(intdiv($dias, 2))) ? 0.94 : 1.0;

            for ($n = 0; $n < $cantidad; $n++) {
                $hora = mt_rand(1, 100) <= 55
                    ? $dia->setTime(11, 30)->addMinutes(mt_rand(0, 210))
                    : $dia->setTime(17, 30)->addMinutes(mt_rand(0, 240));
                $mesa = $mesas[mt_rand(0, count($mesas) - 1)];
                $mesero = $meseros[mt_rand(0, count($meseros) - 1)];
                $personas = mt_rand(1, (int) $mesa->capacidad);

                $lineas = [];
                $subtotal = 0;
                for ($l = 1, $max = min(6, $personas + mt_rand(0, 2)); $l <= $max; $l++) {
                    $producto = $productos[mt_rand(0, count($productos) - 1)];
                    $precio = round((float) $producto->precio * $ajuste / 50) * 50;
                    $cant = mt_rand(1, 100) <= 80 ? 1 : mt_rand(2, 3);
                    $lineas[] = [$l, (int) $producto->id_producto, $cant, $precio];
                    $subtotal += $cant * $precio;
                }

                $anulado = mt_rand(1, 1000) <= 18;
                $id = $idPedido++;
                $totales['pedidos']++;

                $lote['PEDIDO'][] = [
                    'id_pedido' => $id,
                    'token_idempotencia' => 'hist-' . $id . '-' . Str::lower(Str::random(8)),
                    'id_mesa' => $mesa->id_mesa,
                    'id_empleado' => $mesero,
                    'fecha_hora' => $hora,
                    'estado' => $anulado ? 'ANULADO' : 'FACTURADO',
                    'subtotal' => $subtotal,
                    'observaciones' => null,
                    'anulado_por' => $anulado ? $admin : null,
                    'motivo_anulacion' => $anulado ? self::MOTIVOS_PEDIDO[mt_rand(0, 2)] : null,
                ];

                $preparacion = mt_rand(2, 9);
                $listo = $preparacion + mt_rand(8, 24);

                foreach ($lineas as [$linea, $producto, $cant, $precio]) {
                    $lote['DETALLE_PEDIDO'][] = [
                        'id_pedido' => $id, 'num_linea' => $linea, 'id_producto' => $producto, 'cantidad' => $cant,
                        'precio_unitario' => $precio, 'estado_cocina' => $anulado ? 'CANCELADO' : 'ENTREGADO', 'notas' => null,
                        'ronda' => 1, 'fecha_envio' => $hora, 'fecha_actualizacion' => $hora->addMinutes($anulado ? 3 : $listo + 2),
                    ];
                }

                if ($anulado) {
                    $totales['anulados']++;

                    continue;
                }

                $cocinero = $cocineros[mt_rand(0, count($cocineros) - 1)];
                $lote['TIEMPO_COCINA'][] = ['id_pedido' => $id, 'ronda' => 1, 'etapa' => 'EN_PREPARACION', 'minutos_espera' => $preparacion, 'id_empleado' => $cocinero, 'fecha_hora' => $hora->addMinutes($preparacion)];
                $lote['TIEMPO_COCINA'][] = ['id_pedido' => $id, 'ronda' => 1, 'etapa' => 'LISTO', 'minutos_espera' => $listo, 'id_empleado' => $cocinero, 'fecha_hora' => $hora->addMinutes($listo)];

                // Montos con la misma fórmula que sp_cobrar_cuenta (en céntimos para no perder precisión)
                $porcentaje = mt_rand(1, 100) <= 5 ? 10 : 0;
                $descuento = (int) round($subtotal * 100 * $porcentaje / 100);
                $base = $subtotal * 100 - $descuento;
                $iva = (int) round($base * $tasaIva / 100);
                $servicio = (int) round($base * $tasaServicio / 100);
                $total = $base + $iva + $servicio;

                $pagos = $this->pagos($total);
                $pagado = array_sum(array_column($pagos, 1));
                $cobro = $hora->addMinutes($listo + mt_rand(25, 70));
                $cliente = $clientes !== [] && mt_rand(1, 100) <= 22 ? $clientes[mt_rand(0, count($clientes) - 1)] : null;
                $anulada = mt_rand(1, 1000) <= 4;

                $lote['FACTURA'][] = [
                    'id_factura' => $id,
                    'numero_factura' => 'FAC-' . str_pad((string) $id, 8, '0', STR_PAD_LEFT),
                    'id_pedido' => $id,
                    'id_cliente' => $cliente,
                    'id_empleado' => $cajero,
                    'id_turno' => $turno,
                    'fecha_hora' => $cobro,
                    'subtotal' => $subtotal,
                    'descuento' => $descuento / 100,
                    'impuesto_ventas' => $iva / 100,
                    'servicio' => $servicio / 100,
                    'total' => $total / 100,
                    'vuelto' => ($pagado - $total) / 100,
                    'estado' => $anulada ? 'ANULADA' : 'COBRADA',
                    'anulada_por' => $anulada ? $admin : null,
                    'motivo_anulacion' => $anulada ? self::MOTIVOS_FACTURA[mt_rand(0, 2)] : null,
                    'fecha_anulacion' => $anulada ? $cobro->addMinutes(mt_rand(5, 40)) : null,
                ];

                foreach ($pagos as [$metodo, $monto]) {
                    $lote['PAGO'][] = ['id_factura' => $id, 'id_metodo_pago' => $metodo, 'monto' => $monto / 100, 'referencia' => $metodo === 1 ? null : (string) mt_rand(100000, 999999), 'fecha_hora' => $cobro];

                    if ($metodo === 1 && ! $anulada) {
                        $efectivo += $monto;
                    }
                }

                if (! $anulada) {
                    $efectivo -= $pagado - $total;
                    $totales['ventas'] += $total;
                }

                $totales['facturas']++;
            }

            DB::transaction(function () use ($lote, $turno, $cajero, $apertura, $cierre, $efectivo) {
                DB::table('TURNO_CAJA')->insert([
                    'id_turno' => $turno, 'id_empleado' => $cajero, 'fecha_apertura' => $apertura,
                    'fecha_cierre' => $cierre, 'monto_inicial' => 50000, 'monto_final' => 50000 + $efectivo / 100,
                ]);

                foreach ($lote as $tabla => $filas) {
                    foreach (array_chunk($filas, 500) as $parte) {
                        DB::table($tabla)->insert($parte);
                    }
                }
            });
        }

        $barra->finish();
        $this->newLine();

        // El trigger de auditoría registró los pedidos con la fecha de hoy: se les pone su fecha real
        DB::statement('UPDATE AUDITORIA_PEDIDO a JOIN PEDIDO p ON p.id_pedido = a.id_pedido
                       SET a.fecha_hora = p.fecha_hora, a.id_empleado = p.id_empleado
                       WHERE a.id_pedido >= ?', [$primerPedido]);

        $this->info(sprintf(
            'Listo: %s pedidos (%s anulados), %s facturas, ventas por ₡%s entre %s y %s.',
            number_format($totales['pedidos'], 0, ',', ' '),
            number_format($totales['anulados'], 0, ',', ' '),
            number_format($totales['facturas'], 0, ',', ' '),
            number_format($totales['ventas'] / 100, 2, ',', ' '),
            $inicio->format('d/m/Y'),
            $hoy->subDay()->format('d/m/Y'),
        ));

        return self::SUCCESS;
    }

    /** Formas de pago en céntimos: efectivo con vuelto, tarjeta, SINPE o mixto. */
    private function pagos(int $total): array
    {
        $tipo = mt_rand(1, 100);

        if ($tipo <= 44) {
            $billete = mt_rand(1, 100) <= 60 ? 100000 : 500000;

            return [[1, (int) (ceil($total / $billete) * $billete)]];
        }

        if ($tipo <= 82) {
            return [[2, $total]];
        }

        if ($tipo <= 96) {
            return [[3, $total]];
        }

        $tarjeta = (int) (floor($total * 0.6 / 100) * 100);

        return [[2, $tarjeta], [1, (int) (ceil(($total - $tarjeta) / 100000) * 100000)]];
    }

    /** Personal adicional para que los reportes por mesero, cajero y cocinero tengan variedad. */
    private function personal(CarbonImmutable $inicio): array
    {
        $roles = DB::table('ROL')->pluck('id_rol', 'nombre_rol');
        $nuevos = [
            ['Mesero', 'Andrea', 'Solano', 'zona' => 'Terraza'],
            ['Mesero', 'Kevin', 'Araya', 'zona' => 'Salón'],
            ['Mesero', 'Paula', 'Quesada', 'zona' => 'Barra'],
            ['Cajero', 'Mauricio', 'Brenes', 'caja' => 'CAJA-02'],
            ['Cocinero', 'Silvia', 'Ulate', 'estacion' => true],
        ];
        $hash = Hash::make(Str::random(40));

        foreach ($nuevos as $p) {
            $correo = Str::lower(Str::ascii($p[1] . '.' . $p[2])) . '@historial.demo';

            if (DB::table('EMPLEADO')->where('correo', $correo)->exists() || ! isset($roles[$p[0]])) {
                continue;
            }

            // Sin contraseña conocida: aparecen en los reportes pero no pueden iniciar sesión
            $id = DB::table('EMPLEADO')->insertGetId([
                'nombre' => $p[1], 'apellido' => $p[2], 'correo' => $correo, 'contrasena_hash' => $hash,
                'id_rol' => $roles[$p[0]], 'fecha_ingreso' => $inicio->subDays(mt_rand(10, 200)), 'activo' => 1,
            ]);

            match ($p[0]) {
                'Mesero' => DB::table('MESERO')->insert(['id_empleado' => $id, 'zona_asignada' => $p['zona']]),
                'Cajero' => DB::table('CAJERO')->insert(['id_empleado' => $id, 'codigo_caja' => $p['caja']]),
                default => DB::table('COCINERO')->insert(['id_empleado' => $id, 'id_estacion' => DB::table('ESTACION')->min('id_estacion'), 'especialidad' => 'General']),
            };
        }

        $activos = fn (string $tabla) => DB::table($tabla . ' as t')->join('EMPLEADO as e', 'e.id_empleado', '=', 't.id_empleado')
            ->where('e.activo', 1)->pluck('t.id_empleado')->map(fn ($id) => (int) $id)->all();

        return [$activos('MESERO'), $activos('CAJERO'), $activos('COCINERO')];
    }

    /** Clientes frecuentes registrados con el procedimiento (la cédula queda cifrada). */
    private function clientes(CarbonImmutable $inicio, CarbonImmutable $hoy): array
    {
        $ids = [];

        for ($i = 0; $i < 240; $i++) {
            $nombre = self::NOMBRES[mt_rand(0, count(self::NOMBRES) - 1)];
            $apellido = self::APELLIDOS[mt_rand(0, count(self::APELLIDOS) - 1)];
            $cedula = (string) mt_rand(1, 7) . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);

            try {
                $id = (int) Sp::insertar('sp_cliente_insertar', [
                    'cedula' => $cedula,
                    'nombre' => $nombre,
                    'apellido' => $apellido,
                    'telefono' => mt_rand(6, 8) . mt_rand(100, 999) . '-' . mt_rand(1000, 9999),
                    'correo' => mt_rand(1, 100) <= 70 ? Str::lower(Str::ascii($nombre . '.' . $apellido)) . mt_rand(1, 99) . '@correo.demo' : null,
                ], 'id_cliente');
            } catch (\Throwable) {
                continue; // cédula repetida al azar
            }

            DB::table('CLIENTE')->where('id_cliente', $id)->update([
                'fecha_consentimiento' => $inicio->addDays(mt_rand(0, max(0, $inicio->diffInDays($hoy, true) - 1)))->setTime(mt_rand(11, 21), mt_rand(0, 59)),
            ]);
            $ids[] = $id;
        }

        return $ids;
    }
}

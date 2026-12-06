<?php

namespace Tests\Concerns;

use App\Models\Empleado;
use Illuminate\Support\Facades\DB;

trait EsquemaSqlite
{
    protected string $archivoBd;

    protected function prepararBaseDeDatos(): void
    {
        $this->archivoBd = tempnam(sys_get_temp_dir(), 'restaurante_') . '.sqlite';
        touch($this->archivoBd);

        $conexion = [
            'driver' => 'sqlite',
            'database' => $this->archivoBd,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ];

        config([
            'database.default' => 'mysql',
            'database.connections.mysql' => $conexion,
        ]);

        DB::purge('mysql');

        foreach ($this->sentenciasEsquema() as $sql) {
            DB::connection('mysql')->statement($sql);
        }
    }

    protected function eliminarBaseDeDatos(): void
    {
        DB::purge('mysql');

        if (isset($this->archivoBd) && is_file($this->archivoBd)) {
            @unlink($this->archivoBd);
        }
    }

    protected function sentenciasEsquema(): array
    {
        return [
            'CREATE TABLE ROL (id_rol INTEGER PRIMARY KEY AUTOINCREMENT, nombre_rol TEXT NOT NULL UNIQUE)',
            'CREATE TABLE PERMISO (id_permiso INTEGER PRIMARY KEY AUTOINCREMENT, clave TEXT NOT NULL UNIQUE, modulo TEXT NOT NULL, descripcion TEXT NOT NULL)',
            'CREATE TABLE ROL_PERMISO (id_rol INTEGER NOT NULL, id_permiso INTEGER NOT NULL, PRIMARY KEY (id_rol, id_permiso))',
            'CREATE VIEW vw_cliente AS SELECT id_cliente, cedula, nombre, apellido, telefono, correo FROM CLIENTE',
            'CREATE VIEW vw_permisos_empleado AS SELECT e.id_empleado, p.clave FROM EMPLEADO e INNER JOIN ROL_PERMISO rp ON rp.id_rol = e.id_rol INNER JOIN PERMISO p ON p.id_permiso = rp.id_permiso WHERE e.activo = 1',
            'CREATE TABLE ESTACION (id_estacion INTEGER PRIMARY KEY AUTOINCREMENT, nombre_estacion TEXT NOT NULL)',
            'CREATE TABLE EMPLEADO (id_empleado INTEGER PRIMARY KEY AUTOINCREMENT, nombre TEXT NOT NULL, apellido TEXT NOT NULL, correo TEXT NOT NULL UNIQUE, contrasena_hash TEXT NOT NULL, id_rol INTEGER NOT NULL, fecha_ingreso TEXT, activo INTEGER NOT NULL DEFAULT 1)',
            'CREATE TABLE MESERO (id_empleado INTEGER PRIMARY KEY, zona_asignada TEXT NOT NULL)',
            'CREATE TABLE COCINERO (id_empleado INTEGER PRIMARY KEY, id_estacion INTEGER NOT NULL, especialidad TEXT NOT NULL)',
            'CREATE TABLE CAJERO (id_empleado INTEGER PRIMARY KEY, codigo_caja TEXT NOT NULL)',
            'CREATE TABLE CATEGORIA (id_categoria INTEGER PRIMARY KEY AUTOINCREMENT, nombre_categoria TEXT NOT NULL, descripcion TEXT)',
            'CREATE TABLE MESA (id_mesa INTEGER PRIMARY KEY AUTOINCREMENT, numero_mesa INTEGER NOT NULL, capacidad INTEGER NOT NULL, zona TEXT NOT NULL, estado TEXT NOT NULL DEFAULT \'DISPONIBLE\')',
            'CREATE TABLE CLIENTE (id_cliente INTEGER PRIMARY KEY AUTOINCREMENT, cedula TEXT NOT NULL UNIQUE, nombre TEXT NOT NULL, apellido TEXT NOT NULL, telefono TEXT, correo TEXT)',
            'CREATE TABLE PRODUCTO (id_producto INTEGER PRIMARY KEY AUTOINCREMENT, nombre_producto TEXT NOT NULL, descripcion TEXT, precio REAL NOT NULL, id_categoria INTEGER NOT NULL, id_estacion INTEGER NOT NULL, activo INTEGER NOT NULL DEFAULT 1, foto TEXT)',
            'CREATE TABLE INSUMO (id_insumo INTEGER PRIMARY KEY AUTOINCREMENT, nombre_insumo TEXT NOT NULL, unidad_medida TEXT NOT NULL, stock_actual REAL NOT NULL, stock_minimo REAL NOT NULL, costo_unitario REAL NOT NULL, id_proveedor INTEGER)',
            'CREATE TABLE PROVEEDOR (id_proveedor INTEGER PRIMARY KEY AUTOINCREMENT, nombre_proveedor TEXT NOT NULL UNIQUE, identificacion TEXT UNIQUE, nombre_contacto TEXT, telefono TEXT, correo TEXT, direccion TEXT, notas TEXT, activo INTEGER NOT NULL DEFAULT 1, fecha_registro TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
            'CREATE TABLE RECETA (id_producto INTEGER NOT NULL, id_insumo INTEGER NOT NULL, cantidad REAL NOT NULL, PRIMARY KEY (id_producto, id_insumo))',
            'CREATE TABLE PEDIDO (id_pedido INTEGER PRIMARY KEY AUTOINCREMENT, token_idempotencia TEXT NOT NULL UNIQUE, id_mesa INTEGER, tipo_servicio TEXT NOT NULL DEFAULT \'MESA\', nombre_cliente TEXT, id_empleado INTEGER NOT NULL, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, estado TEXT NOT NULL DEFAULT \'ABIERTO\', subtotal REAL NOT NULL DEFAULT 0, observaciones TEXT, anulado_por INTEGER, motivo_anulacion TEXT)',
            'CREATE TABLE DETALLE_PEDIDO (id_pedido INTEGER NOT NULL, num_linea INTEGER NOT NULL, id_producto INTEGER NOT NULL, cantidad INTEGER NOT NULL, precio_unitario REAL NOT NULL, estado_cocina TEXT NOT NULL DEFAULT \'PENDIENTE\', notas TEXT, ronda INTEGER NOT NULL DEFAULT 1, fecha_envio TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, fecha_actualizacion TEXT DEFAULT CURRENT_TIMESTAMP, PRIMARY KEY (id_pedido, num_linea))',
            'CREATE TABLE TURNO_CAJA (id_turno INTEGER PRIMARY KEY AUTOINCREMENT, id_empleado INTEGER NOT NULL, fecha_apertura TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, fecha_cierre TEXT, monto_inicial REAL NOT NULL, monto_final REAL)',
            'CREATE TABLE FACTURA (id_factura INTEGER PRIMARY KEY AUTOINCREMENT, numero_factura TEXT NOT NULL UNIQUE, id_pedido INTEGER NOT NULL UNIQUE, id_cliente INTEGER, id_empleado INTEGER NOT NULL, id_turno INTEGER NOT NULL, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, subtotal REAL NOT NULL, descuento REAL NOT NULL DEFAULT 0, impuesto_ventas REAL NOT NULL, servicio REAL NOT NULL, total REAL NOT NULL, vuelto REAL NOT NULL DEFAULT 0, estado TEXT NOT NULL DEFAULT \'COBRADA\', anulada_por INTEGER, motivo_anulacion TEXT, fecha_anulacion TEXT)',
            'CREATE TABLE METODO_PAGO (id_metodo_pago INTEGER PRIMARY KEY AUTOINCREMENT, nombre_metodo TEXT NOT NULL)',
            'CREATE TABLE PAGO (id_pago INTEGER PRIMARY KEY AUTOINCREMENT, id_factura INTEGER NOT NULL, id_metodo_pago INTEGER NOT NULL, monto REAL NOT NULL, referencia TEXT, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
            'CREATE TABLE AUDITORIA_PEDIDO (id_auditoria INTEGER PRIMARY KEY AUTOINCREMENT, id_pedido INTEGER NOT NULL, accion TEXT NOT NULL, usuario_bd TEXT NOT NULL DEFAULT \'root@localhost\', id_empleado INTEGER, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, estado_anterior TEXT, estado_nuevo TEXT, subtotal_anterior REAL, subtotal_nuevo REAL)',
            'CREATE TABLE ALERTA_STOCK (id_alerta INTEGER PRIMARY KEY AUTOINCREMENT, id_insumo INTEGER NOT NULL, stock_actual REAL NOT NULL, stock_minimo REAL NOT NULL, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, atendida INTEGER NOT NULL DEFAULT 0)',
            'CREATE TABLE SESION_ACTIVA (id_sesion INTEGER PRIMARY KEY AUTOINCREMENT, id_empleado INTEGER NOT NULL UNIQUE, token TEXT NOT NULL, direccion_ip TEXT, navegador TEXT, fecha_inicio TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, ultima_actividad TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
            'CREATE TABLE RESPALDO_BD (id_respaldo INTEGER PRIMARY KEY AUTOINCREMENT, nombre_archivo TEXT NOT NULL, ruta_completa TEXT NOT NULL, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, id_empleado INTEGER, tamano_bytes INTEGER, hash_sha256 TEXT, verificado INTEGER NOT NULL DEFAULT 0, resultado TEXT)',
            'CREATE TABLE TIEMPO_COCINA (id_tiempo INTEGER PRIMARY KEY AUTOINCREMENT, id_pedido INTEGER NOT NULL, ronda INTEGER NOT NULL DEFAULT 1, etapa TEXT NOT NULL, minutos_espera INTEGER NOT NULL, id_empleado INTEGER, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
            'CREATE TABLE EMPLEADO_DOS_PASOS (id_empleado INTEGER PRIMARY KEY, secreto TEXT NOT NULL, codigos_respaldo TEXT NOT NULL, ultimo_paso INTEGER, activado_en TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, ultimo_uso TEXT)',
            "CREATE TABLE CONTRATACION (id_contratacion INTEGER PRIMARY KEY AUTOINCREMENT, numero_orden TEXT NOT NULL UNIQUE, plan TEXT NOT NULL, periodo TEXT NOT NULL, usuarios_extra INTEGER NOT NULL DEFAULT 0, moneda TEXT NOT NULL DEFAULT 'USD', pasarela TEXT NOT NULL DEFAULT 'ONVO', idioma TEXT NOT NULL DEFAULT 'es', subtotal REAL NOT NULL, iva REAL NOT NULL, total REAL NOT NULL, nombre_restaurante TEXT NOT NULL, nombre_contacto TEXT NOT NULL, apellido_contacto TEXT NOT NULL, correo TEXT NOT NULL, telefono TEXT NOT NULL, pais TEXT NOT NULL DEFAULT 'CR', provincia TEXT NOT NULL, direccion TEXT NOT NULL, estado TEXT NOT NULL DEFAULT 'PENDIENTE', autorizacion TEXT, id_transaccion TEXT, ultimos_digitos TEXT, respuesta_pasarela TEXT, entorno_pasarela TEXT, sesion_pasarela TEXT, fecha_creacion TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, fecha_pago TEXT)",
            'CREATE TABLE BITACORA_EVENTO (id_evento INTEGER PRIMARY KEY AUTOINCREMENT, evento TEXT NOT NULL, detalles TEXT NOT NULL, id_empleado INTEGER, fecha_hora TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP)',
            "CREATE VIEW vw_factura_ticket AS SELECT f.numero_factura, f.fecha_hora, m.numero_mesa, p.id_pedido, p.tipo_servicio, p.nombre_cliente, emp.nombre || ' ' || emp.apellido AS cajero, f.subtotal, f.descuento, f.impuesto_ventas, f.servicio, f.total, f.vuelto, f.estado FROM FACTURA f INNER JOIN PEDIDO p ON f.id_pedido = p.id_pedido LEFT JOIN MESA m ON p.id_mesa = m.id_mesa INNER JOIN EMPLEADO emp ON f.id_empleado = emp.id_empleado",
            'CREATE TABLE COMANDA_IMPRESION (id_comanda INTEGER PRIMARY KEY AUTOINCREMENT, id_pedido INTEGER NOT NULL, ronda INTEGER NOT NULL, id_estacion INTEGER NOT NULL, fecha_creacion TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP, fecha_impresion TEXT, impresiones INTEGER NOT NULL DEFAULT 0, UNIQUE (id_pedido, ronda, id_estacion))',
        ];
    }

    protected function sembrarDatosBase(): void
    {
        $bd = DB::connection('mysql');

        $bd->table('ROL')->insert([
            ['nombre_rol' => 'Administrador'],
            ['nombre_rol' => 'Mesero'],
            ['nombre_rol' => 'Cocinero'],
            ['nombre_rol' => 'Cajero'],
        ]);
        $this->sembrarPermisos();
        $bd->table('ESTACION')->insert(['nombre_estacion' => 'Parrilla']);
        $bd->table('CATEGORIA')->insert([
            ['nombre_categoria' => 'Platos fuertes'],
            ['nombre_categoria' => 'Bebidas'],
        ]);
        $bd->table('MESA')->insert([
            ['numero_mesa' => 1, 'capacidad' => 4, 'zona' => 'Salón', 'estado' => 'DISPONIBLE'],
            ['numero_mesa' => 2, 'capacidad' => 2, 'zona' => 'Terraza', 'estado' => 'DISPONIBLE'],
        ]);
        $bd->table('PRODUCTO')->insert([
            ['nombre_producto' => 'Casado', 'descripcion' => 'Plato típico', 'precio' => 4500, 'id_categoria' => 1, 'id_estacion' => 1, 'activo' => 1, 'foto' => null],
            ['nombre_producto' => 'Refresco natural', 'descripcion' => null, 'precio' => 1500, 'id_categoria' => 2, 'id_estacion' => 1, 'activo' => 1, 'foto' => 'img/productos/predeterminadas/refresco-natural.svg'],
            ['nombre_producto' => 'Pargo frito', 'descripcion' => null, 'precio' => 7800, 'id_categoria' => 1, 'id_estacion' => 1, 'activo' => 1, 'foto' => null],
        ]);
        $bd->table('METODO_PAGO')->insert([['nombre_metodo' => 'Efectivo'], ['nombre_metodo' => 'Tarjeta']]);
    }

    protected function catalogoPermisos(): array
    {
        // Script 3 más las actualizaciones (database/sql/actualizaciones) que agregan permisos
        $archivos = [base_path('database/sql/3_datos_iniciales.sql'), ...glob(base_path('database/sql/actualizaciones/*.sql'))];
        $filas = [];

        foreach ($archivos as $archivo) {
            preg_match_all('/INSERT INTO PERMISO \(clave.*?;/s', file_get_contents($archivo), $bloques);

            foreach ($bloques[0] as $bloque) {
                preg_match_all("/\('([a-z_]+\.[a-z]+)', '([^']+)', '([^']+)'\)/u", $bloque, $encontradas, PREG_SET_ORDER);
                array_push($filas, ...$encontradas);
            }
        }

        return array_map(fn ($fila) => ['clave' => $fila[1], 'modulo' => $fila[2], 'descripcion' => $fila[3]], $filas);
    }

    protected function sembrarPermisos(): void
    {
        $bd = DB::connection('mysql');
        $bd->table('PERMISO')->insert($this->catalogoPermisos());

        $porDefecto = ['Mesero' => ['mesero.usar'], 'Cocinero' => ['cocina.usar', 'comandera.usar'], 'Cajero' => ['caja.usar', 'venta_rapida.usar', 'comandera.usar']];

        foreach ($bd->table('ROL')->get() as $rol) {
            $claves = $rol->nombre_rol === 'Administrador' ? null : ($porDefecto[$rol->nombre_rol] ?? []);
            $permisos = $bd->table('PERMISO')->when($claves !== null, fn ($q) => $q->whereIn('clave', $claves))->pluck('id_permiso');
            $bd->table('ROL_PERMISO')->insert($permisos->map(fn ($id) => ['id_rol' => $rol->id_rol, 'id_permiso' => $id])->all());
        }
    }

    protected function crearEmpleado(string $rol, string $correo, string $clave = 'secreto123', bool $activo = true): int
    {
        $bd = DB::connection('mysql');
        $idRol = $bd->table('ROL')->where('nombre_rol', $rol)->value('id_rol');

        $id = $bd->table('EMPLEADO')->insertGetId([
            'nombre' => $rol,
            'apellido' => 'Prueba',
            'correo' => $correo,
            'contrasena_hash' => password_hash($clave, PASSWORD_BCRYPT, ['cost' => 4]),
            'id_rol' => $idRol,
            'fecha_ingreso' => now()->toDateTimeString(),
            'activo' => $activo ? 1 : 0,
        ], 'id_empleado');

        if ($rol === 'Mesero') {
            $bd->table('MESERO')->insert(['id_empleado' => $id, 'zona_asignada' => 'Salón']);
        } elseif ($rol === 'Cajero') {
            $bd->table('CAJERO')->insert(['id_empleado' => $id, 'codigo_caja' => 'CAJA-' . $id]);
        } elseif ($rol === 'Cocinero') {
            $bd->table('COCINERO')->insert(['id_empleado' => $id, 'id_estacion' => 1, 'especialidad' => 'General']);
        }

        return $id;
    }

    protected function iniciarSesionComo(int $idEmpleado): static
    {
        return $this->actingAs(Empleado::findOrFail($idEmpleado));
    }
}

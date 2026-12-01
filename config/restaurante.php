<?php

return [

    'impersonar_roles_sql' => (bool) env('DB_IMPERSONAR_ROLES', false),

    'respaldos' => [
        // Carpeta donde la aplicación guarda los respaldos .sql (mysqldump)
        'ruta' => env('DB_BACKUP_PATH', storage_path('app/respaldos')),
        // Carpeta con mysqldump.exe y mysql.exe; vacía = se buscan en el PATH
        'mysql_bin' => env('MYSQL_BIN_PATH', ''),
        // Cuenta administradora para mysqldump / mysql (restaurar recrea procedimientos y triggers
        // con DEFINER, algo que restaurante_app no puede hacer). Vacía = la misma cuenta de la aplicación.
        'usuario' => env('DB_BACKUP_USERNAME'),
        'contrasena' => env('DB_BACKUP_PASSWORD'),
    ],

    'intervalo_actualizacion_ms' => 5000,

    'sesion_unica_minutos' => (int) env('SESION_UNICA_MINUTOS', 5),

    // Fondo de caja con el que se abre automáticamente el turno del cajero al iniciar sesión
    'caja_monto_inicial' => (float) env('CAJA_MONTO_INICIAL', 0),

    // Carpeta dentro de public/ donde se guardan las fotos de los productos
    'carpeta_fotos' => 'img/productos',

];

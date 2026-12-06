<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tareas programadas. En el servidor debe correr cada minuto:
|   Windows (Programador de tareas): php artisan schedule:run
|   Linux (cron): * * * * * cd /ruta/del/proyecto && php artisan schedule:run >> /dev/null 2>&1
| o dejar abierto: php artisan schedule:work
*/

// Plataforma multiempresa: las tareas de cada restaurante corren en la base de cada empresa
$porEmpresa = fn (string $comando) => config('restaurante.multiempresa.activa')
    ? Schedule::command('empresas:ejecutar', [$comando])
    : Schedule::command($comando);

$porEmpresa('restaurante:respaldar')
    ->dailyAt((string) config('restaurante.respaldos.hora_automatica', '03:00'))
    ->withoutOverlapping(60)
    ->onOneServer();

// Base central (empresas, cuentas y contrataciones): sin ella las bases de los restaurantes quedan sin dueño
Schedule::command('plataforma:respaldar-central')
    ->dailyAt('02:50')
    ->withoutOverlapping(30)
    ->onOneServer();

$porEmpresa('restaurante:depurar')
    ->dailyAt('03:45')
    ->withoutOverlapping(30);

// Factura electrónica: envío a Hacienda y consulta de respuestas
$porEmpresa('fe:procesar')
    ->everyMinute()
    ->withoutOverlapping(10);

// Pagos con tarjeta (ONVO): confirma las contrataciones pagadas cuyo aviso no llegó
Schedule::command('onvo:conciliar')
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Tipo de cambio del dólar para cobrar en dólares en caja (uno para todas las empresas)
Schedule::command('tipo-cambio:actualizar')
    ->dailyAt('06:10')
    ->withoutOverlapping(10)
    ->onOneServer();

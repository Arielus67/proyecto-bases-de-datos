<#
    Registra en el Programador de tareas de Windows la ejecución de `php artisan schedule:run`
    cada minuto (respaldos, depuración y envío de comprobantes electrónicos a Hacienda).

    Corre con el usuario actual y sin ventana (conhost --headless). Volver a ejecutarlo
    reemplaza la tarea. Para quitarla:
        Unregister-ScheduledTask -TaskName 'Restaurante - tareas programadas' -Confirm:$false

    Uso (desde la carpeta del proyecto):
        powershell -ExecutionPolicy Bypass -File deploy\windows\programar-tareas.ps1 [-Php C:\php\php.exe]
#>
param(
    [string]$Php = (Get-Command php -ErrorAction SilentlyContinue).Source,
    [string]$Proyecto = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path,
    [string]$Nombre = 'Restaurante - tareas programadas'
)

$ErrorActionPreference = 'Stop'

if (-not $Php -or -not (Test-Path $Php)) {
    throw 'No se encontró php.exe. Indíquelo con -Php C:\ruta\php.exe'
}
if (-not (Test-Path (Join-Path $Proyecto 'artisan'))) {
    throw "No se encontró artisan en $Proyecto"
}

$accion = New-ScheduledTaskAction -Execute "$env:WINDIR\System32\conhost.exe" `
    -Argument "--headless `"$Php`" artisan schedule:run" -WorkingDirectory $Proyecto
$disparador = New-ScheduledTaskTrigger -Once -At (Get-Date).Date `
    -RepetitionInterval (New-TimeSpan -Minutes 1)
$ajustes = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries `
    -StartWhenAvailable -MultipleInstances IgnoreNew -ExecutionTimeLimit (New-TimeSpan -Minutes 10)
$usuario = New-ScheduledTaskPrincipal -UserId "$env:USERDOMAIN\$env:USERNAME" -LogonType Interactive -RunLevel Limited

Register-ScheduledTask -TaskName $Nombre -Action $accion -Trigger $disparador -Settings $ajustes `
    -Principal $usuario -Description 'php artisan schedule:run cada minuto (sistema del restaurante)' -Force | Out-Null

Write-Host "Tarea '$Nombre' registrada: $Php artisan schedule:run cada minuto en $Proyecto"

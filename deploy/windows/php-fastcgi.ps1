# Mantiene corriendo los procesos de PHP (php-cgi) que atienden al Apache del restaurante.
# Cada php-cgi atiende una petición a la vez y se recicla solo tras 500 peticiones: este script
# vuelve a levantar el que termine. Lo arranca la tarea «Restaurante - PHP» al encender la PC.
#
# Un puerto se da por atendido si alguien escucha en él: así nunca se lanzan procesos de más,
# aunque el supervisor se reinicie y los anteriores sigan vivos.
param(
    [string]$Php = 'C:\php\8.6\php-cgi.exe',
    [int]$PuertoInicial = 9101,
    [int]$Procesos = 6
)

$ErrorActionPreference = 'Continue'
$puertos = $PuertoInicial..($PuertoInicial + $Procesos - 1)

function Iniciar-Php([int]$puerto) {
    $info = New-Object System.Diagnostics.ProcessStartInfo
    $info.FileName = $Php
    $info.Arguments = "-b 127.0.0.1:$puerto"
    $info.UseShellExecute = $false
    $info.CreateNoWindow = $true
    $info.EnvironmentVariables['PHP_FCGI_MAX_REQUESTS'] = '500'
    [void][System.Diagnostics.Process]::Start($info)
}

while ($true) {
    $escuchando = @(Get-NetTCPConnection -State Listen -LocalAddress 127.0.0.1 -ErrorAction SilentlyContinue |
        Where-Object { $puertos -contains $_.LocalPort } | Select-Object -ExpandProperty LocalPort -Unique)

    foreach ($puerto in $puertos) {
        if ($escuchando -notcontains $puerto) {
            Iniciar-Php $puerto
        }
    }
    Start-Sleep -Seconds 3
}

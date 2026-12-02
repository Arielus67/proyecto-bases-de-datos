# Mantiene corriendo los procesos de PHP (php-cgi) que atienden al Apache del restaurante.
# Cada php-cgi atiende una petición a la vez y se recicla solo tras 500 peticiones: este script
# vuelve a levantar el que termine. Lo arranca la tarea «Restaurante - PHP» al encender la PC.
param(
    [string]$Php = 'C:\php\8.6\php-cgi.exe',
    [int]$PuertoInicial = 9101,
    [int]$Procesos = 6
)

$ErrorActionPreference = 'Continue'
$env:PHP_FCGI_MAX_REQUESTS = '500'
$procesos = @{}

while ($true) {
    for ($i = 0; $i -lt $Procesos; $i++) {
        $puerto = $PuertoInicial + $i
        $p = $procesos[$puerto]
        if ($null -eq $p -or $p.HasExited) {
            $procesos[$puerto] = Start-Process -FilePath $Php -ArgumentList '-b', "127.0.0.1:$puerto" -WindowStyle Hidden -PassThru
        }
    }
    Start-Sleep -Seconds 2
}

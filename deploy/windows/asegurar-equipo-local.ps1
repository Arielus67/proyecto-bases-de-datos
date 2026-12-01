<#
  Asegura el equipo de desarrollo (Windows). Requiere PowerShell COMO ADMINISTRADOR.

   1. MySQL 8.4 solo escucha en este equipo (bind-address = 127.0.0.1) y se reinicia el servicio.
   2. (Opcional, -CambiarPhp) el comando «php» pasa a ser C:\php\8.6 en lugar del PHP 8.2 de XAMPP.
      Apache de XAMPP no cambia: sigue usando su propio PHP.

  Uso:
    powershell -ExecutionPolicy Bypass -File .\deploy\windows\asegurar-equipo-local.ps1 -CambiarPhp
#>
param(
    [switch]$CambiarPhp,
    [string]$MyIni = 'C:\ProgramData\MySQL\MySQL Server 8.4\my.ini',
    [string]$Servicio = 'MySQL84',
    [string]$PhpNuevo = 'C:\php\8.6'
)
$ErrorActionPreference = 'Stop'

$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $admin) { throw 'Abra PowerShell con «Ejecutar como administrador» y vuelva a ejecutar este script.' }

# ---------------------------------------------------------------- 1. MySQL solo local
Write-Host '==> MySQL: escuchar solo en 127.0.0.1' -ForegroundColor Green
if (-not (Test-Path $MyIni)) { throw "No se encontró $MyIni" }
$respaldo = "$MyIni.antes-de-asegurar-$(Get-Date -Format yyyyMMdd-HHmmss)"
Copy-Item $MyIni $respaldo
$lineas = [System.Collections.Generic.List[string]](Get-Content $MyIni -Encoding UTF8)

# Quita valores anteriores de bind-address dentro del archivo y los agrega bajo [mysqld]
$lineas = [System.Collections.Generic.List[string]]($lineas | Where-Object { $_ -notmatch '^\s*(mysqlx-)?bind-address\s*=' })
$indice = $lineas.FindIndex({ param($l) $l -match '^\s*\[mysqld\]\s*$' })
if ($indice -lt 0) { throw 'my.ini no tiene la sección [mysqld].' }
$lineas.Insert($indice + 1, 'mysqlx-bind-address=127.0.0.1')
$lineas.Insert($indice + 1, 'bind-address=127.0.0.1')
# Se conserva UTF-8 sin BOM (MySQL no acepta el BOM al inicio de my.ini)
[System.IO.File]::WriteAllLines($MyIni, $lineas, (New-Object System.Text.UTF8Encoding($false)))

Restart-Service $Servicio
Start-Sleep -Seconds 3
$escuchando = Get-NetTCPConnection -LocalPort 3306 -State Listen | Select-Object -ExpandProperty LocalAddress -Unique
if ($escuchando | Where-Object { $_ -notin @('127.0.0.1', '::1') }) {
    Write-Warning "MySQL sigue escuchando en: $($escuchando -join ', '). Se restaura la configuración anterior."
    Copy-Item $respaldo $MyIni -Force
    Restart-Service $Servicio
    throw 'No se pudo limitar MySQL a 127.0.0.1.'
}
Write-Host "    OK: MySQL escucha solo en $($escuchando -join ', ') (respaldo de my.ini: $respaldo)"

# ---------------------------------------------------------------- 2. php = PHP 8.6
if ($CambiarPhp) {
    Write-Host "==> PATH: «php» pasa a ser $PhpNuevo" -ForegroundColor Green
    if (-not (Test-Path "$PhpNuevo\php.exe")) { throw "No existe $PhpNuevo\php.exe" }
    $path = [Environment]::GetEnvironmentVariable('Path', 'Machine')
    $partes = $path -split ';' | Where-Object { $_ -and ($_.TrimEnd('\') -ne 'C:\xampp\php') -and ($_.TrimEnd('\') -ne $PhpNuevo) }
    $nuevo = (@($PhpNuevo) + $partes) -join ';'
    [Environment]::SetEnvironmentVariable('Path', $nuevo, 'Machine')
    Write-Host '    OK. Cierre y vuelva a abrir las terminales; luego compruebe con:  php -v'
}

Write-Host "`nListo." -ForegroundColor Green

# Servidor web de producción en Windows (para publicar con un túnel de Cloudflare).
#
#   powershell -ExecutionPolicy Bypass -File deploy\windows\servidor-restaurante.ps1            (instalar)
#   powershell -ExecutionPolicy Bypass -File deploy\windows\servidor-restaurante.ps1 -Quitar    (desinstalar)
#
# Ejecutar en una PowerShell como administrador. Instala:
#   - el servicio «RestauranteWeb»: Apache de XAMPP con su propia configuración (no toca la de XAMPP),
#     escuchando solo en localhost:80, con DocumentRoot en public/;
#   - la tarea «Restaurante - PHP»: al encender la PC levanta los procesos de PHP 8.6 (php-fastcgi.ps1).
param(
    [string]$Apache = 'C:\xampp\apache',
    [string]$Php = 'C:\php\8.6\php-cgi.exe',
    [int]$Puerto = 80,
    [int]$Procesos = 6,
    [switch]$Quitar,
    [switch]$SoloGenerar
)

$ErrorActionPreference = 'Stop'
$raiz = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$servicio = 'RestauranteWeb'
$tarea = 'Restaurante - PHP'
$conf = Join-Path $raiz 'storage\servidor\apache.conf'
$httpd = Join-Path $Apache 'bin\httpd.exe'

$admin = ([Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)
if (-not $admin -and -not $SoloGenerar) { throw 'Ejecute esta PowerShell como administrador (clic derecho → Ejecutar como administrador).' }

if ($Quitar) {
    if (Get-Service $servicio -ErrorAction SilentlyContinue) { & $httpd -k stop -n $servicio; & $httpd -k uninstall -n $servicio }
    Stop-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue
    Unregister-ScheduledTask -TaskName $tarea -Confirm:$false -ErrorAction SilentlyContinue
    Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Where-Object { $_.CommandLine -like '*php-fastcgi.ps1*' } |
        ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
    Get-Process php-cgi -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq (Resolve-Path $Php).Path } | Stop-Process -Force
    Write-Host 'Servidor del restaurante desinstalado.'
    return
}

foreach ($r in @($httpd, $Php)) { if (-not (Test-Path $r)) { throw "No se encontró $r" } }

# Configuración de Apache con las rutas de esta PC
New-Item -ItemType Directory -Force (Split-Path $conf) | Out-Null
$miembros = (0..($Procesos - 1) | ForEach-Object { "    BalancerMember `"fcgi://127.0.0.1:$(9101 + $_)`" enablereuse=off retry=1" }) -join "`n"
$texto = (Get-Content (Join-Path $PSScriptRoot 'apache-restaurante.conf') -Raw -Encoding UTF8).
    Replace('@@RAIZ@@', ($raiz -replace '\\', '/')).
    Replace('@@APACHE@@', ($Apache -replace '\\', '/')).
    Replace('@@PUERTO@@', "$Puerto").
    Replace('@@MIEMBROS@@', $miembros)
[IO.File]::WriteAllText($conf, $texto, (New-Object Text.UTF8Encoding $false))

& $httpd -t -f $conf
if ($LASTEXITCODE -ne 0) { throw 'La configuración de Apache tiene errores (ver arriba).' }
Write-Host "Configuración generada: $conf"
if ($SoloGenerar) { return }

$ocupado = Get-NetTCPConnection -State Listen -LocalPort $Puerto -ErrorAction SilentlyContinue | Where-Object { (Get-Process -Id $_.OwningProcess).ProcessName -ne 'httpd' }
if ($ocupado) { throw "El puerto $Puerto está ocupado por $((Get-Process -Id $ocupado[0].OwningProcess).ProcessName). Deténgalo (por ejemplo, el Apache del panel de XAMPP) o use -Puerto." }

# Si ya estaba instalado: se detienen el supervisor anterior y sus procesos de PHP
Stop-ScheduledTask -TaskName $tarea -ErrorAction SilentlyContinue
Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" | Where-Object { $_.CommandLine -like '*php-fastcgi.ps1*' } |
    ForEach-Object { Stop-Process -Id $_.ProcessId -Force -ErrorAction SilentlyContinue }
Get-Process php-cgi -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq (Resolve-Path $Php).Path } | Stop-Process -Force -ErrorAction SilentlyContinue
Start-Sleep -Seconds 1

# Procesos de PHP: tarea al encender la PC, como SYSTEM, que los mantiene vivos
$accion = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -WindowStyle Hidden -ExecutionPolicy Bypass -File `"$PSScriptRoot\php-fastcgi.ps1`" -Php `"$Php`" -Procesos $Procesos"
$disparador = New-ScheduledTaskTrigger -AtStartup
$ajustes = New-ScheduledTaskSettingsSet -AllowStartIfOnBatteries -DontStopIfGoingOnBatteries -ExecutionTimeLimit ([TimeSpan]::Zero) -RestartCount 999 -RestartInterval (New-TimeSpan -Minutes 1)
Register-ScheduledTask -TaskName $tarea -Action $accion -Trigger $disparador -Settings $ajustes -User 'SYSTEM' -RunLevel Highest -Force | Out-Null
Start-ScheduledTask -TaskName $tarea

# Apache como servicio de Windows (arranca solo)
if (-not (Get-Service $servicio -ErrorAction SilentlyContinue)) { & $httpd -k install -n $servicio -f $conf }
Set-Service $servicio -StartupType Automatic
Restart-Service $servicio

Start-Sleep -Seconds 5
$cantidad = @(Get-Process php-cgi -ErrorAction SilentlyContinue | Where-Object { $_.Path -eq (Resolve-Path $Php).Path }).Count
Write-Host "Procesos de PHP: $cantidad (deben ser $Procesos)."
try {
    $r = Invoke-WebRequest "http://127.0.0.1:$Puerto/up" -UseBasicParsing -TimeoutSec 15
    Write-Host "Listo: el sistema responde en http://localhost:$Puerto (código $($r.StatusCode))."
} catch {
    Write-Warning "Apache quedó instalado pero el sistema no respondió todavía: $($_.Exception.Message). Revise storage\logs\apache-errores.log"
}

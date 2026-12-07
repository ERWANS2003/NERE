# Controles apres mise en production, lances par le runner sur le serveur. Echoue (code 1) si
# une vue ne compile pas, si une erreur Laravel apparait depuis le debut, si le planificateur
# ne tourne plus ou si le site ne repond pas.
param([int]$DepuisMinutes = 10, [string]$App = 'C:\inetpub\wwwroot\itsm-nere-mining')
$env:OPENSSL_CONF = 'C:\PHP\extras\ssl\openssl.cnf'
Set-Location $App
$depuis = (Get-Date).ToUniversalTime().AddMinutes(-$DepuisMinutes)
$problemes = @()

$vues = (& C:\PHP\php.exe artisan view:cache 2>&1) -join ' '
Write-Host "vues : $vues"
if ($LASTEXITCODE -ne 0) { $problemes += 'les vues ne compilent pas' }

$log = "storage\logs\laravel-$((Get-Date).ToUniversalTime().ToString('yyyy-MM-dd')).log"
if (Test-Path $log) {
    $erreurs = Get-Content $log | Where-Object { $_ -match '^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] production\.(ERROR|CRITICAL)' -and [datetime]$Matches[1] -ge $depuis }
    $erreurs | Select-Object -Last 3 | ForEach-Object { Write-Host ('erreur : ' + $_.Substring(0, [Math]::Min(220, $_.Length))) }
    if ($erreurs) { $problemes += "$(@($erreurs).Count) erreur(s) Laravel" }
}

$temoin = (& C:\PHP\php.exe artisan tinker --execute="echo Cache::get(App\Services\SystemHealth::SCHEDULER_HEARTBEAT_KEY);" 2>&1 | Select-Object -Last 1)
$age = try { [int]((Get-Date).ToUniversalTime() - ([datetimeoffset]::Parse($temoin)).UtcDateTime).TotalMinutes } catch { $null }
Write-Host "planificateur : dernier passage il y a $age min"
if ($null -eq $age -or $age -gt 5) { $problemes += 'planificateur arrete' }

Get-WinEvent -FilterHashtable @{ LogName = 'SentinelOne/Operational'; StartTime = $depuis.ToLocalTime() } -ErrorAction SilentlyContinue |
    ForEach-Object { Write-Host "SentinelOne : $($_.TimeCreated.ToString('HH:mm:ss')) id=$($_.Id) " + (($_.Message -replace '\s+', ' ') -replace '^(.{0,160}).*', '$1') }

try {
    $code = (Invoke-WebRequest 'https://OUA-NM-INTRANET.neremining.com/login' -UseBasicParsing -TimeoutSec 30).StatusCode
} catch { $code = $_.Exception.Response.StatusCode.value__ }
Write-Host "HTTP /login : $code"
if ($code -ne 200) { $problemes += "/login repond $code" }

if ($problemes) { Write-Host ('PROBLEMES : ' + ($problemes -join ' ; ')); exit 1 }
Write-Host 'Verifications OK'

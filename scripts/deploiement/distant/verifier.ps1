# Controles apres mise en production. __DEPUIS__ est remplace par deployer.sh (heure locale du serveur, HH:mm).
Set-Location 'C:\inetpub\wwwroot\itsm-nere-mining'
$env:OPENSSL_CONF = 'C:\PHP\extras\ssl\openssl.cnf'
$depuis = [datetime]::ParseExact((Get-Date -Format 'yyyy-MM-dd') + ' __DEPUIS__', 'yyyy-MM-dd HH:mm', $null)
"commit : " + (git log --oneline -1)
"vues : " + ((& C:\PHP\php.exe artisan view:cache 2>&1) -join ' ').Trim()
"cache des routes : " + (Test-Path 'bootstrap\cache\routes-v7.php')
"erreurs Laravel depuis $($depuis.ToString('HH:mm')) :"
$log = "storage\logs\laravel-$((Get-Date).ToString('yyyy-MM-dd')).log"
if (Test-Path $log) {
    Get-Content $log | Where-Object { $_ -match '^\[(\d{4}-\d\d-\d\d \d\d:\d\d:\d\d)\] production\.(ERROR|CRITICAL)' -and [datetime]$Matches[1] -ge $depuis } |
        Select-Object -Last 3 | ForEach-Object { '  ' + $_.Substring(0, [Math]::Min(220, $_.Length)) }
}
# Le code de retour Windows de la tache varie (instance en cours, passage ignore) : le temoin ecrit
# par le planificateur chaque minute dit s'il tourne vraiment.
$temoin = (& C:\PHP\php.exe artisan tinker --execute="echo Cache::get(App\Services\SystemHealth::SCHEDULER_HEARTBEAT_KEY);" 2>&1 | Select-Object -Last 1)
$age = try { [int]((Get-Date).ToUniversalTime() - ([datetimeoffset]::Parse($temoin)).UtcDateTime).TotalMinutes } catch { $null }
"planificateur : dernier passage il y a $age min " + $(if ($null -ne $age -and $age -le 5) { '(OK)' } else { '(ANORMAL : plus de 5 min)' })
"SentinelOne depuis $($depuis.ToString('HH:mm')) :"
Get-WinEvent -FilterHashtable @{ LogName = 'SentinelOne/Operational'; StartTime = $depuis } -ErrorAction SilentlyContinue |
    ForEach-Object { "  $($_.TimeCreated.ToString('HH:mm:ss')) id=$($_.Id) " + (($_.Message -replace '\s+', ' ') -replace '^(.{0,160}).*', '$1') }
"fichiers suivis supprimes : " + ((git status --porcelain | Where-Object { $_ -match '^ D|^D ' }) -join ' ; ')

<#
    Installe sur OUA-NM-INTRANET la tache qui execute les restaurations demandees depuis l'intranet.
    A lancer dans PowerShell en administrateur :
        powershell -ExecutionPolicy Bypass -File C:\inetpub\wwwroot\itsm-nere-mining\scripts\sauvegarde\Installer-Restauration-Intranet.ps1

    Cree la tache 'NERE - Restauration intranet' (SYSTEM, chaque minute) qui lance
    Traiter-Restauration-Intranet.ps1 depuis le depot (mis a jour a chaque deploiement).
#>
#Requires -RunAsAdministrator
param(
    [string]$App = 'C:\inetpub\wwwroot\itsm-nere-mining',
    [string]$Destination = 'C:\Backups\ITSM',
    [string]$Php = 'C:\PHP\php.exe'
)
$ErrorActionPreference = 'Stop'

$nomTache = 'NERE - Restauration intranet'
$script = Join-Path $App 'scripts\sauvegarde\Traiter-Restauration-Intranet.ps1'
foreach ($requis in $script, $Php, $Destination) {
    if (-not (Test-Path -LiteralPath $requis)) { throw "Introuvable : $requis" }
}

$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$script`" -App `"$App`" -Destination `"$Destination`" -Php `"$Php`""
$declencheur = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
# Une restauration en cours n'est jamais doublee (IgnoreNew) ; 2 h au plus.
$reglages = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Hours 2) -MultipleInstances IgnoreNew -StartWhenAvailable
Register-ScheduledTask -TaskName $nomTache -Action $action -Trigger $declencheur -Settings $reglages -User 'SYSTEM' -RunLevel Highest -Force | Out-Null

Start-ScheduledTask -TaskName $nomTache
Start-Sleep -Seconds 10
$inventaire = Join-Path $App 'storage\app\restauration\intranet-archives.json'
Write-Host "Tache '$nomTache' creee (chaque minute, SYSTEM)."
Write-Host ('Liste des archives : ' + $(if (Test-Path $inventaire) { 'ecrite' } else { 'PAS ENCORE ECRITE, verifier la tache' }))

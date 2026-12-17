<#
    Installe sur OUA-NM-WEBSITE la tache qui execute les restaurations du site demandees depuis l'intranet.
    A lancer dans PowerShell en administrateur, depuis un dossier qui contient
    Traiter-Restauration-Site.ps1 et Restaurer-Sauvegarde.ps1 (copie de scripts\sauvegarde\).

    Prerequis : Installer-Etat-Site.ps1 deja lance (jeton dans C:\Scripts\Sauvegarde\etat-site.jeton)
    et C:\Scripts\Sauvegarde\Sauvegarder-Site.ps1 present (sauvegarde de securite avant restauration).

    Cree la tache 'NERE - Restauration site' (SYSTEM, toutes les 2 minutes) et fait un premier passage,
    qui envoie la liste des archives a l'intranet.
#>
#Requires -RunAsAdministrator
param(
    [string]$Empreinte = 'C044B43D23054999374BAF109CBB1678AFC21EFF',
    [string]$App = 'C:\inetpub\wwwroot\nere_website',
    [string]$Php = 'C:\PHP\php.exe'
)
$ErrorActionPreference = 'Stop'

$cible = 'C:\Scripts\Sauvegarde'
$nomTache = 'NERE - Restauration site'

foreach ($requis in (Join-Path $cible 'etat-site.jeton'), (Join-Path $cible 'Sauvegarder-Site.ps1'), $Php, (Join-Path $App 'artisan')) {
    if (-not (Test-Path -LiteralPath $requis)) { throw "Introuvable : $requis" }
}
foreach ($fichier in 'Traiter-Restauration-Site.ps1', 'Restaurer-Sauvegarde.ps1') {
    Copy-Item -Path (Join-Path $PSScriptRoot $fichier) -Destination $cible -Force
}

$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$cible\Traiter-Restauration-Site.ps1`" -Empreinte $Empreinte -App `"$App`" -Php `"$Php`""
$declencheur = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 2)
$reglages = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Hours 2) -MultipleInstances IgnoreNew -StartWhenAvailable
Register-ScheduledTask -TaskName $nomTache -Action $action -Trigger $declencheur -Settings $reglages -User 'SYSTEM' -RunLevel Highest -Force | Out-Null

Start-ScheduledTask -TaskName $nomTache
Start-Sleep -Seconds 15
Write-Host "Tache '$nomTache' creee (toutes les 2 minutes, SYSTEM)."
Write-Host ('Premier passage : ' + (Get-Content (Join-Path $cible 'restauration-site.log') -ErrorAction SilentlyContinue))

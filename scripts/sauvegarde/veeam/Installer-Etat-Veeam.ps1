# Installe sur OUA-NM-SQL l'envoi horaire de l'etat des jobs Veeam a l'intranet.
# A lancer dans PowerShell en administrateur, depuis le dossier qui contient Envoyer-Etat-Veeam.ps1.
# Le jeton est la valeur VEEAM_JETON du .env de l'intranet.
#Requires -RunAsAdministrator
param(
    # Fichier contenant le jeton ; sans ce parametre, le jeton est demande a l'ecran.
    [string]$FichierSource = ''
)
$ErrorActionPreference = 'Stop'

$pwsh = 'C:\Program Files\PowerShell\7\pwsh.exe'
if (-not (Test-Path $pwsh)) { throw "PowerShell 7 introuvable ($pwsh) : il est requis par le module Veeam." }
$cible = 'C:\Scripts\Veeam'
$nomTache = 'NERE - Etat Veeam'

New-Item -ItemType Directory -Force -Path $cible | Out-Null
Copy-Item -Path (Join-Path $PSScriptRoot 'Envoyer-Etat-Veeam.ps1') -Destination $cible -Force

if ($FichierSource) {
    $jeton = (Get-Content -Path $FichierSource -Raw).Trim()
} else {
    $saisie = Read-Host -AsSecureString 'Jeton de l''intranet (coller puis Entree)'
    $jeton = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($saisie)).Trim()
}
if ($jeton.Length -lt 32) { throw 'Jeton trop court : verifier la copie.' }
$fichierJeton = Join-Path $cible 'etat-veeam.jeton'
Set-Content -Path $fichierJeton -Value $jeton -NoNewline -Encoding ASCII
$acl = New-Object Security.AccessControl.FileSecurity
$acl.SetAccessRuleProtection($true, $false)
foreach ($compte in 'NT AUTHORITY\SYSTEM', 'BUILTIN\Administrators') {
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($compte, 'FullControl', 'Allow')))
}
Set-Acl -Path $fichierJeton -AclObject $acl

$action = New-ScheduledTaskAction -Execute $pwsh -Argument "-NoProfile -NonInteractive -ExecutionPolicy Bypass -File `"$cible\Envoyer-Etat-Veeam.ps1`""
$declencheur = New-ScheduledTaskTrigger -Once -At (Get-Date).Date.AddMinutes(25) -RepetitionInterval (New-TimeSpan -Hours 1)
$reglages = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Minutes 10) -StartWhenAvailable
Register-ScheduledTask -TaskName $nomTache -Action $action -Trigger $declencheur -Settings $reglages -User 'SYSTEM' -RunLevel Highest -Force | Out-Null
Write-Host "Tache '$nomTache' creee (toutes les heures, a h25)."

Start-ScheduledTask -TaskName $nomTache
$journal = Join-Path $cible 'etat-veeam.log'
$limite = (Get-Date).AddMinutes(3)
do { Start-Sleep 3 } while ((Get-Date) -lt $limite -and (Get-ScheduledTask -TaskName $nomTache).State -eq 'Running')
if (Test-Path $journal) { Write-Host ('Premier envoi : ' + (Get-Content $journal)) } else { Write-Host 'Premier envoi : aucun journal, voir la tache planifiee.' }

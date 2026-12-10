<#
    Installe sur OUA-NM-WEBSITE l'envoi horaire de l'etat de la sauvegarde du site a l'intranet.
    A lancer dans PowerShell en administrateur, depuis le dossier qui contient Envoyer-Etat-Site.ps1.

    - copie Envoyer-Etat-Site.ps1 dans C:\Scripts\Sauvegarde ;
    - demande le jeton (fourni par l'administrateur de l'intranet) et l'enregistre
      dans etat-site.jeton, lisible seulement par SYSTEM et les administrateurs ;
    - cree la tache 'NERE - Etat sauvegarde site', toutes les heures, sous SYSTEM ;
    - lance un premier envoi et affiche le resultat.
#>
#Requires -RunAsAdministrator
param(
    # Empreinte du certificat HTTPS auto-signe de l'intranet (voir docs/SAUVEGARDE.md).
    [string]$Empreinte = 'C044B43D23054999374BAF109CBB1678AFC21EFF',
    # Fichier contenant le jeton ; sans ce parametre, le jeton est demande a l'ecran.
    [string]$FichierSource = ''
)
$ErrorActionPreference = 'Stop'

$cible = 'C:\Scripts\Sauvegarde'
$nomTache = 'NERE - Etat sauvegarde site'

New-Item -ItemType Directory -Force -Path $cible | Out-Null
Copy-Item -Path (Join-Path $PSScriptRoot 'Envoyer-Etat-Site.ps1') -Destination $cible -Force

$fichierJeton = Join-Path $cible 'etat-site.jeton'
if ($FichierSource) {
    $jeton = (Get-Content -Path $FichierSource -Raw).Trim()
} else {
    $saisie = Read-Host -AsSecureString 'Jeton de l''intranet (coller puis Entree)'
    $jeton = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($saisie)).Trim()
}
if ($jeton.Length -lt 32) { throw 'Jeton trop court : verifier la copie.' }
Set-Content -Path $fichierJeton -Value $jeton -NoNewline -Encoding ASCII

$acl = New-Object Security.AccessControl.FileSecurity
$acl.SetAccessRuleProtection($true, $false)
foreach ($compte in 'NT AUTHORITY\SYSTEM', 'BUILTIN\Administrators') {
    $acl.AddAccessRule((New-Object Security.AccessControl.FileSystemAccessRule($compte, 'FullControl', 'Allow')))
}
Set-Acl -Path $fichierJeton -AclObject $acl

$action = New-ScheduledTaskAction -Execute 'powershell.exe' -Argument "-NoProfile -ExecutionPolicy Bypass -File `"$cible\Envoyer-Etat-Site.ps1`" -Empreinte $Empreinte"
$declencheur = New-ScheduledTaskTrigger -Once -At (Get-Date).Date.AddMinutes(20) -RepetitionInterval (New-TimeSpan -Hours 1)
$reglages = New-ScheduledTaskSettingsSet -ExecutionTimeLimit (New-TimeSpan -Minutes 5) -StartWhenAvailable
Register-ScheduledTask -TaskName $nomTache -Action $action -Trigger $declencheur -Settings $reglages -User 'SYSTEM' -RunLevel Highest -Force | Out-Null

Start-ScheduledTask -TaskName $nomTache
Start-Sleep -Seconds 15
Write-Host "Tache '$nomTache' creee (toutes les heures, a h20)."
Write-Host ('Premier envoi : ' + (Get-Content (Join-Path $cible 'etat-site.log') -ErrorAction SilentlyContinue))

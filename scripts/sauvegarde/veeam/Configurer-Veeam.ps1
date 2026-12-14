# Enregistre dans le .env de l'intranet le compte Veeam en lecture seule (role "Veeam Backup Viewer")
# puis fait un premier releve des jobs. A lancer sur OUA-NM-INTRANET, dans PowerShell en administrateur.
# Le mot de passe est saisi a l'ecran et n'est jamais affiche.
#Requires -RunAsAdministrator
param(
    [string]$Application = 'C:\inetpub\wwwroot\itsm-nere-mining',
    [string]$Url = 'https://OUA-NM-SQL.neremining.com:9419',
    # Certificat auto-signe du serveur Veeam (depose au deploiement).
    [string]$Certificat = 'C:\inetpub\wwwroot\itsm-nere-mining\storage\app\veeam-certificat.pem'
)
$ErrorActionPreference = 'Stop'

$fichierEnv = Join-Path $Application '.env'
if (-not (Test-Path $Certificat)) { throw "Certificat Veeam introuvable : $Certificat" }

$utilisateur = (Read-Host 'Compte Veeam en lecture seule (ex. OUA-NM-SQL\veeam-lecture)').Trim()
if (-not $utilisateur) { throw 'Compte vide.' }
$saisie = Read-Host -AsSecureString 'Mot de passe de ce compte'
$motDePasse = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($saisie))
if (-not $motDePasse) { throw 'Mot de passe vide.' }
# Valeurs ecrites entre apostrophes dans le .env (lues telles quelles) : pas d'apostrophe possible.
if ($utilisateur.Contains("'") -or $motDePasse.Contains("'")) { throw "L'apostrophe n'est pas acceptee : choisissez un autre mot de passe." }

$copie = "$fichierEnv.avant-veeam-" + (Get-Date -Format 'yyyyMMdd-HHmmss')
Copy-Item $fichierEnv $copie

$valeurs = [ordered]@{
    VEEAM_URL = $Url
    VEEAM_UTILISATEUR = $utilisateur
    VEEAM_MOT_DE_PASSE = $motDePasse
    VEEAM_CERTIFICAT = $Certificat
}
$lignes = @([IO.File]::ReadAllLines($fichierEnv) | Where-Object { $_ -notmatch '^(VEEAM_URL|VEEAM_UTILISATEUR|VEEAM_MOT_DE_PASSE|VEEAM_CERTIFICAT)=' -and $_ -ne '# Veeam Backup & Replication (compte en lecture seule)' })
while ($lignes.Count -and $lignes[-1] -eq '') { $lignes = $lignes[0..($lignes.Count - 2)] }
$lignes += ''
$lignes += '# Veeam Backup & Replication (compte en lecture seule)'
foreach ($cle in $valeurs.Keys) { $lignes += "$cle='$($valeurs[$cle])'" }
[IO.File]::WriteAllLines($fichierEnv, $lignes, (New-Object Text.UTF8Encoding($false)))
$motDePasse = $null

Set-Location $Application
php artisan config:cache | Out-Null
Write-Host "Configuration enregistree (copie du .env : $copie)."
Write-Host 'Premier releve des jobs Veeam (jusqu''a une minute)...'
php artisan intranet:etat-veeam

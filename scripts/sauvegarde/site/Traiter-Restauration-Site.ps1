<#
    Execute sur OUA-NM-WEBSITE les restaurations du site demandees depuis l'intranet.

    Lance toutes les 2 minutes par la tache 'NERE - Restauration site' (SYSTEM), installee par
    Installer-Restauration-Site.ps1. A chaque passage :
    - envoie a l'intranet la liste des archives de -Dossier et recoit la demande en attente ;
    - s'il y en a une : signale le debut, lance Restaurer-Sauvegarde.ps1, puis envoie le resultat
      et le journal.
    Meme jeton et meme certificat que Envoyer-Etat-Site.ps1. Dernier resultat dans restauration-site.log.
#>
param(
    [string]$Dossier = 'C:\Backups\Site',
    [string]$App = 'C:\inetpub\wwwroot\nere_website',
    [string]$Prefixe = 'site',
    # Par defaut Sauvegarder-Site.ps1 et etat-site.jeton a cote de ce script.
    [string]$ScriptSauvegarde = '',
    [string]$Php = 'C:\PHP\php.exe',
    [string]$Url = 'https://OUA-NM-INTRANET.neremining.com/api/sauvegarde-site/restauration',
    [string]$FichierJeton = '',
    [string]$Empreinte = '',
    [int]$ExpirationMinutes = 30
)

$ErrorActionPreference = 'Stop'
# $PSScriptRoot peut etre vide dans les valeurs par defaut des parametres (PowerShell 5.1).
if (-not $ScriptSauvegarde) { $ScriptSauvegarde = Join-Path $PSScriptRoot 'Sauvegarder-Site.ps1' }
if (-not $FichierJeton) { $FichierJeton = Join-Path $PSScriptRoot 'etat-site.jeton' }
$journal = Join-Path $PSScriptRoot 'restauration-site.log'

function Ecrire-Journal([string]$Texte) {
    Set-Content -Path $journal -Value ((Get-Date -Format 'yyyy-MM-dd HH:mm:ss') + ' ' + $Texte) -Encoding UTF8
}

function Envoyer($Etat) {
    $archives = @(Get-ChildItem -LiteralPath $Dossier -Filter "$($Prefixe)_*.zip" -File -ErrorAction SilentlyContinue |
        Sort-Object Name -Descending |
        ForEach-Object { [ordered]@{ nom = $_.Name; taille_mo = [math]::Round($_.Length / 1MB, 1) } })
    $corps = [ordered]@{ archives = $archives }
    if ($Etat) { $corps.etat = $Etat }
    Invoke-RestMethod -Method Post -Uri $Url -ContentType 'application/json; charset=utf-8' `
        -Headers @{ Authorization = "Bearer $jeton"; Accept = 'application/json' } `
        -Body ([Text.Encoding]::UTF8.GetBytes(($corps | ConvertTo-Json -Depth 5 -Compress))) -TimeoutSec 60
}

try {
    $jeton = (Get-Content -Path $FichierJeton -Raw).Trim()
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    if ($Empreinte) {
        $attendue = ($Empreinte -replace '[^0-9A-Fa-f]', '').ToUpperInvariant()
        [Net.ServicePointManager]::ServerCertificateValidationCallback = {
            param($expediteur, $certificat, $chaine, $erreurs)
            $erreurs -eq [Net.Security.SslPolicyErrors]::None -or $certificat.GetCertHashString() -eq $attendue
        }.GetNewClosure()
    }

    $d = (Envoyer $null).demande
    if (-not $d) { Ecrire-Journal 'OK : aucune demande'; exit 0 }

    $etat = [ordered]@{ id = $d.id; statut = 'en_cours'; debut = (Get-Date).ToString('o') }
    if ([datetime]::Parse($d.demande_le) -lt (Get-Date).AddMinutes(-$ExpirationMinutes)) {
        $etat.statut = 'expiree'
        $etat.fin = (Get-Date).ToString('o')
        $etat.journal = @("Demande de plus de $ExpirationMinutes minutes : non executee.")
        Envoyer $etat | Out-Null
        Ecrire-Journal "Demande $($d.id) expiree"
        exit 0
    }
    # Signale la prise en charge : l'intranet retire la demande, elle n'est plus annulable.
    Envoyer $etat | Out-Null

    $arguments = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', (Join-Path $PSScriptRoot 'Restaurer-Sauvegarde.ps1'),
        '-Archive', $d.archive, '-App', $App, '-Destination', $Dossier, '-Prefixe', $Prefixe,
        '-Elements', (@($d.elements) -join ','), '-ScriptSauvegarde', $ScriptSauvegarde, '-Php', $Php)
    if ($d.sauvegarde_avant) { $arguments += '-SauvegardeAvant' }

    $ErrorActionPreference = 'Continue'
    $sortie = @(& powershell.exe @arguments 2>&1 | ForEach-Object { "$_" })
    $code = $LASTEXITCODE
    $ErrorActionPreference = 'Stop'

    $etat.statut = if ($code -eq 0) { 'ok' } else { 'erreur' }
    $etat.fin = (Get-Date).ToString('o')
    $etat.journal = @($sortie | Select-Object -Last 60 | ForEach-Object { if ($_.Length -gt 500) { $_.Substring(0, 500) } else { $_ } })
    Envoyer $etat | Out-Null
    Ecrire-Journal "Restauration $($d.archive) : $($etat.statut)"
    exit $code
} catch {
    Ecrire-Journal ('ERREUR : ' + $_.Exception.Message)
    exit 1
}

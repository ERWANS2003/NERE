<#
    Envoie a l'intranet l'etat de la sauvegarde du site web (a executer sur OUA-NM-WEBSITE).

    - lit la derniere archive <Prefixe>_*.zip du dossier des sauvegardes ;
    - lit le resultat de la tache planifiee de sauvegarde ;
    - envoie le tout en HTTPS a l'intranet, avec le jeton du fichier etat-site.jeton.

    Installe et planifie toutes les heures par Installer-Etat-Site.ps1.
    Dernier resultat ecrit dans etat-site.log, a cote du script.
#>
param(
    [string]$Dossier = 'C:\Backups\Site',
    [string]$Prefixe = 'site',
    [string]$Tache = 'Backup Site Nere Mining',
    [string]$Url = 'https://OUA-NM-INTRANET.neremining.com/api/sauvegarde-site/etat',
    [string]$FichierJeton = (Join-Path $PSScriptRoot 'etat-site.jeton'),
    # Empreinte SHA-1 du certificat HTTPS de l'intranet (auto-signe) : seul ce certificat est accepte
    # en plus des certificats deja reconnus par Windows.
    [string]$Empreinte = ''
)

$ErrorActionPreference = 'Stop'
$journal = Join-Path $PSScriptRoot 'etat-site.log'

function Ecrire-Journal([string]$Texte) {
    Set-Content -Path $journal -Value ((Get-Date -Format 'yyyy-MM-dd HH:mm:ss') + ' ' + $Texte) -Encoding UTF8
}

try {
    $archives = @(Get-ChildItem -Path $Dossier -Filter "$($Prefixe)_*.zip" -File -ErrorAction SilentlyContinue | Sort-Object LastWriteTime -Descending)
    $derniere = $archives | Select-Object -First 1

    $infoTache = Get-ScheduledTask -TaskName $Tache -ErrorAction SilentlyContinue | Get-ScheduledTaskInfo -ErrorAction SilentlyContinue
    $lecteur = Get-PSDrive -Name ((Split-Path $Dossier -Qualifier).TrimEnd(':')) -ErrorAction SilentlyContinue

    $etat = [ordered]@{
        date                     = if ($derniere) { $derniere.LastWriteTime.ToString('o') } else { $null }
        fichier                  = if ($derniere) { $derniere.Name } else { $null }
        taille_mo                = if ($derniere) { [math]::Round($derniere.Length / 1MB, 1) } else { $null }
        nombre                   = $archives.Count
        dossier                  = $Dossier
        tache_resultat           = if ($infoTache) { [int]$infoTache.LastTaskResult } else { $null }
        tache_derniere_execution = if ($infoTache -and $infoTache.LastRunTime.Year -gt 2000) { $infoTache.LastRunTime.ToString('o') } else { $null }
        espace_libre_go          = if ($lecteur) { [math]::Round($lecteur.Free / 1GB, 1) } else { $null }
    }

    $jeton = (Get-Content -Path $FichierJeton -Raw).Trim()
    [Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12
    if ($Empreinte) {
        $attendue = ($Empreinte -replace '[^0-9A-Fa-f]', '').ToUpperInvariant()
        [Net.ServicePointManager]::ServerCertificateValidationCallback = {
            param($expediteur, $certificat, $chaine, $erreurs)
            $erreurs -eq [Net.Security.SslPolicyErrors]::None -or $certificat.GetCertHashString() -eq $attendue
        }.GetNewClosure()
    }
    Invoke-RestMethod -Method Post -Uri $Url -ContentType 'application/json; charset=utf-8' `
        -Headers @{ Authorization = "Bearer $jeton"; Accept = 'application/json' } `
        -Body ([Text.Encoding]::UTF8.GetBytes(($etat | ConvertTo-Json -Compress))) -TimeoutSec 60 | Out-Null

    Ecrire-Journal ("OK : etat envoye (derniere archive : " + $(if ($derniere) { $derniere.Name } else { 'aucune' }) + ", $($archives.Count) archives)")
    exit 0
} catch {
    Ecrire-Journal ("ERREUR : " + $_.Exception.Message)
    exit 1
}

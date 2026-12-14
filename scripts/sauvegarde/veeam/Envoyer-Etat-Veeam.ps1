# Envoie a l'intranet l'etat des jobs Veeam de ce serveur (OUA-NM-SQL), lu avec le module PowerShell
# de Veeam (l'edition Community n'a pas d'API REST). Lance chaque heure par la tache
# "NERE - Etat Veeam" (SYSTEM), avec PowerShell 7 : le module Veeam 13 l'exige.
param(
    [string]$Url = 'https://OUA-NM-INTRANET.neremining.com/api/veeam/etat',
    [string]$FichierJeton = (Join-Path $PSScriptRoot 'etat-veeam.jeton'),
    # Empreinte SHA-1 du certificat HTTPS auto-signe de l'intranet : seul ce certificat est accepte
    # en plus des certificats reconnus par Windows.
    [string]$Empreinte = 'C044B43D23054999374BAF109CBB1678AFC21EFF'
)
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'
$journal = Join-Path $PSScriptRoot 'etat-veeam.log'
function Write-Journal([string]$texte) { "$(Get-Date -Format 'yyyy-MM-dd HH:mm:ss') $texte" | Set-Content -Path $journal -Encoding UTF8 }

try {
    Import-Module Veeam.Backup.PowerShell -WarningAction SilentlyContinue
    # Connexion locale : SYSTEM ne connait pas le certificat de Veeam accepte par la console.
    Connect-VBRServer -Server localhost -ForceAcceptTlsCertificate
    $jobs = @(foreach ($job in Get-VBRJob -WarningAction SilentlyContinue) {
        $session = $job.FindLastSession()
        $enCours = [bool]$job.IsRunning
        $date = $null
        if ($session) {
            $date = if ($session.EndTime -gt [datetime]'2000-01-01') { $session.EndTime } else { $session.CreationTime }
        }
        $prochain = $null
        try { if ($job.ScheduleOptions.NextRun) { $prochain = ([datetime]$job.ScheduleOptions.NextRun).ToString('o') } } catch { }
        $cible = $null
        try { $cible = $job.GetTargetRepository().Name } catch { }
        [ordered]@{
            nom = $job.Name
            type = [string]$job.JobType
            statut = if ($enCours) { 'Running' } elseif (-not $job.IsScheduleEnabled) { 'Disabled' } else { 'Inactive' }
            resultat = if ($enCours) { $null } elseif ($session) { [string]$session.Result } else { 'None' }
            # Heure locale du serveur, envoyee avec son decalage horaire.
            dernier = if ($date) { [datetime]::SpecifyKind($date, 'Local').ToString('o') } else { $null }
            prochain = $prochain
            planifie = [bool]$job.IsScheduleEnabled
            cible = $cible
        }
    })
    Disconnect-VBRServer

    $jeton = (Get-Content -Path $FichierJeton -Raw).Trim()
    Add-Type -TypeDefinition @'
using System;
using System.Net.Http;
using System.Net.Security;
public static class NereClientIntranet
{
    // Certificat recu et erreurs Windows, pour le journal en cas de refus.
    public static string Vu = "";
    public static HttpClient Creer(string empreinte)
    {
        var gestionnaire = new HttpClientHandler();
        gestionnaire.ServerCertificateCustomValidationCallback = (message, certificat, chaine, erreurs) =>
        {
            Vu = (certificat == null ? "aucun certificat" : certificat.Subject + " " + certificat.Thumbprint) + " (" + erreurs + ")";
            return erreurs == SslPolicyErrors.None
                || (certificat != null && string.Equals(certificat.Thumbprint, empreinte, StringComparison.OrdinalIgnoreCase));
        };
        return new HttpClient(gestionnaire) { Timeout = TimeSpan.FromSeconds(60) };
    }
}
'@
    $client = [NereClientIntranet]::Creer($Empreinte)
    $client.DefaultRequestHeaders.Authorization = [System.Net.Http.Headers.AuthenticationHeaderValue]::new('Bearer', $jeton)
    $corps = [System.Net.Http.StringContent]::new((@{ jobs = $jobs } | ConvertTo-Json -Depth 4 -Compress), [Text.Encoding]::UTF8, 'application/json')
    $reponse = $client.PostAsync($Url, $corps).GetAwaiter().GetResult()
    $texte = $reponse.Content.ReadAsStringAsync().GetAwaiter().GetResult()
    if (-not $reponse.IsSuccessStatusCode) { throw "HTTP $([int]$reponse.StatusCode) : $texte" }
    Write-Journal "OK : etat envoye ($($jobs.Count) jobs)"
    exit 0
} catch {
    $erreur = $_.Exception; $messages = @()
    while ($erreur) { $messages += $erreur.Message; $erreur = $erreur.InnerException }
    try { if ([NereClientIntranet]::Vu) { $messages += 'certificat recu : ' + [NereClientIntranet]::Vu } } catch { }
    Write-Journal ("ERREUR : " + ($messages -join ' <- '))
    exit 1
}

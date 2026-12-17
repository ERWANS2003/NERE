<#
.SYNOPSIS
    Execute les restaurations de l'intranet demandees depuis Supervision reseau > Sauvegardes.

.DESCRIPTION
    Lance chaque minute par la tache "NERE - Restauration intranet" (SYSTEM), installee par
    Installer-Restauration-Intranet.ps1. Echange avec l'application par storage\app\restauration :
    - <Prefixe>-archives.json : liste des archives de -Destination (l'application ne peut pas lire ce dossier) ;
    - <Prefixe>-demande.json  : demande deposee par l'application ; ignoree au-dela de 30 minutes ;
    - <Prefixe>-etat.json     : etat et journal de la restauration (en_cours, ok, erreur, expiree).
#>
param(
    [string]$App = 'C:\inetpub\wwwroot\itsm-nere-mining',
    [string]$Destination = 'C:\Backups\ITSM',
    [string]$Prefixe = 'intranet',
    [string]$Php = 'C:\PHP\php.exe',
    [int]$ExpirationMinutes = 30
)

$ErrorActionPreference = 'Stop'
$dossier = Join-Path $App 'storage\app\restauration'
$demande = Join-Path $dossier "$Prefixe-demande.json"
$prise = Join-Path $dossier "$Prefixe-demande.prise"

function Ecrire-Json([string]$Nom, $Objet) {
    [IO.File]::WriteAllText((Join-Path $dossier $Nom), ($Objet | ConvertTo-Json -Depth 5 -Compress), (New-Object Text.UTF8Encoding($false)))
}

function Ecrire-Inventaire {
    $archives = @(Get-ChildItem -LiteralPath $Destination -Filter "${Prefixe}_*.zip" -File -ErrorAction SilentlyContinue |
        Sort-Object Name -Descending |
        ForEach-Object { [ordered]@{ nom = $_.Name; taille_mo = [math]::Round($_.Length / 1MB, 1) } })
    Ecrire-Json "$Prefixe-archives.json" ([ordered]@{ verifie_le = (Get-Date).ToString('o'); archives = $archives })
}

if (-not (Test-Path -LiteralPath $dossier)) { New-Item -ItemType Directory -Path $dossier | Out-Null }
Ecrire-Inventaire

if (-not (Test-Path -LiteralPath $demande)) { exit 0 }
# Prise en charge : une fois renommee, la demande ne peut plus etre annulee depuis l'intranet.
try { Move-Item -LiteralPath $demande -Destination $prise -Force } catch { exit 0 }

$d = [IO.File]::ReadAllText($prise) | ConvertFrom-Json
$etat = [ordered]@{
    id = $d.id; archive = $d.archive; elements = @($d.elements); sauvegarde_avant = [bool]$d.sauvegarde_avant
    demande_par = $d.demande_par; demande_le = $d.demande_le; statut = 'en_cours'; debut = (Get-Date).ToString('o')
}

if ([datetime]::Parse($d.demande_le) -lt (Get-Date).AddMinutes(-$ExpirationMinutes)) {
    $etat.statut = 'expiree'
    $etat.fin = (Get-Date).ToString('o')
    $etat.journal = @("Demande de plus de $ExpirationMinutes minutes : non executee.")
    Ecrire-Json "$Prefixe-etat.json" $etat
    Remove-Item -LiteralPath $prise
    exit 0
}

Ecrire-Json "$Prefixe-etat.json" $etat

$arguments = @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', (Join-Path $PSScriptRoot 'Restaurer-Sauvegarde.ps1'),
    '-Archive', $d.archive, '-App', $App, '-Destination', $Destination, '-Prefixe', $Prefixe,
    '-Elements', (@($d.elements) -join ','), '-Php', $Php)
if ($d.sauvegarde_avant) { $arguments += '-SauvegardeAvant' }

$ErrorActionPreference = 'Continue'
$sortie = @(& powershell.exe @arguments 2>&1 | ForEach-Object { "$_" })
$code = $LASTEXITCODE
$ErrorActionPreference = 'Stop'

$etat.statut = if ($code -eq 0) { 'ok' } else { 'erreur' }
$etat.fin = (Get-Date).ToString('o')
$etat.journal = @($sortie | Select-Object -Last 60 | ForEach-Object { if ($_.Length -gt 500) { $_.Substring(0, 500) } else { $_ } })
Ecrire-Json "$Prefixe-etat.json" $etat
Remove-Item -LiteralPath $prise -ErrorAction SilentlyContinue
Ecrire-Inventaire
exit $code

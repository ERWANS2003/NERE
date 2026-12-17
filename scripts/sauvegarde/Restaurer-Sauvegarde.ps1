<#
.SYNOPSIS
    Restaure une archive de Sauvegarder-Intranet.ps1 (intranet ou site web).

.DESCRIPTION
    Lance par Traiter-Restauration-Intranet.ps1 (intranet) ou site\Traiter-Restauration-Site.ps1
    (site), sous SYSTEM, apres une demande faite dans l'intranet. Peut aussi etre lance a la main
    dans PowerShell en administrateur.
    1. extrait l'archive (avant la sauvegarde de securite, qui peut supprimer les archives anciennes) ;
    2. avec -SauvegardeAvant, sauvegarde l'etat actuel ; en cas d'echec, rien n'est modifie ;
    3. met l'application en maintenance (artisan down) ;
    4. base : pg_restore --clean en une seule transaction (en cas d'erreur, la base reste intacte) ;
       fichiers : storage\app remis depuis l'archive (sans le dossier restauration ni les etats) ;
       env : .env remplace par celui de l'archive, l'actuel garde en .env.avant-restauration-<date> ;
    5. vide puis reconstruit les caches (optimize) et remet l'application en ligne.
    Code de sortie 0 si tout a reussi, 1 sinon. Chaque etape est ecrite sur la sortie.
#>
param(
    [Parameter(Mandatory = $true)][string]$Archive,
    [string]$App = 'C:\inetpub\wwwroot\itsm-nere-mining',
    [string]$Destination = 'C:\Backups\ITSM',
    [string]$Prefixe = 'intranet',
    # Liste separee par des virgules : base, fichiers, env.
    [string]$Elements = 'base,fichiers',
    [switch]$SauvegardeAvant,
    # Par defaut Sauvegarder-Intranet.ps1 a cote de ce script.
    [string]$ScriptSauvegarde = '',
    [string]$Php = 'C:\PHP\php.exe'
)

$ErrorActionPreference = 'Stop'
# $PSScriptRoot peut etre vide dans les valeurs par defaut des parametres (PowerShell 5.1).
if (-not $ScriptSauvegarde) { $ScriptSauvegarde = Join-Path $PSScriptRoot 'Sauvegarder-Intranet.ps1' }
$horodatage = Get-Date -Format 'yyyyMMdd_HHmmss'
$travail = Join-Path $env:TEMP "$Prefixe-restauration-$horodatage"
$artisan = Join-Path $App 'artisan'
$enMaintenance = $false

function Ecrire([string]$Texte) { Write-Output ((Get-Date -Format 'HH:mm:ss') + ' ' + $Texte) }

# Commande externe : sortie et code retour, sans que stderr ne leve d'erreur sous PowerShell 5.1.
function Lancer([string]$Exe, [string[]]$Arguments) {
    $ErrorActionPreference = 'Continue'
    $sortie = & $Exe @Arguments 2>&1 | ForEach-Object { "$_" }
    [pscustomobject]@{ Code = $LASTEXITCODE; Sortie = (@($sortie) -join "`n").Trim() }
}

try {
    $liste = @($Elements -split ',' | ForEach-Object { $_.Trim() } | Where-Object { $_ -in 'base', 'fichiers', 'env' } | Select-Object -Unique)
    if ($liste.Count -eq 0) { throw 'Aucun element a restaurer (base, fichiers, env).' }
    if ($Archive -notmatch ('^' + [regex]::Escape($Prefixe) + '_\d{8}_\d{6}\.zip$')) { throw "Nom d'archive refuse : $Archive" }
    $chemin = Join-Path $Destination $Archive
    if (-not (Test-Path -LiteralPath $chemin)) { throw "Archive introuvable : $chemin" }
    if (-not (Test-Path -LiteralPath $artisan)) { throw "Application introuvable : $App" }
    if (-not (Test-Path -LiteralPath $Php)) { throw "PHP introuvable : $Php" }
    Ecrire "Restauration de $Archive ($($liste -join ', ')) dans $App"

    Ecrire 'Extraction de l''archive'
    Expand-Archive -LiteralPath $chemin -DestinationPath $travail
    $attendus = @{ base = 'base.dump'; fichiers = 'storage-app'; env = 'env.txt' }
    foreach ($element in $liste) {
        if (-not (Test-Path -LiteralPath (Join-Path $travail $attendus[$element]))) { throw "$($attendus[$element]) absent de l'archive." }
    }

    if ($SauvegardeAvant) {
        Ecrire 'Sauvegarde de securite de l''etat actuel'
        $r = Lancer 'powershell.exe' @('-NoProfile', '-ExecutionPolicy', 'Bypass', '-File', $ScriptSauvegarde, '-App', $App, '-Destination', $Destination, '-Prefixe', $Prefixe)
        if ($r.Code -ne 0) { throw "Sauvegarde de securite en echec, restauration annulee, rien n'a ete modifie : $($r.Sortie)" }
        $securite = Get-ChildItem -LiteralPath $Destination -Filter "${Prefixe}_*.zip" | Sort-Object Name -Descending | Select-Object -First 1
        Ecrire "Sauvegarde de securite : $($securite.Name)"
    }

    Ecrire 'Mise en maintenance'
    $r = Lancer $Php @($artisan, 'down', '--retry=60')
    if ($r.Code -ne 0) { throw "artisan down a echoue : $($r.Sortie)" }
    $enMaintenance = $true

    if ('base' -in $liste) {
        $config = @{}
        foreach ($ligne in [IO.File]::ReadAllLines((Join-Path $App '.env'))) {
            if ($ligne -match '^\s*(DB_[A-Z_]+)\s*=\s*"?(.*?)"?\s*$') { $config[$Matches[1]] = $Matches[2] }
        }
        $pgRestore = Get-ChildItem 'C:\Program Files\PostgreSQL\*\bin\pg_restore.exe' |
            Sort-Object { [int]$_.Directory.Parent.Name } -Descending | Select-Object -First 1
        if (-not $pgRestore) { throw 'pg_restore.exe introuvable dans C:\Program Files\PostgreSQL.' }

        Ecrire "Restauration de la base $($config['DB_DATABASE'])"
        $env:PGPASSWORD = $config['DB_PASSWORD']
        $r = Lancer $pgRestore.FullName @('-h', $config['DB_HOST'], '-p', $config['DB_PORT'], '-U', $config['DB_USERNAME'],
            '-d', $config['DB_DATABASE'], '--clean', '--if-exists', '--no-owner', '--single-transaction', '--exit-on-error',
            (Join-Path $travail 'base.dump'))
        Remove-Item Env:\PGPASSWORD -ErrorAction SilentlyContinue
        if ($r.Code -ne 0) { throw "pg_restore a echoue (base inchangee) : $($r.Sortie)" }
        Ecrire 'Base restauree'
    }

    if ('fichiers' -in $liste) {
        Ecrire 'Remise des fichiers deposes (storage\app)'
        $r = Lancer 'robocopy.exe' @((Join-Path $travail 'storage-app'), (Join-Path $App 'storage\app'), '/E', '/R:2', '/W:2',
            '/XD', 'restauration', '/XF', 'sauvegarde-statut.json', 'sauvegarde-site-statut.json', 'veeam-statut.json', '/NFL', '/NDL', '/NJH', '/NP')
        # robocopy : 0 a 7 = reussi, 8 et plus = erreur.
        if ($r.Code -ge 8) { throw "robocopy a echoue (code $($r.Code)) : $($r.Sortie)" }
        Ecrire 'Fichiers remis'
    }

    if ('env' -in $liste) {
        $ancien = Join-Path $App ".env.avant-restauration-$horodatage"
        Ecrire "Remplacement du .env (actuel garde dans $(Split-Path $ancien -Leaf))"
        if (Test-Path -LiteralPath (Join-Path $App '.env')) { Copy-Item -LiteralPath (Join-Path $App '.env') -Destination $ancien }
        Copy-Item -LiteralPath (Join-Path $travail 'env.txt') -Destination (Join-Path $App '.env') -Force
    }

    Ecrire 'Reconstruction des caches'
    $r = Lancer $Php @($artisan, 'optimize:clear')
    if ($r.Code -ne 0) { throw "artisan optimize:clear a echoue : $($r.Sortie)" }
    # IIS peut tenir bootstrap\cache\services.php verrouille un instant : on reessaie.
    for ($essai = 1; $essai -le 3; $essai++) {
        Remove-Item (Join-Path $App 'bootstrap\cache\*.tmp') -ErrorAction SilentlyContinue
        $r = Lancer $Php @($artisan, 'optimize')
        if ($r.Code -eq 0) { break }
        Start-Sleep -Seconds 5
    }
    if ($r.Code -ne 0) { throw "artisan optimize a echoue (le site peut repondre 500, relancer '$Php $artisan optimize') : $($r.Sortie)" }

    Ecrire 'Restauration terminee'
    $code = 0
}
catch {
    Ecrire ('ERREUR : ' + $_.Exception.Message)
    $code = 1
}
finally {
    Remove-Item Env:\PGPASSWORD -ErrorAction SilentlyContinue
    if ($enMaintenance) {
        $r = Lancer $Php @($artisan, 'up')
        Ecrire $(if ($r.Code -eq 0) { 'Application remise en ligne' } else { "ATTENTION : artisan up a echoue, lancer '$Php $artisan up' : $($r.Sortie)" })
    }
    if (Test-Path -LiteralPath $travail) { Remove-Item -LiteralPath $travail -Recurse -Force -ErrorAction SilentlyContinue }
}
exit $code

<#
.SYNOPSIS
    Sauvegarde nocturne de l'intranet : base PostgreSQL, fichiers deposes
    (storage\app) et .env, dans une archive zip datee.

.DESCRIPTION
    Lance chaque nuit par la tache planifiee "Backup ITSM Nere Mining" (compte SYSTEM).
    - pg_dump au format custom (restaurable avec pg_restore), mot de passe lu
      dans le .env et passe par PGPASSWORD (jamais sur la ligne de commande) ;
    - archive <Prefixe>_AAAAMMJJ_HHmmss.zip dans -Destination ;
    - suppression des archives <Prefixe>_*.zip de plus de -Jours jours ;
    - dossier de destination reserve aux administrateurs et a SYSTEM (le .env
      contient des secrets) ;
    - etat ecrit dans storage\app\sauvegarde-statut.json, affiche sur la page
      "Sante du serveur" de l'admin.
    - avec -Copie (ex. partage reseau \\serveur\sauvegardes\intranet), l'archive
      y est aussi copiee, avec la meme duree de conservation : une panne du
      disque du serveur ne fait alors pas tout perdre.
    Le meme script sauvegarde le site web (serveur OUA-NM-WEBSITE, -Prefixe site).
    Restauration : voir docs/SAUVEGARDE.md.
#>
param(
    [string]$App = 'C:\inetpub\wwwroot\itsm-nere-mining',
    [string]$Destination = 'C:\Backups\ITSM',
    [string]$Copie = '',
    [int]$Jours = 14,
    [string]$Prefixe = 'intranet'
)

$ErrorActionPreference = 'Stop'
$statut = Join-Path $App 'storage\app\sauvegarde-statut.json'
$horodatage = Get-Date -Format 'yyyyMMdd_HHmmss'
$travail = Join-Path $env:TEMP "$Prefixe-sauvegarde-$horodatage"

function Ecrire-Statut([hashtable]$Etat) {
    $Etat.date = (Get-Date).ToString('o')
    [IO.File]::WriteAllText($statut, ($Etat | ConvertTo-Json -Compress), (New-Object Text.UTF8Encoding($false)))
}

try {
    $config = @{}
    foreach ($ligne in [IO.File]::ReadAllLines((Join-Path $App '.env'))) {
        if ($ligne -match '^\s*(DB_[A-Z_]+)\s*=\s*"?(.*?)"?\s*$') { $config[$Matches[1]] = $Matches[2] }
    }

    $pgDump = Get-ChildItem 'C:\Program Files\PostgreSQL\*\bin\pg_dump.exe' |
        Sort-Object { [int]$_.Directory.Parent.Name } -Descending | Select-Object -First 1
    if (-not $pgDump) { throw 'pg_dump.exe introuvable dans C:\Program Files\PostgreSQL.' }

    if (-not (Test-Path $Destination)) { New-Item -ItemType Directory -Path $Destination | Out-Null }
    & icacls.exe $Destination /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' | Out-Null

    New-Item -ItemType Directory -Path $travail | Out-Null
    $env:PGPASSWORD = $config['DB_PASSWORD']
    & $pgDump.FullName -h $config['DB_HOST'] -p $config['DB_PORT'] -U $config['DB_USERNAME'] -F c -f (Join-Path $travail 'base.dump') $config['DB_DATABASE']
    if ($LASTEXITCODE -ne 0) { throw "pg_dump a echoue (code $LASTEXITCODE)." }
    Remove-Item Env:\PGPASSWORD

    Copy-Item (Join-Path $App '.env') (Join-Path $travail 'env.txt')
    $fichiers = Join-Path $App 'storage\app'
    Copy-Item $fichiers (Join-Path $travail 'storage-app') -Recurse
    Remove-Item (Join-Path $travail 'storage-app\sauvegarde-statut.json') -ErrorAction SilentlyContinue
    # Demandes et etats de restauration : propres a ce serveur, a ne jamais remettre.
    Remove-Item (Join-Path $travail 'storage-app\restauration') -Recurse -Force -ErrorAction SilentlyContinue

    $archive = Join-Path $Destination "${Prefixe}_$horodatage.zip"
    Compress-Archive -Path (Join-Path $travail '*') -DestinationPath $archive

    $dossiers = @($Destination)
    if ($Copie) {
        # Le dossier de copie doit exister. Pas de Test-Path ni de creation : sur la racine
        # d'un partage masque (\\serveur\partage$), Test-Path renvoie False et la creation echoue.
        Copy-Item -LiteralPath $archive -Destination (Join-Path $Copie (Split-Path $archive -Leaf))
        $dossiers += $Copie
    }
    foreach ($dossier in $dossiers) {
        Get-ChildItem -LiteralPath $dossier -Filter "${Prefixe}_*.zip" |
            Where-Object LastWriteTime -lt (Get-Date).AddDays(-$Jours) |
            Remove-Item
    }

    Ecrire-Statut @{
        ok = $true
        fichier = $archive
        taille_mo = [math]::Round((Get-Item $archive).Length / 1MB, 1)
        nombre = @(Get-ChildItem $Destination -Filter "${Prefixe}_*.zip").Count
        copie = $Copie
    }
    "Sauvegarde OK : $archive"
}
catch {
    Ecrire-Statut @{ ok = $false; erreur = $_.Exception.Message }
    Write-Error $_.Exception.Message
    exit 1
}
finally {
    Remove-Item Env:\PGPASSWORD -ErrorAction SilentlyContinue
    if (Test-Path $travail) { Remove-Item $travail -Recurse -Force }
}

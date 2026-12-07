<#
.SYNOPSIS
    Mise en production lancee par le runner GitHub Actions sur OUA-NM-INTRANET (compte SYSTEM).

.DESCRIPTION
    Le code vient de GitHub (git fetch, depot public) et le build de l'artefact construit par GitHub :
    le serveur n'a besoin ni de Node ni d'identifiants GitHub.
      1. sauvegarde de la base (tache "Backup ITSM ...", code 0 exige, sinon arret sans rien modifier) ;
      2. avance de l'application jusqu'au commit pousse (fast-forward seulement) ;
      3. migrations ;
      4. remplacement de public\build (l'ancien est garde en public\build-avant-<date>, 5 gardes) ;
      5. vidage du cache des vues et optimize.
#>
param(
    [Parameter(Mandatory)][string]$Build,
    [Parameter(Mandatory)][string]$Commit,
    [string]$App = 'C:\inetpub\wwwroot\itsm-nere-mining'
)
$ErrorActionPreference = 'Stop'
$env:OPENSSL_CONF = 'C:\PHP\extras\ssl\openssl.cnf'
# Le runner tourne sous SYSTEM : le depot appartient a un autre compte, d'ou safe.directory.
$git = @('-c', "safe.directory=$($App -replace '\\', '/')", '-C', $App)
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
function Etape([string]$texte) { Write-Host "==> $texte" }

if (-not (Test-Path (Join-Path $Build 'manifest.json'))) { throw "Build incomplet : $Build\manifest.json absent." }

Etape 'Sauvegarde de la base'
$bk = Get-ScheduledTask | Where-Object { $_.TaskName -like 'Backup ITSM*' } | Select-Object -First 1
if (-not $bk) { throw 'Tache "Backup ITSM ..." introuvable : arret.' }
Start-ScheduledTask -TaskName $bk.TaskName -TaskPath $bk.TaskPath
Start-Sleep 5
while ((Get-ScheduledTask -TaskName $bk.TaskName -TaskPath $bk.TaskPath).State -eq 'Running') { Start-Sleep 5 }
$r = (Get-ScheduledTaskInfo -TaskName $bk.TaskName -TaskPath $bk.TaskPath).LastTaskResult
Write-Host "sauvegarde base : resultat $r"
if ($r -ne 0) { throw 'Sauvegarde en echec : arret, rien n''a ete modifie.' }

Etape "Code : commit $Commit"
& git @git fetch --quiet origin main
if ($LASTEXITCODE -ne 0) { throw 'git fetch origin main en echec.' }
& git @git merge --ff-only --quiet $Commit
if ($LASTEXITCODE -ne 0) { throw 'Avance impossible en fast-forward (modifications locales sur le serveur ?) : arret apres sauvegarde, build inchange.' }
Write-Host ('en production : ' + (& git @git log --oneline -1))

Etape 'Migrations'
& C:\PHP\php.exe "$App\artisan" migrate --force 2>&1 | ForEach-Object { "$_" }
if ($LASTEXITCODE -ne 0) { throw 'Migrations en echec.' }

Etape 'Build'
$nouveau = Join-Path $App 'public\build-nouveau'
if (Test-Path $nouveau) { Remove-Item $nouveau -Recurse -Force }
Copy-Item $Build $nouveau -Recurse
Rename-Item (Join-Path $App 'public\build') "build-avant-$stamp"
Rename-Item $nouveau 'build'
Write-Host "build remplace, ancien : public\build-avant-$stamp"
Get-ChildItem (Join-Path $App 'public') -Directory -Filter 'build-avant-*' | Sort-Object Name -Descending | Select-Object -Skip 5 |
    ForEach-Object { Remove-Item $_.FullName -Recurse -Force; Write-Host "ancien build supprime : $($_.Name)" }

Etape 'Caches'
& C:\PHP\php.exe "$App\artisan" view:clear 2>&1 | Out-Null
& C:\PHP\php.exe "$App\artisan" optimize 2>&1 | ForEach-Object { "$_" }
Write-Host 'ok'

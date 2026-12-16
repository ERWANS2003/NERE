# Mise en production sur OUA-NM-INTRANET, apres envoi et controle de C:\Install\build-nouveau.zip.
#   1. sauvegarde de la base (tache planifiee de sauvegarde, doit finir avec le code 0) ;
#   2. git pull --ff-only de main ;
#   3. migrations ;
#   4. remplacement de public\build (l'ancien est garde en public\build-avant-<date>) ;
#   5. vidage du cache des vues et optimize.
$ErrorActionPreference = 'Stop'
$app = 'C:\inetpub\wwwroot\itsm-nere-mining'
Set-Location $app
$env:OPENSSL_CONF = 'C:\PHP\extras\ssl\openssl.cnf'
$stamp = Get-Date -Format 'yyyyMMdd-HHmmss'
if (-not (Test-Path 'C:\Install\build-nouveau.zip')) { throw 'C:\Install\build-nouveau.zip absent : envoyer le build avant.' }

$bk = Get-ScheduledTask | Where-Object { $_.TaskName -like 'Backup ITSM*' } | Select-Object -First 1
if (-not $bk) { throw 'tache "Backup ITSM ..." introuvable : arret' }
Start-ScheduledTask -TaskName $bk.TaskName -TaskPath $bk.TaskPath
Start-Sleep 5
while ((Get-ScheduledTask -TaskName $bk.TaskName -TaskPath $bk.TaskPath).State -eq 'Running') { Start-Sleep 5 }
$r = (Get-ScheduledTaskInfo -TaskName $bk.TaskName -TaskPath $bk.TaskPath).LastTaskResult
"sauvegarde base ($($bk.TaskName)) : resultat $r"
if ($r -ne 0) { throw 'sauvegarde en echec, arret : rien n''a ete modifie' }

$ErrorActionPreference = 'Continue'
git pull --ff-only origin main 2>&1 | Select-Object -Last 1
"commit en production : " + (git log --oneline -1)

# vendor est gitignore : git pull ne le met pas a jour. On applique composer.lock
# pour que les mises a jour de dependances (securite) prennent effet. --no-dev car
# les dependances de dev ne sont pas installees en production.
$composer = 'C:\ProgramData\ComposerSetup\bin\composer.phar'
$env:COMPOSER_NO_INTERACTION = '1'
& C:\PHP\php.exe $composer install --no-dev --optimize-autoloader --prefer-dist 2>&1 |
    Select-String 'Nothing to install|Package operations|Lock file operations|Installing|Upgrading|Downgrading|Removing|Generating|Problem|Your requirements|does not satisfy|Fatal' |
    ForEach-Object { $_.Line.Trim() }
if ($LASTEXITCODE -ne 0) { throw "composer install a echoue (code $LASTEXITCODE) : vendor peut etre incomplet, arret avant mise en production" }

& C:\PHP\php.exe artisan migrate --force 2>&1 | Select-String 'details|Nothing|DONE|FAIL' | ForEach-Object { $_.Line.Trim() }

$ErrorActionPreference = 'Stop'
Expand-Archive 'C:\Install\build-nouveau.zip' -DestinationPath "$app\public\build-nouveau" -Force
if (-not (Test-Path "$app\public\build-nouveau\manifest.json")) { throw 'manifest.json absent du build : arret' }
Rename-Item "$app\public\build" "build-avant-$stamp"
Rename-Item "$app\public\build-nouveau" 'build'
Remove-Item 'C:\Install\build-nouveau.zip'
"build remplace, ancien : public\build-avant-$stamp"

$ErrorActionPreference = 'Continue'
& C:\PHP\php.exe artisan view:clear 2>&1 | Out-Null
& C:\PHP\php.exe artisan optimize 2>&1 | Out-Null
"ok"

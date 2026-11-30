<#
.SYNOPSIS
    Installe ou met a jour l'interface "Sauvegardes SQL Server" sur le serveur de l'intranet.

.DESCRIPTION
    A lancer depuis ce dossier, dans PowerShell "Executer en tant qu'administrateur".
    Relancer le script met a jour le code sans toucher a la configuration ni aux donnees.
      1. Copie le code dans -Destination.
      2. Cree C:\ProgramData\SauvegardesSQL (config.php + base SQLite), reserve aux
         administrateurs, a SYSTEM et au pool IIS ; genere la cle de chiffrement.
      3. Cree le dossier des .bak et le partage reseau ou les serveurs SQL ecrivent.
      4. Cree le pool et le site IIS (HTTPS avec le certificat de l'intranet si present).
      5. Cree la tache planifiee qui lance les sauvegardes (chaque minute, compte SYSTEM).
    Voir README.md pour les droits a donner cote SQL Server.

.EXAMPLE
    .\Installer-SauvegardesSQL.ps1 -GroupeAutorise 'CN=GG-Admins-IT,OU=Groupes,DC=neremining,DC=com' -ComptesEcriture 'NEREMINING\SRV-SQL01$','NEREMINING\svc-sql'
#>
[CmdletBinding()]
param(
    [string]$Destination = 'C:\inetpub\sauvegardes-sql',
    [string]$DossierSauvegardes = 'D:\SauvegardesSQL',
    [string]$Partage = 'SauvegardesSQL',
    [string]$GroupeAutorise = '',
    # Comptes autorises a ecrire les .bak : comptes de service SQL Server ou comptes ordinateurs (SRV-SQL01$).
    [string[]]$ComptesEcriture = @(),
    [int]$Port = 8444,
    [string]$HostName = 'OUA-NM-INTRANET.neremining.com',
    [string]$Php = '',
    [string]$Sqlcmd = ''
)

$ErrorActionPreference = 'Stop'
$Donnees = 'C:\ProgramData\SauvegardesSQL'
$NomSite = 'Sauvegardes SQL Server'
$Pool = 'SauvegardesSQL'
$Tache = 'Sauvegardes SQL Server'
$Source = $PSScriptRoot

function Etape([string]$texte) { Write-Host "`n==> $texte" -ForegroundColor Cyan }
function Ok([string]$texte) { Write-Host "    OK  $texte" -ForegroundColor Green }
function Attention([string]$texte) { Write-Host "    !!  $texte" -ForegroundColor Yellow }

$identite = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
if (-not $identite.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Lancez ce script dans une console PowerShell ouverte en tant qu''administrateur.'
}
Import-Module WebAdministration

# --- Pre-requis -------------------------------------------------------------
Etape 'Pre-requis'
$siteIntranet = @(Get-Website | Where-Object { $_.physicalPath -like '*itsm-nere-mining*' })[0]
$phpCgi = ''
if ($Php) {
    $phpCgi = Join-Path (Split-Path $Php -Parent) 'php-cgi.exe'
} elseif ($siteIntranet) {
    $handler = Get-WebConfiguration -PSPath "IIS:\Sites\$($siteIntranet.Name)" -Filter 'system.webServer/handlers/add' | Where-Object { $_.path -eq '*.php' } | Select-Object -First 1
    if ($handler) {
        $phpCgi = $handler.scriptProcessor
        $Php = $phpCgi -replace 'php-cgi\.exe$', 'php.exe'
    }
}
if (-not $Php -or -not (Test-Path -LiteralPath $Php) -or -not (Test-Path -LiteralPath $phpCgi)) {
    throw 'PHP introuvable. Precisez -Php "C:\PHP\php.exe" (php-cgi.exe doit etre dans le meme dossier).'
}
$modules = & $Php -m
foreach ($module in 'ldap', 'openssl', 'pdo_sqlite') {
    if ($modules -notcontains $module) { throw "Extension PHP '$module' manquante : activez-la dans php.ini." }
}
Ok "PHP : $Php"

if (-not $Sqlcmd) {
    $Sqlcmd = (Get-Command sqlcmd.exe -ErrorAction SilentlyContinue).Source
}
if (-not $Sqlcmd) {
    $Sqlcmd = @(Get-ChildItem 'C:\Program Files\Microsoft SQL Server' -Recurse -Filter 'SQLCMD.EXE' -ErrorAction SilentlyContinue |
        Sort-Object FullName -Descending | Select-Object -First 1).FullName
}
if ($Sqlcmd) {
    Ok "sqlcmd : $Sqlcmd"
} else {
    $Sqlcmd = 'C:\Program Files\Microsoft SQL Server\Client SDK\ODBC\170\Tools\Binn\SQLCMD.EXE'
    Attention 'sqlcmd introuvable : installez "Microsoft ODBC Driver for SQL Server" puis "Microsoft Command Line Utilities for SQL Server",'
    Attention "puis corrigez 'sqlcmd' dans $Donnees\config.php si le chemin differe de $Sqlcmd."
}

# --- 1. Code ----------------------------------------------------------------
Etape "Copie du code dans $Destination"
foreach ($dossier in 'src', 'bin', 'public') {
    & robocopy.exe (Join-Path $Source $dossier) (Join-Path $Destination $dossier) /MIR /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { throw "Copie de $dossier echouee (robocopy code $LASTEXITCODE)." }
}
Copy-Item (Join-Path $Source 'config.example.php') $Destination -Force
Copy-Item (Join-Path $Source 'README.md') $Destination -Force
Ok 'Code copie'

# --- 2. Donnees et configuration -------------------------------------------
Etape "Donnees : $Donnees"
if (-not (Test-Path "IIS:\AppPools\$Pool")) {
    New-WebAppPool -Name $Pool | Out-Null
}
Set-ItemProperty "IIS:\AppPools\$Pool" -Name managedRuntimeVersion -Value ''
if (-not (Test-Path $Donnees)) { New-Item -ItemType Directory -Path $Donnees | Out-Null }
& icacls.exe $Donnees /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' "IIS AppPool\${Pool}:(OI)(CI)M" | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Droits NTFS impossibles a appliquer sur $Donnees." }
$config = Join-Path $Donnees 'config.php'
if (Test-Path $config) {
    Ok 'config.php deja present : conserve'
} else {
    $cle = New-Object byte[] 32
    [Security.Cryptography.RandomNumberGenerator]::Create().GetBytes($cle)
    $partageUnc = "\\$($env:COMPUTERNAME)\$Partage"
    $valeurs = @{
        'cle' = [Convert]::ToBase64String($cle)
        'dossier_local' = $DossierSauvegardes
        'dossier_partage' = $partageUnc
        'sqlcmd' = $Sqlcmd
    }
    if ($GroupeAutorise) { $valeurs['groupe_autorise'] = $GroupeAutorise }
    $texte = [IO.File]::ReadAllText((Join-Path $Source 'config.example.php'))
    foreach ($cleConfig in $valeurs.Keys) {
        $valeurPhp = "'" + ($valeurs[$cleConfig] -replace '\\', '\\' -replace "'", "\'") + "'"
        $texte = [regex]::Replace($texte, "('$cleConfig' => )'[^'\r\n]*'", { param($m) $m.Groups[1].Value + $valeurPhp })
    }
    [IO.File]::WriteAllText($config, $texte, (New-Object Text.UTF8Encoding($false)))
    Ok 'config.php cree avec une nouvelle cle de chiffrement'
    if (-not $GroupeAutorise) {
        Attention "Indiquez le DN du groupe AD autorise dans 'groupe_autorise' de $config"
    }
}

# --- 3. Dossier des sauvegardes et partage ---------------------------------
Etape "Dossier des sauvegardes : $DossierSauvegardes (partage $Partage)"
if (-not (Test-Path $DossierSauvegardes)) { New-Item -ItemType Directory -Path $DossierSauvegardes | Out-Null }
$droits = @('*S-1-5-32-544:(OI)(CI)F', '*S-1-5-18:(OI)(CI)F')
foreach ($compte in $ComptesEcriture) { $droits += "${compte}:(OI)(CI)M" }
& icacls.exe $DossierSauvegardes /inheritance:r /grant:r @droits | Out-Null
if ($LASTEXITCODE -ne 0) { throw "Droits NTFS impossibles a appliquer sur $DossierSauvegardes (compte inconnu ?)." }
$smb = Get-SmbShare -Name $Partage -ErrorAction SilentlyContinue
if (-not $smb) {
    New-SmbShare -Name $Partage -Path $DossierSauvegardes -FullAccess 'BUILTIN\Administrators' | Out-Null
    Ok "Partage \\$($env:COMPUTERNAME)\$Partage cree"
}
foreach ($compte in $ComptesEcriture) {
    Grant-SmbShareAccess -Name $Partage -AccountName $compte -AccessRight Change -Force | Out-Null
    Ok "Ecriture autorisee pour $compte"
}
if (-not $ComptesEcriture) {
    Attention 'Aucun compte SQL Server autorise a ecrire : voir README.md, section "Droits cote SQL Server".'
}

# --- 4. IIS -----------------------------------------------------------------
Etape "Site IIS '$NomSite' (port $Port)"
$racine = Join-Path $Destination 'public'
$certificat = $null
if ($siteIntranet) {
    $certificat = @(Get-WebBinding -Name $siteIntranet.Name -Protocol https | Where-Object { $_.certificateHash })[0]
}
if (-not (Get-Website -Name $NomSite)) {
    if ($certificat) {
        New-Website -Name $NomSite -PhysicalPath $racine -ApplicationPool $Pool -Port $Port -Ssl -HostHeader $HostName -SslFlags 1 | Out-Null
        (Get-WebBinding -Name $NomSite -Protocol https).AddSslCertificate($certificat.certificateHash, $certificat.certificateStoreName)
        $url = "https://${HostName}:$Port"
    } else {
        New-Website -Name $NomSite -PhysicalPath $racine -ApplicationPool $Pool -Port $Port | Out-Null
        $url = "http://${HostName}:$Port"
        Attention 'Pas de certificat HTTPS sur l''intranet : site en HTTP, les mots de passe AD circulent en clair. Activez HTTPS.'
    }
} else {
    Set-ItemProperty "IIS:\Sites\$NomSite" -Name physicalPath -Value $racine
    $url = "$(@(Get-WebBinding -Name $NomSite)[0].protocol)://${HostName}:$Port"
}
if (-not (Get-WebConfiguration -Filter 'system.webServer/fastCgi/application' | Where-Object { $_.fullPath -eq $phpCgi })) {
    Add-WebConfiguration -Filter 'system.webServer/fastCgi' -Value @{ fullPath = $phpCgi }
}
$filtre = "system.webServer/handlers/add[@name='PHP-SauvegardesSQL']"
if (-not (Get-WebConfiguration -PSPath 'MACHINE/WEBROOT/APPHOST' -Location $NomSite -Filter $filtre)) {
    Add-WebConfigurationProperty -PSPath 'MACHINE/WEBROOT/APPHOST' -Location $NomSite -Filter 'system.webServer/handlers' -Name '.' -AtIndex 0 -Value @{
        name = 'PHP-SauvegardesSQL'; path = '*.php'; verb = 'GET,HEAD,POST'; modules = 'FastCgiModule'
        scriptProcessor = $phpCgi; resourceType = 'File'; requireAccess = 'Script'
    }
}
Set-WebConfigurationProperty -PSPath 'MACHINE/WEBROOT/APPHOST' -Location $NomSite -Filter 'system.webServer/security/access' -Name sslFlags -Value 'None'
$regle = "Sauvegardes SQL - HTTPS ($Port)"
if (-not (Get-NetFirewallRule -DisplayName $regle -ErrorAction SilentlyContinue)) {
    New-NetFirewallRule -DisplayName $regle -Direction Inbound -Protocol TCP -LocalPort $Port -Action Allow | Out-Null
}
Restart-WebAppPool -Name $Pool
Ok $url

# --- 5. Tache planifiee -----------------------------------------------------
Etape "Tache planifiee '$Tache'"
$action = New-ScheduledTaskAction -Execute $Php -Argument "`"$(Join-Path $Destination 'bin\worker.php')`"" -WorkingDirectory $Destination
$declencheur = New-ScheduledTaskTrigger -Once -At (Get-Date).Date -RepetitionInterval (New-TimeSpan -Minutes 1)
$reglages = New-ScheduledTaskSettingsSet -MultipleInstances IgnoreNew -ExecutionTimeLimit ([TimeSpan]::Zero) -StartWhenAvailable
$principal = New-ScheduledTaskPrincipal -UserId 'SYSTEM' -LogonType ServiceAccount -RunLevel Highest
Register-ScheduledTask -TaskName $Tache -Action $action -Trigger $declencheur -Settings $reglages -Principal $principal -Force | Out-Null
Ok 'Execution chaque minute sous SYSTEM'

Write-Host "`nTermine. Interface : $url" -ForegroundColor Green
Write-Host "Configuration : $config" -ForegroundColor DarkGray

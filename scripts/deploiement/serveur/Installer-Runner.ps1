<#
.SYNOPSIS
    Installe le runner GitHub Actions sur OUA-NM-INTRANET pour le deploiement automatique.

.DESCRIPTION
    A lancer UNE FOIS sur le serveur, dans PowerShell "Executer en tant qu'administrateur".
      1. Telecharge la derniere version du runner officiel (github.com/actions/runner) et verifie
         son SHA256 avec celui publie dans les notes de version.
      2. L'installe dans C:\actions-runner (reserve aux administrateurs et a SYSTEM).
      3. L'enregistre sur le depot avec le label "intranet", en service Windows sous SYSTEM.

    Le jeton d'enregistrement se recupere sur GitHub : depot > Settings > Actions > Runners >
    New self-hosted runner (Windows), ligne "--token". Il est valable une heure et ne sert qu'une fois.

    Retour arriere : .\Installer-Runner.ps1 -Desinstaller (demande un jeton de suppression, meme page).

.EXAMPLE
    .\Installer-Runner.ps1
#>
[CmdletBinding()]
param(
    [string]$Depot = 'https://github.com/ERWANS2003/NERE',
    [string]$Dossier = 'C:\actions-runner',
    [switch]$Desinstaller
)
$ErrorActionPreference = 'Stop'
[Net.ServicePointManager]::SecurityProtocol = [Net.SecurityProtocolType]::Tls12

$identite = [Security.Principal.WindowsPrincipal][Security.Principal.WindowsIdentity]::GetCurrent()
if (-not $identite.IsInRole([Security.Principal.WindowsBuiltInRole]::Administrator)) {
    throw 'Lancez ce script dans une console PowerShell ouverte en tant qu''administrateur.'
}

function Lire-Jeton([string]$quoi) {
    $s = Read-Host "Collez le jeton de $quoi (il ne s'affiche pas)" -AsSecureString
    [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR($s))
}

if ($Desinstaller) {
    Set-Location $Dossier
    & .\config.cmd remove --token (Lire-Jeton 'suppression')
    Write-Host 'Runner retire. Le dossier peut etre supprime.' -ForegroundColor Green
    return
}

Write-Host '==> Telechargement du runner' -ForegroundColor Cyan
$version = Invoke-RestMethod 'https://api.github.com/repos/actions/runner/releases/latest' -Headers @{ 'User-Agent' = 'installation-runner' }
$numero = $version.tag_name.TrimStart('v')
$attendu = [regex]::Match($version.body, '<!-- BEGIN SHA win-x64 -->([0-9a-f]{64})<!-- END SHA win-x64 -->').Groups[1].Value
if (-not $attendu) { throw "SHA256 introuvable dans les notes de la version $numero : arret." }
$zip = Join-Path $env:TEMP "actions-runner-win-x64-$numero.zip"
Invoke-WebRequest "https://github.com/actions/runner/releases/download/v$numero/actions-runner-win-x64-$numero.zip" -OutFile $zip -UseBasicParsing
$recu = (Get-FileHash $zip -Algorithm SHA256).Hash.ToLower()
if ($recu -ne $attendu) { Remove-Item $zip; throw "SHA256 different ($recu au lieu de $attendu) : arret." }
Write-Host "    OK  version $numero, SHA256 verifie" -ForegroundColor Green

Write-Host "==> Installation dans $Dossier" -ForegroundColor Cyan
New-Item -ItemType Directory -Force -Path $Dossier | Out-Null
& icacls.exe $Dossier /inheritance:r /grant:r '*S-1-5-32-544:(OI)(CI)F' '*S-1-5-18:(OI)(CI)F' | Out-Null
Expand-Archive $zip -DestinationPath $Dossier -Force
Remove-Item $zip

Write-Host '==> Enregistrement sur GitHub (label intranet, service Windows sous SYSTEM)' -ForegroundColor Cyan
Set-Location $Dossier
& .\config.cmd --unattended --url $Depot --token (Lire-Jeton 'enregistrement') --name $env:COMPUTERNAME --labels intranet `
    --work _work --runasservice --windowslogonaccount 'NT AUTHORITY\SYSTEM' --replace
if ($LASTEXITCODE -ne 0) { throw 'Enregistrement du runner en echec.' }

Get-Service 'actions.runner.*' | ForEach-Object { Write-Host "    OK  service $($_.Name) : $($_.Status)" -ForegroundColor Green }
Write-Host "`nTermine. Le runner apparait sur GitHub : depot > Settings > Actions > Runners." -ForegroundColor Green

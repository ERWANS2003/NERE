# Reconstitue C:\Install\build-nouveau.zip a partir des morceaux base64 envoyes, et affiche son SHA256.
$ErrorActionPreference = 'Stop'
$src = 'C:\Install\build-nouveau.b64'
if (-not (Test-Path $src)) { 'ERREUR : b64 absent'; return }
$b = (Get-Content $src -Raw).Trim()
"longueur $($b.Length)"
[IO.File]::WriteAllBytes('C:\Install\build-nouveau.zip', [Convert]::FromBase64String($b))
"sha256 " + (Get-FileHash 'C:\Install\build-nouveau.zip' -Algorithm SHA256).Hash.ToLower()
Remove-Item $src

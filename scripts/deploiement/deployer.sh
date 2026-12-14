#!/usr/bin/env bash
# Met en production l'intranet sur OUA-NM-INTRANET (voir docs/DEPLOIEMENT.md).
# A lancer depuis la racine du depot, dans Git Bash, sur le poste autorise par le serveur SSH.
#
#   scripts/deploiement/deployer.sh            controles, build, envoi, sauvegarde, mise en production, verifications
#   scripts/deploiement/deployer.sh --verifier seulement les verifications (recompile le cache des vues, rien d'autre)
set -euo pipefail

ICI="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
DISTANT="$ICI/distant.sh"
HOTE="${NERE_SSH_HOTE:-192.168.10.206}"
UTILISATEUR="${NERE_SSH_UTILISATEUR:-KARMADMIN}"
CLE="${NERE_SSH_CLE:-$HOME/.ssh/nere_intranet_ed25519}"
DOMAINE="OUA-NM-INTRANET.neremining.com"
TRAVAIL="$(mktemp -d)"
trap 'rm -rf "$TRAVAIL"' EXIT

etape() { printf '\n==> %s\n' "$*"; }
ssh_cmd() { ssh -i "$CLE" -o BatchMode=yes -o ConnectTimeout=20 "$UTILISATEUR@$HOTE" "$@"; }

verifier() {
    local depuis="$1"
    etape "Verifications (depuis $depuis)"
    sed "s/__DEPUIS__/$depuis/" "$ICI/distant/verifier.ps1" > "$TRAVAIL/verifier.ps1"
    bash "$DISTANT" "$TRAVAIL/verifier.ps1"
    local r="--resolve $DOMAINE:443:$HOTE -s -o /dev/null -w %{http_code} --max-time 30"
    echo "HTTP /login : $(curl $r https://$DOMAINE/login) (attendu 200)"
    echo "HTTP /intranet : $(curl $r https://$DOMAINE/intranet) (attendu 302, redirection vers la connexion)"
}

if [[ "${1:-}" == "--verifier" ]]; then
    verifier "$(date -u +%H:%M)"
    exit 0
fi

etape "Controles du depot"
[[ "$(git rev-parse --abbrev-ref HEAD)" == "main" ]] || { echo "ERREUR : il faut etre sur main."; exit 1; }
git fetch -q origin main
[[ "$(git rev-parse HEAD)" == "$(git rev-parse origin/main)" ]] || { echo "ERREUR : main local differe de origin/main (git push ou git pull d'abord)."; exit 1; }
if [[ -n "$(git status --porcelain --untracked-files=no)" ]]; then
    echo "ATTENTION : modifications locales non committees (elles ne partent pas en production, seul le commit pousse compte) :"
    git status --short --untracked-files=no
fi
echo "commit a deployer : $(git log --oneline -1)"

etape "Build (npm run build)"
npm run build >/dev/null
( cd public/build && powershell -NoProfile -Command "Compress-Archive -Path * -DestinationPath '$(cygpath -w "$TRAVAIL/build.zip")' -Force" )
attendu=$(sha256sum "$TRAVAIL/build.zip" | cut -d' ' -f1)
echo "build.zip : $(stat -c %s "$TRAVAIL/build.zip") octets, sha256 $attendu"

etape "Envoi du build (scp)"
# Un seul transfert : l'envoi en morceaux base64 (une connexion par morceau) etait coupe en cours de route.
ssh_cmd "powershell -NoProfile -Command \"New-Item -ItemType Directory -Force C:\\Install | Out-Null; Remove-Item C:\\Install\\build-nouveau.b64,C:\\Install\\build-nouveau.zip -ErrorAction SilentlyContinue; exit 0\""
scp -i "$CLE" -o BatchMode=yes -o ConnectTimeout=20 "$TRAVAIL/build.zip" "$UTILISATEUR@$HOTE:C:/Install/build-nouveau.zip"
recu=$(ssh_cmd "powershell -NoProfile -Command \"(Get-FileHash C:\\Install\\build-nouveau.zip -Algorithm SHA256).Hash.ToLower()\"" | tr -d '\r' | grep -oE '^[0-9a-f]{64}$' || true)
[[ "$recu" == "$attendu" ]] || { echo "ERREUR : SHA256 different sur le serveur ($recu). Rien n'a ete modifie, relancer."; exit 1; }
echo "SHA256 identique sur le serveur"

depuis=$(date -u +%H:%M)
etape "Sauvegarde de la base puis mise en production"
bash "$DISTANT" "$ICI/distant/deployer.ps1"

sleep 20
verifier "$depuis"

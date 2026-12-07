#!/usr/bin/env bash
# Execute un script PowerShell local sur le serveur de l'intranet, par SSH.
# Usage : scripts/deploiement/distant.sh chemin/script.ps1
# Le script passe en -EncodedCommand (UTF-16LE base64) : aucun probleme de guillemets.
set -euo pipefail

HOTE="${NERE_SSH_HOTE:-192.168.10.206}"
UTILISATEUR="${NERE_SSH_UTILISATEUR:-KARMADMIN}"
CLE="${NERE_SSH_CLE:-$HOME/.ssh/nere_intranet_ed25519}"

script="${1:?Usage : distant.sh script.ps1}"
encode=$(iconv -f UTF-8 -t UTF-16LE "$script" | base64 -w0)
ssh -i "$CLE" -o BatchMode=yes -o ConnectTimeout=20 "$UTILISATEUR@$HOTE" \
    "powershell -NoProfile -NonInteractive -EncodedCommand $encode" 2>&1 \
    | grep -v '^#< CLIXML' | sed 's/<Objs.*//'

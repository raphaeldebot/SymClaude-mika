#!/bin/sh
# Contrôle de l'environnement avant « composer dump-env prod » : échoue si un réglage de production
# est manquant ou dangereux. Lit les variables d'environnement, à défaut le fichier .env.local.
# Usage : APP_SECRET=... DEFAULT_URI=https://... APP_DEBUG=0 sh bin/verifier-prod.sh
set -u

racine=$(cd "$(dirname "$0")/.." && pwd)
fichier="$racine/.env.local"
erreurs=0

# Valeur d'une variable : environnement d'abord, puis .env.local (sans interpréter le fichier).
valeur() {
    eval "courante=\${$1:-}"
    if [ -n "$courante" ]; then printf '%s' "$courante"; return; fi
    [ -f "$fichier" ] || return 0
    sed -n "s/^$1=//p" "$fichier" | tail -n 1 | sed "s/^['\"]//; s/['\"]\$//"
}

echec() { echo "ECHEC : $1" >&2; erreurs=$((erreurs + 1)); }

secret=$(valeur APP_SECRET)
[ "${#secret}" -ge 32 ] || echec "APP_SECRET vide ou trop court (32 caractères minimum ; openssl rand -hex 32)."
[ "$secret" != "bdf634a9d06de1cb72ac5a5d5a774cd1" ] || echec "APP_SECRET est celui de .env.dev (présent dans l'historique git)."

uri=$(valeur DEFAULT_URI)
case "$uri" in https://*) ;; *) echec "DEFAULT_URI doit commencer par https:// (valeur : '$uri').";; esac

debug=$(valeur APP_DEBUG)
[ "$debug" = "0" ] || echec "APP_DEBUG doit valoir 0 (valeur : '$debug')."

paiement=$(valeur PAIEMENT_FACTICE_AUTORISE)
[ "$paiement" != "true" ] || echo "AVERTISSEMENT : PAIEMENT_FACTICE_AUTORISE=true (banque factice active), à confirmer." >&2

if [ "$erreurs" -gt 0 ]; then
    echo "$erreurs problème(s) : ne pas lancer composer dump-env prod." >&2
    exit 1
fi
echo "OK : environnement de production cohérent."

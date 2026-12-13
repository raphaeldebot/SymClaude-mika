#!/usr/bin/env bash
# Mesure reproductible des temps de réponse (TTFB, total, taille) de la boutique.
#
# Pages : /, /catalogue, /produit/{id} (id lu en base), /panier.
# Pour chaque page : N requêtes (20 par défaut) à chaud, médiane et p95 ; puis des
# mesures « à froid » (cache Symfony vidé avant, première requête de chaque page).
#
# Usage (depuis la racine du dépôt, stack lancée : DB_PORT=3307 docker compose up -d) :
#   bin/mesurer-perf.sh [-u URL] [-n NB_REQUETES] [-c NB_FROIDS] [-e ETIQUETTE] [-o FICHIER_CSV]
#
# Variables d'environnement (toutes facultatives) :
#   PERF_URL          URL de base (défaut http://127.0.0.1:8000)
#   PERF_N            requêtes par page à chaud (défaut 20)
#   PERF_FROIDS       nombre de mesures à froid par page (défaut 3 ; 0 = pas de mesure à froid)
#   PERF_CLEAR_CMD    commande qui vide le cache applicatif (défaut : cache:clear --no-warmup dans le
#                     conteneur php de la stack ; à adapter pour un conteneur de test isolé)
#   PERF_PRODUCT_ID   UUID d'un produit (défaut : premier produit lu en base via le conteneur database)
#   PERF_GZIP         1 = envoie Accept-Encoding: gzip (curl --compressed), taille = octets transférés
#   PERF_PAGES        chemins supplémentaires séparés par des espaces (ex. "/connexion")
#
# IMPORTANT : utiliser 127.0.0.1 et non « localhost » : sous Windows, curl met ~210 ms à se connecter à
# localhost (essai IPv6 ::1 puis repli IPv4), ce qui fausse tout (mesuré : connect 210 ms vs 1 ms).
#
# Ne modifie ni le code, ni la configuration, ni la base : lecture seule (le cache est vidé
# seulement si PERF_FROIDS > 0).
set -euo pipefail
export LC_ALL=C

cd "$(dirname "$0")/.."

URL="${PERF_URL:-http://127.0.0.1:8000}"
N="${PERF_N:-20}"
FROIDS="${PERF_FROIDS:-3}"
ETIQUETTE="dev"
CSV=""
while getopts "u:n:c:e:o:h" opt; do
    case "$opt" in
        u) URL="$OPTARG" ;;
        n) N="$OPTARG" ;;
        c) FROIDS="$OPTARG" ;;
        e) ETIQUETTE="$OPTARG" ;;
        o) CSV="$OPTARG" ;;
        *) sed -n '2,22p' "$0"; exit 0 ;;
    esac
done

CLEAR_CMD="${PERF_CLEAR_CMD:-docker compose exec -T php php bin/console cache:clear --no-warmup}"
CURL_OPTS=(-s -o /dev/null)
[ "${PERF_GZIP:-0}" = "1" ] && CURL_OPTS+=(--compressed)

# --- Identifiant produit (UUIDv7 stocké en BINARY(16)) -------------------------------------
if [ -n "${PERF_PRODUCT_ID:-}" ]; then
    PRODUIT="$PERF_PRODUCT_ID"
else
    HEX="$(docker compose exec -T database sh -c \
        'mariadb -N -u"$MARIADB_USER" -p"$MARIADB_PASSWORD" "$MARIADB_DATABASE" -e "SELECT LOWER(HEX(id)) FROM product ORDER BY id LIMIT 1"' | tr -d '\r\n')"
    [ "${#HEX}" -eq 32 ] || { echo "Impossible de lire un identifiant produit en base (PERF_PRODUCT_ID ?)" >&2; exit 1; }
    PRODUIT="${HEX:0:8}-${HEX:8:4}-${HEX:12:4}-${HEX:16:4}-${HEX:20:12}"
fi

PAGES=("/" "/catalogue" "/produit/${PRODUIT}" "/panier")
# shellcheck disable=SC2206
[ -n "${PERF_PAGES:-}" ] && PAGES+=(${PERF_PAGES})

# --- Une requête : « ttfb total taille code » (secondes, secondes, octets, HTTP) ------------
une_requete() {
    # Un échec curl (réponse tronquée, connexion refusée) ne doit pas arrêter le script : il est signalé
    # par un code HTTP « 000 » ou une taille 0 dans la sortie.
    curl "${CURL_OPTS[@]}" -w '%{time_starttransfer} %{time_total} %{size_download} %{http_code}\n' "${URL}$1" \
        || echo "0 0 0 ERR_CURL"
}

# --- Statistiques : médiane et p95 de la colonne $1 d'un fichier --------------------------
stat_col() { # $1 = colonne, $2 = fichier, $3 = facteur (1000 pour passer en ms)
    awk -v c="$1" -v f="$3" '{v[NR]=$c*f} END {
        n=asort(v); m=(n%2)?v[(n+1)/2]:(v[n/2]+v[n/2+1])/2;
        r=int(0.95*n); if (r<0.95*n) r++; if (r<1) r=1;
        print sprintf("%.0f", m), sprintf("%.0f", v[r]), sprintf("%.0f", v[1]), sprintf("%.0f", v[n]) }' "$2"
}

TMP="$(mktemp)"; trap 'rm -f "$TMP"' EXIT
[ -n "$CSV" ] && echo "etiquette,phase,page,ttfb_ms,total_ms,octets,http" > "$CSV"

echo "## Mesures « ${ETIQUETTE} » — ${URL} — $(date '+%Y-%m-%d %H:%M:%S') — gzip=${PERF_GZIP:-0}"
echo

# --- Froid : cache vidé, puis première requête de chaque page ------------------------------
if [ "$FROIDS" -gt 0 ]; then
    echo "### À froid (cache vidé, 1re requête ; ${FROIDS} essais, valeurs en ms : TTFB / total)"
    echo
    echo "| Page | essais (TTFB / total) | HTTP | octets |"
    echo "|---|---|---|---|"
    declare -A RES CODE TAILLE
    for ((i = 1; i <= FROIDS; i++)); do
        $CLEAR_CMD > /dev/null 2>&1 || { echo "Échec de PERF_CLEAR_CMD" >&2; exit 1; }
        for p in "${PAGES[@]}"; do
            read -r t1 t2 sz code < <(une_requete "$p")
            ms1="$(awk -v x="$t1" 'BEGIN{printf "%.0f", x*1000}')"; ms2="$(awk -v x="$t2" 'BEGIN{printf "%.0f", x*1000}')"
            RES[$p]+="${ms1}/${ms2}  "; CODE[$p]="$code"; TAILLE[$p]="$sz"
            [ -n "$CSV" ] && echo "${ETIQUETTE},froid,${p},${ms1},${ms2},${sz},${code}" >> "$CSV"
        done
    done
    for p in "${PAGES[@]}"; do
        echo "| \`${p}\` | ${RES[$p]} | ${CODE[$p]} | ${TAILLE[$p]} |"
    done
    echo
fi

# --- Chaud : 2 requêtes d'échauffement écartées, puis N mesurées ---------------------------
echo "### À chaud (${N} requêtes par page après 2 d'échauffement ; ms)"
echo
echo "| Page | HTTP | octets | TTFB médiane | TTFB p95 | total médiane | total p95 | total min | total max |"
echo "|---|---|---|---|---|---|---|---|---|"
for p in "${PAGES[@]}"; do
    une_requete "$p" > /dev/null; une_requete "$p" > /dev/null
    : > "$TMP"
    for ((i = 1; i <= N; i++)); do
        une_requete "$p" >> "$TMP"
    done
    read -r m1 p1 _ _ < <(stat_col 1 "$TMP" 1000)
    read -r m2 p2 mn mx < <(stat_col 2 "$TMP" 1000)
    code="$(tail -n1 "$TMP" | awk '{print $4}')"; sz="$(tail -n1 "$TMP" | awk '{print $3}')"
    echo "| \`${p}\` | ${code} | ${sz} | ${m1} | ${p1} | ${m2} | ${p2} | ${mn} | ${mx} |"
    if [ -n "$CSV" ]; then
        awk -v e="$ETIQUETTE" -v p="$p" '{printf "%s,chaud,%s,%.0f,%.0f,%s,%s\n", e, p, $1*1000, $2*1000, $3, $4}' "$TMP" >> "$CSV"
    fi
done
echo

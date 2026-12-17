#!/bin/bash
# Test de non-régression de la v1.
#   ./tests/v1.sh ref   -> enregistre les réponses de référence (tests/ref/v1/)
#   ./tests/v1.sh       -> relance les appels et compare avec la référence (diff)

BASE="${BASE:-http://localhost:8000/api/v1}"
DIR="$(cd "$(dirname "$0")" && pwd)"
REF="$DIR/ref/v1"
OUT="$DIR/out/v1"
MODE="${1:-compare}"
DEST="$OUT"
[ "$MODE" = "ref" ] && DEST="$REF"

rm -rf "$DEST"
mkdir -p "$DEST"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

ID=""

# Remplace l'id de la commande de test par "ID" (il change à chaque exécution)
normaliser() {
  if [ -n "$ID" ]; then
    sed "s#\"id\":$ID#\"id\":ID#g; s#/commandes/$ID#/commandes/ID#g"
  else
    cat
  fi
}

# appel <nom> <méthode> <chemin> [corps JSON]
appel() {
  local nom="$1" methode="$2" chemin="$3" corps="${4:-}"
  local args=(-s -X "$methode" -D "$TMP/entetes" -o "$TMP/corps" -w "%{http_code}")
  [ -n "$corps" ] && args+=(-H "Content-Type: application/json" -d "$corps")

  local code
  code=$(curl "${args[@]}" "$BASE$chemin")

  local loc
  loc=$(grep -i '^Location:' "$TMP/entetes" | tr -d '\r' | sed 's/^[Ll]ocation: *//')
  [ -n "$loc" ] && ID="${loc##*/}"

  {
    echo "HTTP $code"
    grep -i '^Content-Type:' "$TMP/entetes" | tr -d '\r'
    [ -n "$loc" ] && echo "Location: $loc"
    cat "$TMP/corps"
    echo
  } | normaliser > "$DEST/$nom.txt"
}

appel 01_liste               GET    /commandes
appel 02_creation            POST   /commandes '{"client":"Test","total":1000,"statut":"draft","date":"2026-12-15"}'
appel 03_lecture             GET    "/commandes/$ID"
appel 04_modification        PUT    "/commandes/$ID" '{"client":"Test 2","total":2000,"statut":"validated"}'
appel 05_validation_400      POST   /commandes '{"client":"","total":-5,"statut":"payee"}'
appel 06_json_invalide_400   POST   /commandes 'pas du json'
appel 07_introuvable_404     GET    /commandes/99999
appel 08_suppression_204     DELETE "/commandes/$ID"
appel 09_suppression_404     DELETE "/commandes/$ID"
appel 10_route_inconnue_404  GET    /inconnu

if [ "$MODE" = "ref" ]; then
  echo "Références enregistrées dans $REF"
  exit 0
fi

if [ ! -d "$REF" ]; then
  echo "Pas de référence : lance d'abord ./tests/v1.sh ref"
  exit 2
fi

if diff -r "$REF" "$OUT"; then
  echo "OK : la v1 est identique à la référence."
else
  echo "ÉCHEC : la v1 a changé."
  exit 1
fi
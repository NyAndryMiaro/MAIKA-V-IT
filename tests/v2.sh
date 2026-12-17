#!/bin/bash
# Tests de la v2 : code HTTP attendu + extrait attendu dans le corps.

BASE="${BASE:-http://localhost:8000/api/v2}"
TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT
OK=0
KO=0
ID=""

# verifier <libellé> <code attendu> <extrait du corps ("" = ignoré>> <méthode> <chemin> [corps JSON]
verifier() {
  local libelle="$1" attendu="$2" motif="$3" methode="$4" chemin="$5" corps="${6:-}"
  local args=(-s -X "$methode" -D "$TMP/entetes" -o "$TMP/corps" -w "%{http_code}")
  [ -n "$corps" ] && args+=(-H "Content-Type: application/json" -d "$corps")

  local code
  code=$(curl "${args[@]}" "$BASE$chemin")

  local loc
  loc=$(grep -i '^Location:' "$TMP/entetes" | tr -d '\r' | sed 's/^[Ll]ocation: *//')
  [ -n "$loc" ] && ID="${loc##*/}"

  if [ "$code" = "$attendu" ] && { [ -z "$motif" ] || grep -qF -- "$motif" "$TMP/corps"; }; then
    echo "PASS  $libelle  ($code)"
    OK=$((OK + 1))
  else
    echo "FAIL  $libelle  (reçu $code, attendu $attendu, extrait : $motif)"
    echo "      corps : $(cat "$TMP/corps")"
    KO=$((KO + 1))
  fi
}

verifier "Création valide"          201 '"montant":{"valeur":15000,"devise":"MGA"}' POST   /commandes '{"client":"Test v2","montant":{"valeur":15000,"devise":"MGA"},"statut":"draft","date_commande":"2026-12-15"}'
verifier "Lecture d'une commande"   200 '"date_commande":"2026-12-15"'              GET    "/commandes/$ID"
verifier "Liste avec enveloppe"     200 '"meta"'                                     GET    "/commandes?page=1&limite=5"
verifier "Pagination page 2"        200 '"page":2'                                   GET    "/commandes?page=2&limite=1"
verifier "Filtre statut valide"     200 '"statut":"draft"'                           GET    "/commandes?statut=draft"
verifier "Filtre statut invalide"   400 '"code":"VALIDATION"'                        GET    "/commandes?statut=payee"
verifier "Modification valide"      200 '"valeur":20000'                             PUT    "/commandes/$ID" '{"montant":{"valeur":20000,"devise":"MGA"},"statut":"validated"}'
verifier "Modification invalide"    400 '"champs"'                                   PUT    "/commandes/$ID" '{"statut":"payee"}'
verifier "Création invalide"        400 '"champs"'                                   POST   /commandes '{"client":"","statut":"payee","montant":{"valeur":-5,"devise":"MGA"}}'
verifier "JSON invalide"            400 '"code":"JSON_INVALIDE"'                     POST   /commandes 'pas du json'
verifier "Commande introuvable"     404 '"code":"INTROUVABLE"'                       GET    /commandes/99999
verifier "Route inconnue"           404 '"code":"INTROUVABLE"'                       GET    /inconnu
verifier "Suppression"              204 ''                                           DELETE "/commandes/$ID"
verifier "Suppression déjà faite"   404 '"code":"INTROUVABLE"'                       DELETE "/commandes/$ID"

echo
echo "Résultat : $OK réussis, $KO échoués"
[ "$KO" -eq 0 ]
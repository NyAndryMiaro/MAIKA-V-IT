#!/bin/bash
BASE="${BASE:-http://localhost:8000}/api/v2"

curl -i "$BASE/commandes?page=1&limite=5&statut=draft"
curl -i "$BASE/commandes/99999"
curl -i "$BASE/commandes?statut=xyz"
curl -i -X POST "$BASE/commandes" -d '{"client":"","montant":-5}'
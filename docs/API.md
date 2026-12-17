# API Commandes — Documentation

Cette API expose les commandes de l'application MAIKA-V-IT en JSON. Elle existe en deux versions :

- **v1** : version d'origine. Elle est **dépréciée** et sera retirée le 30 juin 2027.
- **v2** : version actuelle, à utiliser pour tout nouveau client.

---

## 1. Généralités

| Élément | Valeur |
|---------|--------|
| Adresse de base | `http://localhost:8000` |
| Format | JSON, en-tête `Content-Type: application/json` |
| Envoi de données | corps JSON + en-tête `Content-Type: application/json` |
| Authentification | aucune pour l'instant |
| Accents | les accents sont encodés en `\uXXXX` dans les réponses (JSON valide) |

### Champs d'une commande

| Champ (base) | Type | Règle |
|--------------|------|-------|
| `id` | entier | généré par la base |
| `client` | texte | obligatoire à la création, non vide |
| `idCustomer` | entier ou `null` | facultatif, référence un client existant |
| `idUser` | entier ou `null` | facultatif, référence un utilisateur existant |
| `date` | texte | format `AAAA-MM-JJ` à l'envoi ; la base garde la date et l'heure si on n'en envoie pas |
| `total` | nombre | supérieur ou égal à 0 |
| `statut` | texte | `draft`, `validated`, `delivered` ou `cancelled` |

### En-têtes de dépréciation (v1 uniquement)

Toutes les réponses de la v1 contiennent :

```
Deprecation: true
Sunset: Wed, 30 Jun 2027 23:59:59 GMT
Link: </api/v2>; rel="successor-version"
```

La v2 n'envoie jamais ces en-têtes.

### Routes inconnues

| URL | Réponse |
|-----|---------|
| `/api/v1/inconnu` ou `/api/v9/...` | `404` `{"erreur":"Route introuvable"}` |
| `/api/v2/inconnu` | `404` `{"erreur":{"code":"INTROUVABLE","message":"Route introuvable"}}` |

---

## 2. API v1

### Routes

| Verbe | Adresse | Description | Codes de retour |
|-------|---------|-------------|-----------------|
| GET | `/api/v1/commandes` | Liste de toutes les commandes | 200 |
| GET | `/api/v1/commandes/{id}` | Une commande | 200, 400, 404 |
| POST | `/api/v1/commandes` | Crée une commande | 201, 400 |
| PUT | `/api/v1/commandes/{id}` | Modifie une commande (champs partiels acceptés) | 200, 400, 404 |
| DELETE | `/api/v1/commandes/{id}` | Supprime une commande | 204, 400, 404 |

Le `400` du `GET` et du `DELETE` correspond à un id égal à 0. Un `400` du `DELETE` peut aussi signaler une commande encore liée à d'autres données.

### Format d'erreur v1

Un simple message :

```json
{ "erreur": "client : obligatoire, total : nombre positif attendu" }
```

### Exemples

**Liste**

```bash
curl -i http://localhost:8000/api/v1/commandes
```

```
HTTP/1.1 200 OK
Content-Type: application/json
Deprecation: true
Sunset: Wed, 30 Jun 2027 23:59:59 GMT
Link: </api/v2>; rel="successor-version"

[{"id":14,"idCustomer":null,"date":"2026-12-16 05:00:39","total":18000,"statut":"draft","idUser":null,"client":"Rakoto"}]
```

Quand il n'y a aucune commande, la réponse est `[]` avec un code `200`.

**Lecture d'une commande**

```bash
curl -i http://localhost:8000/api/v1/commandes/14
```

```
HTTP/1.1 200 OK

{"id":14,"idCustomer":null,"date":"2026-12-16 05:00:39","total":18000,"statut":"draft","idUser":null,"client":"Rakoto"}
```

Commande inexistante :

```bash
curl -i http://localhost:8000/api/v1/commandes/99999
```

```
HTTP/1.1 404 Not Found

{"erreur":"Commande introuvable"}
```

**Création**

```bash
curl -i -X POST http://localhost:8000/api/v1/commandes \
  -H "Content-Type: application/json" \
  -d '{"client":"Rakoto","total":18000,"statut":"draft","date":"2026-12-16"}'
```

```
HTTP/1.1 201 Created
Location: /api/v1/commandes/14

{"id":14,"idCustomer":null,"date":"2026-12-16","total":18000,"statut":"draft","idUser":null,"client":"Rakoto"}
```

Données invalides :

```bash
curl -i -X POST http://localhost:8000/api/v1/commandes \
  -H "Content-Type: application/json" \
  -d '{"client":"","total":-5,"statut":"payee"}'
```

```
HTTP/1.1 400 Bad Request

{"erreur":"client : obligatoire, statut : valeur attendue : draft, validated, delivered, cancelled, total : nombre positif attendu"}
```

Corps qui n'est pas du JSON :

```
HTTP/1.1 400 Bad Request

{"erreur":"Corps JSON invalide"}
```

**Modification**

```bash
curl -i -X PUT http://localhost:8000/api/v1/commandes/14 \
  -H "Content-Type: application/json" \
  -d '{"total":20000,"statut":"validated"}'
```

```
HTTP/1.1 200 OK

{"id":14,"idCustomer":null,"date":"2026-12-16","total":20000,"statut":"validated","idUser":null,"client":"Rakoto"}
```

Les champs absents du corps gardent leur valeur actuelle. Une commande inexistante renvoie `404` `{"erreur":"Commande introuvable"}`, et des données invalides renvoient `400`.

**Suppression**

```bash
curl -i -X DELETE http://localhost:8000/api/v1/commandes/14
```

```
HTTP/1.1 204 No Content
```

La réponse n'a pas de corps. Une deuxième suppression de la même commande renvoie `404` `{"erreur":"Commande introuvable"}`.

---

## 3. API v2

### Routes

| Verbe | Adresse | Description | Codes de retour |
|-------|---------|-------------|-----------------|
| GET | `/api/v2/commandes` | Liste paginée, filtre `?statut=` | 200, 400 |
| GET | `/api/v2/commandes/{id}` | Une commande | 200, 400, 404 |
| POST | `/api/v2/commandes` | Crée une commande | 201, 400 |
| PUT | `/api/v2/commandes/{id}` | Modifie une commande (champs partiels acceptés) | 200, 400, 404 |
| DELETE | `/api/v2/commandes/{id}` | Supprime une commande | 204, 400, 404 |

### Paramètres de la liste

| Paramètre | Valeur par défaut | Règle |
|-----------|-------------------|-------|
| `page` | 1 | entier supérieur ou égal à 1 |
| `limite` | 10 | de 1 à 100 |
| `statut` | aucun | `draft`, `validated`, `delivered` ou `cancelled` ; une autre valeur renvoie `400` |

### Format d'erreur v2

```json
{
  "erreur": {
    "code": "VALIDATION",
    "message": "Données invalides",
    "champs": { "client": "obligatoire" }
  }
}
```

| Code | Signification | Statut HTTP |
|------|---------------|-------------|
| `VALIDATION` | un ou plusieurs champs sont invalides (détail dans `champs`) | 400 |
| `JSON_INVALIDE` | le corps n'est pas du JSON | 400 |
| `ID_INVALIDE` | l'identifiant est invalide | 400 |
| `CONTRAINTE` | une référence ou une contrainte de la base n'est pas respectée | 400 |
| `INTROUVABLE` | commande ou route inexistante | 404 |
| `INTERNE` | erreur du serveur | 500 |

### Exemples

**Liste paginée avec filtre**

```bash
curl -s "http://localhost:8000/api/v2/commandes?page=1&limite=5&statut=draft"
```

```json
{
  "data": [
    {
      "id": 14,
      "client": "Rakoto",
      "idCustomer": null,
      "idUser": null,
      "montant": { "valeur": 18000, "devise": "MGA" },
      "statut": "draft",
      "date_commande": "2026-12-16"
    }
  ],
  "meta": { "page": 1, "limite": 5, "total": 1 }
}
```

`meta.total` compte toutes les commandes qui correspondent au filtre, pas seulement celles de la page.

Statut inconnu :

```bash
curl -i "http://localhost:8000/api/v2/commandes?statut=payee"
```

```
HTTP/1.1 400 Bad Request

{"erreur":{"code":"VALIDATION","message":"Données invalides","champs":{"statut":"valeur attendue : draft, validated, delivered, cancelled"}}}
```

**Lecture d'une commande**

```bash
curl -i http://localhost:8000/api/v2/commandes/14
```

```
HTTP/1.1 200 OK

{"data":{"id":14,"client":"Rakoto","idCustomer":null,"idUser":null,"montant":{"valeur":18000,"devise":"MGA"},"statut":"draft","date_commande":"2026-12-16"}}
```

Commande inexistante :

```
HTTP/1.1 404 Not Found

{"erreur":{"code":"INTROUVABLE","message":"Commande introuvable"}}
```

**Création**

```bash
curl -i -X POST http://localhost:8000/api/v2/commandes \
  -H "Content-Type: application/json" \
  -d '{"client":"Rasoa","montant":{"valeur":20000,"devise":"MGA"},"statut":"draft","date_commande":"2026-12-16"}'
```

```
HTTP/1.1 201 Created
Location: /api/v2/commandes/15

{"data":{"id":15,"client":"Rasoa","idCustomer":null,"idUser":null,"montant":{"valeur":20000,"devise":"MGA"},"statut":"draft","date_commande":"2026-12-16"}}
```

Données invalides :

```bash
curl -i -X POST http://localhost:8000/api/v2/commandes \
  -H "Content-Type: application/json" \
  -d '{"client":"","statut":"payee","montant":{"valeur":-5,"devise":"MGA"}}'
```

```
HTTP/1.1 400 Bad Request

{"erreur":{"code":"VALIDATION","message":"Données invalides","champs":{"client":"obligatoire","statut":"valeur attendue : draft, validated, delivered, cancelled","montant":"objet { valeur positive, devise MGA } attendu"}}}
```

**Modification**

```bash
curl -i -X PUT http://localhost:8000/api/v2/commandes/15 \
  -H "Content-Type: application/json" \
  -d '{"montant":{"valeur":25000,"devise":"MGA"},"statut":"validated"}'
```

```
HTTP/1.1 200 OK

{"data":{"id":15,"client":"Rasoa","idCustomer":null,"idUser":null,"montant":{"valeur":25000,"devise":"MGA"},"statut":"validated","date_commande":"2026-12-16"}}
```

**Suppression**

```bash
curl -i -X DELETE http://localhost:8000/api/v2/commandes/15
```

```
HTTP/1.1 204 No Content
```

La réponse n'a pas de corps. Une deuxième suppression renvoie `404` avec le code `INTROUVABLE`.

---

## 4. Différences entre la v1 et la v2

| # | Changement | v1 | v2 |
|---|------------|----|----|
| 1 | Enveloppe de la réponse | `[ {...}, {...} ]` | `{ "data": [...], "meta": {...} }` |
| 2 | Nom du champ date | `date` (date et heure) | `date_commande` (`AAAA-MM-JJ`) |
| 3 | Forme du montant | `"total": 18000` | `"montant": { "valeur": 18000, "devise": "MGA" }` |
| 4 | Pagination | aucune | `?page=1&limite=10` + `meta` |
| 5 | Filtre | aucun | `?statut=draft` |
| 6 | Format d'erreur | `{ "erreur": "..." }` | `{ "erreur": { "code", "message", "champs" } }` |

Autres différences :

- La v2 enveloppe aussi une commande seule dans `{ "data": {...} }`.
- Les champs `date` et `total` de la v1 s'appellent `date_commande` et `montant` en v2, selon le cahier du TP.
- La liste v2 n'est plus complète par défaut : elle renvoie 10 commandes au maximum.

---

## 5. Calendrier

| Étape | Date |
|-------|------|
| Mise en production de la v2 | 17 décembre 2026 |
| Dépréciation de la v1 (en-tête `Deprecation: true`) | 17 décembre 2026 |
| Retrait de la v1 (en-tête `Sunset`) | 30 juin 2027, 23:59:59 GMT |

Après le retrait, les adresses `/api/v1/...` ne répondront plus.

---

## 6. Migrer un client de la v1 vers la v2

1. Remplacer `/api/v1` par `/api/v2` dans toutes les adresses.
2. Lire les données dans `data` (et `meta` pour la liste), et gérer la pagination : 10 résultats par page par défaut.
3. Remplacer `total` par `montant.valeur` et `date` par `date_commande` (format `AAAA-MM-JJ`, sans l'heure).
4. Envoyer `montant` comme un objet `{ "valeur": ..., "devise": "MGA" }` dans les `POST` et `PUT`.
5. Lire les erreurs dans `erreur.code`, `erreur.message` et `erreur.champs` au lieu d'un simple texte.
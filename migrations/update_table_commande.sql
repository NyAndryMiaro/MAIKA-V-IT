-- Ajoute la colonne "client" (texte) à la table Commande.
-- Les colonnes existantes (id, idCustomer, idUser, date, total, statut) sont conservées.

-- SQLite impose une valeur par défaut pour ajouter une colonne NOT NULL.
-- Le caractère obligatoire est ensuite contrôlé par l'API (400 si "client" est vide).
ALTER TABLE Commande ADD COLUMN client TEXT NOT NULL DEFAULT '';

-- Reprise des données existantes : on copie le nom du client lié, s'il existe.
UPDATE Commande
SET client = COALESCE(
    (SELECT nom FROM Customer WHERE Customer.id = Commande.idCustomer),
    ''
)
WHERE client = '';
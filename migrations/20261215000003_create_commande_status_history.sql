CREATE TABLE IF NOT EXISTS CommandeStatutHistorique (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    idCommande INTEGER NOT NULL,
    ancienStatut TEXT DEFAULT NULL,
    nouveauStatut TEXT NOT NULL,
    idUser INTEGER DEFAULT NULL,
    dateChangement TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_commande_statut_historique_order_date
    ON CommandeStatutHistorique(idCommande, dateChangement, id);

INSERT INTO CommandeStatutHistorique (idCommande, ancienStatut, nouveauStatut, idUser, dateChangement)
SELECT c.id, NULL, c.statut, c.idUser, COALESCE(c.date, CURRENT_TIMESTAMP)
FROM Commande c;
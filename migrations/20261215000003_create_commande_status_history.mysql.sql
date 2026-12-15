CREATE TABLE IF NOT EXISTS CommandeStatutHistorique (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    idCommande BIGINT NOT NULL,
    ancienStatut VARCHAR(20) NULL,
    nouveauStatut VARCHAR(20) NOT NULL,
    idUser BIGINT NULL,
    dateChangement DATETIME NOT NULL,
    INDEX idx_commande_statut_historique_order_date (idCommande, dateChangement, id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO CommandeStatutHistorique (idCommande, ancienStatut, nouveauStatut, idUser, dateChangement)
SELECT c.id, NULL, c.statut, c.idUser, COALESCE(c.date, CURRENT_TIMESTAMP)
FROM Commande c;
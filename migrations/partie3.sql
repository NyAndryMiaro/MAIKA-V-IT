ALTER TABLE Commande ADD COLUMN statut TEXT NOT NULL DEFAULT 'draft'
    CHECK (statut IN ('draft', 'validated', 'delivered', 'cancelled'));
ALTER TABLE Commande ADD COLUMN idUser INTEGER REFERENCES User(id);
ALTER TABLE CommandeLine ADD COLUMN unit_price REAL NOT NULL DEFAULT 0;

-- Anciennes lignes : on fige le prix actuel du produit
UPDATE CommandeLine
SET unit_price = (SELECT prix FROM Product WHERE Product.id = CommandeLine.idProduct);

UPDATE Commande
SET total = (SELECT COALESCE(SUM(unit_price * quantite), 0) FROM CommandeLine WHERE idOrder = Commande.id);
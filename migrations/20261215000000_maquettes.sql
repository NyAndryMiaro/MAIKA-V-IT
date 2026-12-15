-- Champs pour les maquettes (catalogue, comptes, journal d'audit)
ALTER TABLE Product ADD COLUMN description TEXT;
ALTER TABLE Product ADD COLUMN image TEXT;
ALTER TABLE Category ADD COLUMN description TEXT;
ALTER TABLE User ADD COLUMN actif INTEGER NOT NULL DEFAULT 1;
ALTER TABLE User ADD COLUMN derniere_connexion TEXT;

CREATE TABLE IF NOT EXISTS AuditLog (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    idUser INTEGER REFERENCES User(id),
    action TEXT NOT NULL,
    details TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

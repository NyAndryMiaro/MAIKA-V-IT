CREATE TABLE users_new (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    motdepasse TEXT NOT NULL
);

INSERT INTO users_new (id, nom, email, motdepasse)
SELECT id, nom, email, motdepasse FROM User;

DROP TABLE User;

ALTER TABLE users_new RENAME TO User;
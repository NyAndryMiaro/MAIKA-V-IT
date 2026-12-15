PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS User (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    email TEXT NOT NULL UNIQUE,
    motdepasse TEXT NOT NULL,
    email_verified_at TEXT DEFAULT NULL
);

CREATE TABLE IF NOT EXISTS EmailVerification (
    user_id INTEGER PRIMARY KEY REFERENCES User(id) ON DELETE CASCADE,
    target_email TEXT NOT NULL,
    token_hash TEXT NOT NULL,
    expires_at TEXT NOT NULL,
    sent_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_email_verification_token ON EmailVerification(token_hash);

CREATE UNIQUE INDEX IF NOT EXISTS uq_user_email ON User(email);

CREATE TABLE IF NOT EXISTS Role (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    UNIQUE (nom)
);

CREATE TABLE IF NOT EXISTS RoleUser (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    idUser INTEGER NOT NULL REFERENCES User(id),
    idRole INTEGER NOT NULL REFERENCES Role(id)
);

CREATE TABLE IF NOT EXISTS Category (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    UNIQUE (nom)
);

CREATE TABLE IF NOT EXISTS Product (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    idCategorie INTEGER NOT NULL REFERENCES Category(id),
    prix REAL NOT NULL,
    stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0),
    deleted_at TEXT
);

CREATE TABLE IF NOT EXISTS Customer (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    email TEXT NOT NULL,
    deleted_at TEXT
);

CREATE TABLE IF NOT EXISTS Commande (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    idCustomer INTEGER REFERENCES Customer(id),
    idUser INTEGER REFERENCES User(id),
    date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    statut TEXT NOT NULL DEFAULT 'draft' CHECK (statut IN ('draft', 'validated', 'delivered', 'cancelled')),
    total REAL
);

CREATE TABLE IF NOT EXISTS CommandeLine (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    idOrder INTEGER REFERENCES Commande(id),
    idProduct INTEGER REFERENCES Product (id),
    quantite REAL NOT NULL,
    unit_price REAL NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS posts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    title TEXT NOT NULL,
    content TEXT,
    created_at TEXT,
    updated_at TEXT
);
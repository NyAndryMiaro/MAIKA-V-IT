PRAGMA foreign_keys = ON;

INSERT INTO Role (nom) VALUES
('Utilisateur'),
('Gestionnaire'),
('Administrateur');

INSERT INTO User (nom, email, motdepasse, email_verified_at) VALUES
('Rakoto Andry', 'andry.rakoto@example.mg', 'hashed_pass_admin_01', NULL),
('Rasoa Miora', 'miora.rasoa@example.mg', 'hashed_pass_caissier_02', NULL),
('Rabe Toky', 'toky.rabe@example.mg', 'hashed_pass_caissier_03', NULL),
('Alice', 'alice@exemple.com', '$2y$12$Xh8XdzJxutug1xyxuKgnQue9lgmoBd7X/hIKl8HzEymnsAYzLWIoi', NULL),
('Bob', 'bob@exemple.com', '$2y$12$gBAleLuXZeajharFiv/0PuLSz0yl8d9Xur.BwWUPbsrLbb83nZXRS', CURRENT_TIMESTAMP);

INSERT INTO RoleUser (idUser, idRole) VALUES
(1, 1),
(3, 2),
(2, 3),
(
    (SELECT id FROM User WHERE email = 'alice@exemple.com'),
    (SELECT id FROM Role WHERE nom = 'Utilisateur')
),
(
    (SELECT id FROM User WHERE email = 'bob@exemple.com'),
    (SELECT id FROM Role WHERE nom = 'Gestionnaire')
);

INSERT INTO Category (nom) VALUES
('Burger'),
('Boisson');

INSERT INTO Product (nom, idCategorie, prix, stock) VALUES
('Classic Burger', 1, 14000, 50),
('Double Cheese Burger', 1, 19500, 50),
('Spicy Chicken Burger', 1, 16500, 50),
('Eau Minérale 50cl', 2, 2500, 50),
('Soda Cola 33cl', 2, 4500, 50),
('Jus de Gingembre Frais', 2, 5000, 50);

INSERT INTO Customer (nom, email) VALUES
('Hasina Randria', 'hasina.randria@example.mg'),
('Fanja Lalaina', 'fanja.lalaina@example.mg'),
('Koloina Razafy', 'koloina.razafy@example.mg');

INSERT INTO Commande (idCustomer, date, total) VALUES
(1, '2026-12-07 12:15:00', 37000),
(NULL, '2026-12-07 13:05:00', 22000),
(2, '2026-12-08 08:05:00', 26500);

INSERT INTO CommandeLine (idOrder, idProduct, quantite, unit_price) VALUES
(1, 1, 2, 14000),
(1, 5, 2, 4500),
(2, 2, 1, 19500),
(2, 4, 1, 2500),
(3, 3, 1, 16500),
(3, 6, 2, 5000);

UPDATE Commande
SET total = (
    SELECT COALESCE(SUM(unit_price * quantite), 0)
    FROM CommandeLine
    WHERE idOrder = Commande.id
);

INSERT INTO CommandeStatutHistorique (idCommande, ancienStatut, nouveauStatut, idUser, dateChangement)
SELECT c.id, NULL, c.statut, c.idUser, COALESCE(c.date, CURRENT_TIMESTAMP)
FROM Commande c
WHERE NOT EXISTS (
    SELECT 1 FROM CommandeStatutHistorique h
    WHERE h.idCommande = c.id AND h.ancienStatut IS NULL AND h.nouveauStatut = c.statut
);

INSERT INTO posts (title, content, created_at, updated_at) VALUES
('Hello Flight', 'Your first post from the skeleton migration.', datetime('now'), datetime('now')),
('Build something great', 'Inject SimplePdo, use ActiveRecord, render with Twig.', datetime('now'), datetime('now'));
PRAGMA foreign_keys = ON;

-- Comptes de démonstration : mot de passe « maika2026 » pour tous.
INSERT INTO Role (nom) VALUES
('Utilisateur'),
('Gestionnaire'),
('Administrateur');

INSERT INTO User (nom, email, motdepasse, actif, derniere_connexion) VALUES
('Rakoto Andry', 'admin@maikavit.mg', '$2y$12$xJ3mJkCQFp6d0Yr/mjjMAuTzXbhSb9wHHktLJe3xIO2BlwNnK6S7G', 1, datetime('now', '-2 hours')),
('Rasoa Miora', 'gestionnaire@maikavit.mg', '$2y$12$xJ3mJkCQFp6d0Yr/mjjMAuTzXbhSb9wHHktLJe3xIO2BlwNnK6S7G', 1, datetime('now', '-4 hours')),
('Rabe Toky', 'toky.salle@maikavit.mg', '$2y$12$xJ3mJkCQFp6d0Yr/mjjMAuTzXbhSb9wHHktLJe3xIO2BlwNnK6S7G', 1, datetime('now', '-1 day')),
('Soa Rabeman', 'soa.caisse@maikavit.mg', '$2y$12$xJ3mJkCQFp6d0Yr/mjjMAuTzXbhSb9wHHktLJe3xIO2BlwNnK6S7G', 1, datetime('now', '-5 hours')),
('Hery Randria', 'hery.serveur@maikavit.mg', '$2y$12$xJ3mJkCQFp6d0Yr/mjjMAuTzXbhSb9wHHktLJe3xIO2BlwNnK6S7G', 0, datetime('now', '-5 days'));

INSERT INTO RoleUser (idUser, idRole) VALUES
(1, 3),
(2, 2),
(3, 1),
(4, 1),
(5, 1);

INSERT INTO Category (id, nom, description) VALUES
(1, 'Burgers', 'Du classique au double steak.'),
(2, 'Poulet croustillant', 'À croquer, à tremper ou à rouler.'),
(3, 'Extras & boissons', 'De quoi compléter le repas.');

INSERT INTO Product (id, nom, idCategorie, prix, stock, description, image) VALUES
(1, 'Le Classic', 1, 8900, 40, 'Steak grillé, cheddar, salade, pickles et sauce maison.', 'images/products/classic.jpg'),
(2, 'Double Smash', 1, 11900, 35, 'Deux steaks smashés, double cheddar et oignons grillés.', 'images/products/double-smash.jpg'),
(3, 'Crispy Burger', 1, 9900, 30, 'Poulet pané, salade croquante et mayonnaise citronnée.', 'images/products/crispy-burger.jpg'),
(4, 'Tenders croustillants', 2, 7500, 25, 'Quatre aiguillettes de poulet panées, avec sauce barbecue.', 'images/products/tenders.jpg'),
(5, 'Wings BBQ', 2, 8500, 20, 'Six ailes de poulet nappées de sauce barbecue fumée.', 'images/products/wings-bbq.jpg'),
(6, 'Wrap crispy', 2, 8900, 18, 'Tortilla grillée, poulet croustillant, crudités et sauce blanche.', 'images/products/wrap-crispy.jpg'),
(7, 'Frites dorées', 3, 3500, 60, 'Frites fines, croustillantes et légèrement salées.', 'images/products/frites-dorees.jpg'),
(8, 'Onion rings', 3, 4500, 22, 'Six rondelles d''oignon panées, sauce au choix.', 'images/products/onion-rings.jpg'),
(9, 'Citronnade', 3, 3900, 50, 'Citronnade fraîche et acidulée, servie sur glace.', 'images/products/citronnade.jpg');

INSERT INTO Customer (nom, email) VALUES
('Hasina Randria', 'hasina.randria@example.mg'),
('Fanja Lalaina', 'fanja.lalaina@example.mg'),
('Koloina Razafy', 'koloina.razafy@example.mg');

INSERT INTO EtatDemande (libelle) VALUES
('En attente'),
('Validée'),
('Refusée'),
('Utilisée');

-- Commandes de démonstration réparties sur les 7 derniers jours
INSERT INTO Commande (idCustomer, idUser, date, statut, total) VALUES
(1, 3, datetime('now', '-6 days', '-2 hours'), 'delivered', 0),
(2, 4, datetime('now', '-5 days', '-3 hours'), 'delivered', 0),
(NULL, 3, datetime('now', '-4 days', '-4 hours'), 'validated', 0),
(3, 4, datetime('now', '-3 days', '-1 hours'), 'delivered', 0),
(1, 3, datetime('now', '-2 days', '-2 hours'), 'validated', 0),
(2, 4, datetime('now', '-1 days', '-3 hours'), 'delivered', 0),
(2, 3, datetime('now', '-5 hours'), 'validated', 0),
(3, 4, datetime('now', '-3 hours'), 'delivered', 0),
(NULL, 3, datetime('now', '-1 hours'), 'draft', 0),
(3, 4, datetime('now', '-25 minutes'), 'validated', 0);

INSERT INTO CommandeLine (idOrder, idProduct, quantite, unit_price) VALUES
(1, 1, 1, 8900), (1, 7, 1, 3500), (1, 9, 1, 3900),
(2, 2, 2, 11900), (2, 5, 1, 8500), (2, 9, 2, 3900),
(3, 3, 1, 9900), (3, 8, 1, 4500), (3, 7, 1, 3500),
(4, 4, 1, 7500), (4, 9, 2, 3900),
(5, 1, 2, 8900), (5, 7, 2, 3500),
(6, 6, 1, 8900), (6, 8, 2, 4500), (6, 9, 1, 3900),
(7, 2, 3, 11900), (7, 7, 2, 3500), (7, 9, 2, 3900),
(8, 3, 1, 9900), (8, 4, 1, 7500), (8, 9, 1, 3900),
(9, 1, 1, 8900), (9, 7, 1, 3500),
(10, 5, 2, 8500), (10, 8, 1, 4500), (10, 2, 1, 11900);

UPDATE Commande
SET total = (
    SELECT COALESCE(SUM(unit_price * quantite), 0)
    FROM CommandeLine
    WHERE idOrder = Commande.id
);

INSERT INTO posts (title, content, created_at, updated_at) VALUES
('Hello Flight', 'Your first post from the skeleton migration.', datetime('now'), datetime('now')),
('Build something great', 'Inject SimplePdo, use ActiveRecord, render with Twig.', datetime('now'), datetime('now'));

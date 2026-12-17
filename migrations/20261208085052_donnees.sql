INSERT INTO Role (nom) VALUES
('Utilisateur'),
('Gestionnaire'),
('Administrateur');

INSERT INTO User (nom, email, motdepasse) VALUES
('Rakoto Andry', 'andry.rakoto@example.mg', 'hashed_pass_admin_01'),
('Rasoa Miora', 'miora.rasoa@example.mg', 'hashed_pass_caissier_02'),
('Rabe Toky', 'toky.rabe@example.mg', 'hashed_pass_caissier_03');

INSERT INTO RoleUser (idUser, idRole) VALUES
(1, 1),
(3, 2),
(2, 3);

INSERT INTO Category (nom) VALUES
('Burger'),
('Boisson');

INSERT INTO Product (nom, idCategorie, prix) VALUES
('Classic Burger', 1, 14000),
('Double Cheese Burger', 1, 19500),
('Spicy Chicken Burger', 1, 16500),
('Eau Minérale 50cl', 2, 2500),
('Soda Cola 33cl', 2, 4500),
('Jus de Gingembre Frais', 2, 5000);

INSERT INTO Customer (nom, email) VALUES
('Hasina Randria', 'hasina.randria@example.mg'),
('Fanja Lalaina', 'fanja.lalaina@example.mg'),
('Koloina Razafy', 'koloina.razafy@example.mg');

INSERT INTO Commande (idCustomer, date, total) VALUES
(1, '2026-12-07 12:15:00', 37000),
(NULL, '2026-12-07 13:05:00', 22000),
(2, '2026-12-08 08:05:00', 26500);

INSERT INTO CommandeLine (idOrder, idProduct, quantite) VALUES
(1, 1, 2),
(1, 5, 2),
(2, 2, 1),
(2, 4, 1),
(3, 3, 1),
(3, 6, 2);
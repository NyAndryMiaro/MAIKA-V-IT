INSERT INTO EtatDemande (libelle) VALUES 
('En attente'),
('Validée'),
('Refusée');

INSERT INTO DemandeReinitialisation (idUser, idEtat) VALUES 
(1, 1),
(2, 1);
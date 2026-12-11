PRAGMA foreign_keys = ON;

INSERT INTO User (nom, email, motdepasse) VALUES 
    ('Alice', 'alice@exemple.com', '$2y$12$Xh8XdzJxutug1xyxuKgnQue9lgmoBd7X/hIKl8HzEymnsAYzLWIoi'),
    ('Bob', 'bob@exemple.com', '$2y$12$gBAleLuXZeajharFiv/0PuLSz0yl8d9Xur.BwWUPbsrLbb83nZXRS');

INSERT INTO RoleUser (idUser, idRole) VALUES 
    (
        (SELECT id FROM User WHERE email = 'alice@exemple.com'),
        (SELECT id FROM Role WHERE nom = 'Utilisateur')
    ),
    (
        (SELECT id FROM User WHERE email = 'bob@exemple.com'),
        (SELECT id FROM Role WHERE nom = 'Gestionnaire')
    );
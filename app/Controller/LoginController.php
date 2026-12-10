<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\User;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class LoginController
{
    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    public function index(): void
    {
        // Déjà connecté : inutile d'afficher le formulaire
        if ($this->session->get('user_id') !== null) {
            $this->app->redirect('/');
            return;
        }

        $inscrit = $this->app->request()->query['inscrit'] ?? null;

        $this->app->render('authentification/login-inscription', [
            'success_message' => $inscrit === '1' ? 'Compte créé, vous pouvez vous connecter.' : null,
        ]);
    }

    public function login(): void
    {
        $data  = $this->app->request()->data;
        $email = trim(mb_strtolower((string) $data->email));
        $mdp   = (string) $data->mdp;

        $user = ($email !== '' && $mdp !== '')
            ? (new User($this->db))->findByEmail($email)
            : null;

        if ($user === null || !password_verify($mdp, (string) $user->motdepasse)) {
            $this->app->response()->status(401);
            $this->app->render('authentification/login-inscription', [
                'login_error' => $email === '' || $mdp === ''
                    ? 'Veuillez remplir tous les champs.'
                    : 'Email ou mot de passe incorrect.',
                'old_login'   => ['email' => $email],
            ]);
            return;
        }

        // Rôle le plus élevé de l'utilisateur (Administrateur > Gestionnaire > Utilisateur)
        $role = $this->db->fetchField(
            'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
             WHERE ru.idUser = ? ORDER BY r.id DESC LIMIT 1',
            [$user->id]
        );

        $this->session->regenerate(true);
        $this->session->set('user_id', (int) $user->id);
        $this->session->set('user_nom', (string) $user->nom);
        $this->session->set('user_role', is_string($role) && $role !== '' ? $role : null);

        $this->app->redirect('/');
    }

    public function logout(): void
    {
        $this->session->clear();
        $this->session->regenerate(true);

        $this->app->redirect('/');
    }
}
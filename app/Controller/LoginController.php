<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\User;
use App\Utils\AuditLogService;
use App\Utils\Csrf;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class LoginController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var AuditLogService */
    private $auditLog;

    /**
    * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session, AuditLogService $auditLog)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->auditLog = $auditLog;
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
            'success_message' => $inscrit === '1' ? 'Compte créé. Vérifiez votre adresse e-mail avant de vous connecter.' : null,
            'csrf_token'      => Csrf::token($this->session),
        ]);
    }

    public function login(): void
    {
        $data  = $this->app->request()->data;
        $email = trim(mb_strtolower((string) ($data['email'] ?? '')));
        $mdp   = (string) ($data['mdp'] ?? '');

        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->app->response()->status(403);
            $this->app->render('authentification/login-inscription', [
                'login_error' => 'Le formulaire a expiré. Veuillez réessayer.',
                'old_login'   => ['email' => $email],
                'csrf_token'  => Csrf::token($this->session),
            ]);
            return;
        }

        $user = ($email !== '' && $mdp !== '')
            ? (new User($this->db))->findByEmail($email)
            : null;

        if ($user === null || !password_verify($mdp, (string) $user->motdepasse)) {
            $this->auditLog->record(
                'login_failed',
                null,
                $user !== null ? (int) $user->id : null,
                $user !== null ? 'User' : null,
                $user !== null ? (int) $user->id : null
            );
            $this->app->response()->status(401);
            $this->app->render('authentification/login-inscription', [
                'login_error' => $email === '' || $mdp === ''
                    ? 'Veuillez remplir tous les champs.'
                    : 'Email ou mot de passe incorrect.',
                'old_login'   => ['email' => $email],
                'csrf_token'  => Csrf::token($this->session),
            ]);
            return;
        }

        if ($user->email_verified_at === null || $user->email_verified_at === '') {
            $this->auditLog->record('login_failed', null, (int) $user->id, 'User', (int) $user->id);
            $this->app->response()->status(403);
            $this->app->render('authentification/login-inscription', [
                'login_error' => 'Veuillez vérifier votre adresse e-mail avant de vous connecter.',
                'old_login'   => ['email' => $email],
                'csrf_token'  => Csrf::token($this->session),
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
        Csrf::renew($this->session);
        $this->session->set('user_id', (int) $user->id);
        $this->session->set('user_nom', (string) $user->nom);
        $this->session->set('user_role', is_string($role) && $role !== '' ? $role : null);

        $this->app->redirect('/');
    }

    public function logout(): void
    {
        $data = $this->app->request()->data;
        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->app->response()->status(403);
            $this->app->render('authentification/login-inscription', [
                'login_error' => 'Le formulaire a expiré. Veuillez réessayer.',
                'csrf_token'  => Csrf::token($this->session),
            ]);
            return;
        }

        $this->session->clear();
        $this->session->regenerate(true);

        $this->app->redirect('/');
    }
}
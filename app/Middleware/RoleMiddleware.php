<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\database\SimplePdo;
use flight\Session;

/**
 * Autorise l'accès uniquement aux rôles listés.
 * À instancier dans routes.php avec la liste des rôles permis.
 */
class RoleMiddleware
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /** @var SimplePdo */
    private $db;

    /** @var string[] */
    private $rolesAutorises;

    /**
    * @param Engine $app
     * @param string[]       $rolesAutorises
     */
    public function __construct(Engine $app, Session $session, SimplePdo $db, array $rolesAutorises)
    {
        $this->app = $app;
        $this->session = $session;
        $this->db = $db;
        $this->rolesAutorises = $rolesAutorises;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        $userId = (int) $this->session->get('user_id');
        $role = $userId > 0 ? $this->db->fetchField(
            'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
             WHERE ru.idUser = ? ORDER BY r.id DESC LIMIT 1',
            [$userId]
        ) : null;

        if (!is_string($role) || !in_array($role, $this->rolesAutorises, true)) {
            $this->app->response()->status(403);
            $this->app->render('erreur/404', [
                'error' => 'Accès refusé : vous n\'avez pas les droits nécessaires pour cette page.',
            ]);
            $this->app->stop();
            return;
        }

        // Une rétrogradation doit prendre effet immédiatement malgré une session déjà ouverte.
        $this->session->set('user_role', $role);
    }
}
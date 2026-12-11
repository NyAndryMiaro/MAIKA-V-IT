<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\Session;

/**
 * Autorise l'accès uniquement aux rôles listés.
 * À instancier dans routes.php avec la liste des rôles permis.
 */
class RoleMiddleware
{
    /** @var Engine<object> */
    private $app;

    /** @var Session */
    private $session;

    /** @var string[] */
    private $rolesAutorises;

    /**
     * @param Engine<object> $app
     * @param string[]       $rolesAutorises
     */
    public function __construct(Engine $app, Session $session, array $rolesAutorises)
    {
        $this->app = $app;
        $this->session = $session;
        $this->rolesAutorises = $rolesAutorises;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        $role = $this->session->get('user_role');

        if (!is_string($role) || !in_array($role, $this->rolesAutorises, true)) {
            $this->app->response()->status(403);
            $this->app->render('erreur/404', [
                'error' => 'Accès refusé : vous n\'avez pas les droits nécessaires pour cette page.',
            ]);
            $this->app->stop(403);
        }
    }
}
<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\database\SimplePdo;
use flight\Session;

/**
 * Exige un utilisateur connecté, sinon renvoie vers /login.
 */
class AuthMiddleware
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /** @var SimplePdo */
    private $db;

    /**
    * @param Engine $app
     */
    public function __construct(Engine $app, Session $session, SimplePdo $db)
    {
        $this->app = $app;
        $this->session = $session;
        $this->db = $db;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        $userId = $this->session->get('user_id');
        if ($userId !== null) {
            $verifiedAt = $this->db->fetchField(
                'SELECT email_verified_at FROM User WHERE id = ?',
                [(int) $userId]
            );
            if ($verifiedAt !== null && $verifiedAt !== false && $verifiedAt !== '') {
                $role = $this->db->fetchField(
                    'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
                     WHERE ru.idUser = ? ORDER BY r.id DESC LIMIT 1',
                    [(int) $userId]
                );
                $this->session->set('user_role', is_string($role) && $role !== '' ? $role : null);
                return;
            }

            $this->session->clear();
            $this->session->regenerate(true);
            $this->session->set('flash_error', 'Veuillez vérifier votre adresse e-mail pour accéder à votre compte.');
        }

        // On envoie l'en-tête puis on arrête tout : le controller ne doit pas s'exécuter
        $base = rtrim((string) $this->app->get('flight.base_url'), '/');
        $this->app->response()->header('Location', $base . '/login');
        $this->app->halt(303);
    }
}
<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\Session;

/**
 * Exige un utilisateur connecté, sinon renvoie vers /login.
 */
class AuthMiddleware
{
    /** @var Engine<object> */
    private $app;

    /** @var Session */
    private $session;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Session $session)
    {
        $this->app = $app;
        $this->session = $session;
    }

    /**
     * @param array<string,mixed> $params
     */
    public function before(array $params): void
    {
        if ($this->session->get('user_id') !== null) {
            return;
        }

        // On envoie l'en-tête puis on arrête tout : le controller ne doit pas s'exécuter
        $base = rtrim((string) $this->app->get('flight.base_url'), '/');
        $this->app->response()->header('Location', $base . '/login');
        $this->app->halt(303);
    }
}
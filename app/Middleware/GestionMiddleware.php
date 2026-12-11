<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\Session;

class GestionMiddleware extends RoleMiddleware
{
    public function __construct(Engine $app, Session $session)
    {
        parent::__construct($app, $session, ['Gestionnaire', 'Administrateur']);
    }
}

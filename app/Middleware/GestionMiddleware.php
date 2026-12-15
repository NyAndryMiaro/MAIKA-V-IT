<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\database\SimplePdo;
use flight\Session;

class GestionMiddleware extends RoleMiddleware
{
    public function __construct(Engine $app, Session $session, SimplePdo $db)
    {
        parent::__construct($app, $session, $db, ['Gestionnaire', 'Administrateur']);
    }
}

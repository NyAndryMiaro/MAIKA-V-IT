<?php

declare(strict_types=1);

namespace App\Middleware;

use flight\Engine;
use flight\database\SimplePdo;
use flight\Session;

class AdminMiddleware extends RoleMiddleware
{
    public function __construct(Engine $app, Session $session, SimplePdo $db)
    {
        parent::__construct($app, $session, $db, ['Administrateur']);
    }
}

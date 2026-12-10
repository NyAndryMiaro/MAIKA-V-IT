<?php

declare(strict_types=1);

namespace App\Controller;

use flight\Engine;

/**
 * Page d'accueil publique.
 */
class HomeController
{
    /** @var Engine<object> */
    private $app;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app)
    {
        $this->app = $app;
    }

    public function index(): void
    {
        $this->app->render('welcome');
    }
}
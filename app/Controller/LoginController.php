<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\User;
use App\Utils\Config;
use flight\database\SimplePdo;
use flight\Engine;

class LoginController
{
    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Config */
    private $config;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, Config $config, SimplePdo $db)
    {
        $this->app = $app;
        $this->config = $config;
        $this->db = $db;
    }

    public function index(): void
    {
        $this->app->render('authentification/login-inscription');
    }

    public function login(): void
    {
        $data = $this->app->request()->data;
        $email = trim(mb_strtolower((string) $data->email));
        $mdp = (string) $data->mdp;

        if ($email === '' || $mdp === '') {
            $this->app->render('authentification/login', [
                'error'      => 'Veuillez remplir tous les champs.',
                'last_email' => $email,
            ]);
            return;
        }

        $userModel = new User($this->db);
        $user = $userModel->findByEmail($email);

        if ($user === null || !password_verify($mdp, (string) $user->motdepasse)) {
            $this->app->render('authentification/login', [
                'error'      => 'Email ou mot de passe incorrect.',
                'last_email' => $email,
            ]);
            return;
        }

        $_SESSION['user_id'] = $user->id;
        $_SESSION['user_nom'] = $user->nom;

        $this->app->redirect('/home');
    }

    public function logout(): void
    {
        unset($_SESSION['user_id'], $_SESSION['user_nom']);

        $this->app->redirect('/');
    }

}
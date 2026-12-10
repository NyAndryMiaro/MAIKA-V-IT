<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\CommandeController;
use App\Controller\HomeController;
use App\Controller\InscriptionController;
use App\Controller\LoginController;
use App\Controller\PostController;
use App\Controller\VisiteurController;
use App\Middleware\AuthMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    // Pages publiques (sans base de données)
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/home', [HomeController::class, 'index']);

    if (DatabaseFactory::isEnabled($config)) {
        // Démo skeleton (non reliée au menu)
        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });

        // Visiteurs : aucune connexion requise
        $router->get('/visiteur/product/liste', [VisiteurController::class, 'liste']);
        $router->get('/visiteur/product/liste/', [VisiteurController::class, 'liste']);
        $router->get('/visiteur/product/detail/@id:[0-9]+', [VisiteurController::class, 'detail']);

        // Authentification
        $router->get('/login', [LoginController::class, 'index']);
        $router->post('/login', [LoginController::class, 'login']);
        $router->post('/logout', [LoginController::class, 'logout']);
        $router->get('/inscription', [InscriptionController::class, 'formulaire']);
        $router->post('/inscription', [InscriptionController::class, 'inscrire']);

        // Commandes : connexion requise
        $router->group('/commande', function (Router $router) {
            $router->get('/creerForm', [CommandeController::class, 'creerCommande']);
            $router->post('/create', [CommandeController::class, 'creer']);
        }, [AuthMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
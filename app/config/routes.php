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
use App\Controller\ClientController;
use App\Middleware\RoleMiddleware;
use flight\Session;
use flight\net\Router;

$router->group('', function (Router $router) use ($config, $app) {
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

        // Commandes : connexion requise (les droits fins sont vérifiés dans le controller)
        $router->group('', function (Router $router) {
            $router->get('/commande/creerForm', [CommandeController::class, 'creerCommande']);
            $router->post('/commande/create', [CommandeController::class, 'creer']);

            $router->get('/commandes', [CommandeController::class, 'liste']);
            $router->get('/commandes/', [CommandeController::class, 'liste']);
            $router->get('/commandes/@id:[0-9]+', [CommandeController::class, 'detail']);
            $router->get('/commandes/@id:[0-9]+/modifier', [CommandeController::class, 'modifierForm']);
            $router->post('/commandes/@id:[0-9]+/modifier', [CommandeController::class, 'modifier']);
            $router->post('/commandes/@id:[0-9]+/statut', [CommandeController::class, 'changerStatut']);
        }, [AuthMiddleware::class]);

$roleClients = new RoleMiddleware(
    $app,
    $app->make(Session::class),
    ['Gestionnaire', 'Administrateur']
);

        $router->group('', function (Router $router) {
            $router->get('/clients', [ClientController::class, 'liste']);
            $router->get('/clients/', [ClientController::class, 'liste']);
            $router->get('/clients/creer', [ClientController::class, 'creerForm']);
            $router->post('/clients/creer', [ClientController::class, 'creer']);
            $router->get('/clients/@id:[0-9]+', [ClientController::class, 'detail']);
            $router->get('/clients/@id:[0-9]+/modifier', [ClientController::class, 'modifierForm']);
            $router->post('/clients/@id:[0-9]+/modifier', [ClientController::class, 'modifier']);
            $router->get('/clients/@id:[0-9]+/supprimer', [ClientController::class, 'supprimerForm']);
            $router->post('/clients/@id:[0-9]+/supprimer', [ClientController::class, 'supprimer']);
        }, [AuthMiddleware::class, $roleClients]);
    }
}, [SecurityHeadersMiddleware::class]);
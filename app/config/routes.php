<?php

/**
 * Application routes.
 *
 * @var \flight\net\Router $router
 * @var \flight\Engine<object> $app
 * @var \App\Utils\Config $config
 */

use App\Controller\HomeController;
use App\Controller\VisiteurController;
use App\Controller\LoginController;
use App\Controller\PostController;
use App\Controller\CommandeController;
use App\Controller\InscriptionController;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

$router->group('', function (Router $router) use ($config) {
    $router->get('/', [LoginController::class, 'index']);

    // Posts demo requires SimplePdo (PostController). Skip when DB is disabled.
    if (DatabaseFactory::isEnabled($config)) {
        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);

        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });

        $router->get('/visiteur/product/liste', [VisiteurController::class, 'liste']);
        $router->get('/visiteur/product/liste/', [VisiteurController::class, 'liste']);
        $router->get('/visiteur/product/detail/@id:[0-9]+', [VisiteurController::class, 'detail']);

        $router->post('/login', [LoginController::class, 'login']);
        $router->post('/logout', [LoginController::class, 'logout']);

        $router->get('/commande/creerForm', [CommandeController::class, 'creerCommande']);
        $router->post('/commande/create', [CommandeController::class, 'creer']);

        $router->get('/inscription', [InscriptionController::class, 'formulaire']);
        $router->post('/inscription', [InscriptionController::class, 'inscrire']);

        $router->get('/home', [HomeController::class, 'index']);
    
    }


}, [SecurityHeadersMiddleware::class]);

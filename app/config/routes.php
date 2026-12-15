<?php

use App\Controller\ClientController;
use App\Controller\AdminController;
use App\Controller\CommandeController;
use App\Controller\DashboardController;
use App\Controller\EmailVerificationController;
use App\Controller\HomeController;
use App\Controller\InscriptionController;
use App\Controller\LoginController;
use App\Controller\PostController;
use App\Controller\ProduitController;
use App\Controller\ProfilController;
use App\Controller\VisiteurController;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\GestionMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use App\Utils\Config;
use flight\net\Router;

/** @var Router $router */
/** @var Config $config */
$router->group('', function (Router $router) use ($config) {
    $router->get('/', [HomeController::class, 'index']);
    $router->get('/home', [HomeController::class, 'index']);

    if (DatabaseFactory::isEnabled($config)) {

        // Démo skeleton
        $router->get('/posts', [PostController::class, 'index']);
        $router->get('/posts/@id:[0-9]+', [PostController::class, 'show']);
        $router->group('/api', function (Router $router) {
            $router->get('/posts', [PostController::class, 'apiIndex']);
            $router->get('/posts/@id:[0-9]+', [PostController::class, 'apiShow']);
        });

        // Visiteurs : lecture du catalogue
        $router->get('/visiteur/product/liste', [VisiteurController::class, 'liste']);
        $router->get('/visiteur/product/liste/', [VisiteurController::class, 'liste']);
        $router->get('/visiteur/product/detail/@id:[0-9]+', [VisiteurController::class, 'detail']);

        // Authentification
        $router->get('/login', [LoginController::class, 'index']);
        $router->post('/login', [LoginController::class, 'login']);
        $router->post('/logout', [LoginController::class, 'logout']);
        $router->get('/inscription', [InscriptionController::class, 'formulaire']);
        $router->post('/inscription', [InscriptionController::class, 'inscrire']);
        $router->get('/email-verification/confirmer', [EmailVerificationController::class, 'confirmerFormulaire']);
        $router->post('/email-verification/confirmer', [EmailVerificationController::class, 'confirmer']);
        $router->post('/email-verification/renvoyer', [EmailVerificationController::class, 'renvoyer']);

        // Connecté : commandes (droits fins dans le controller) et profil
        $router->group('', function (Router $router) {
            $router->get('/commande/creerForm', [CommandeController::class, 'creerCommande']);
            $router->post('/commande/create', [CommandeController::class, 'creer']);
            $router->get('/commandes', [CommandeController::class, 'liste']);
            $router->get('/commandes/', [CommandeController::class, 'liste']);
            $router->get('/commandes/@id:[0-9]+', [CommandeController::class, 'detail']);
            $router->get('/commandes/@id:[0-9]+/modifier', [CommandeController::class, 'modifierForm']);
            $router->post('/commandes/@id:[0-9]+/modifier', [CommandeController::class, 'modifier']);
            $router->post('/commandes/@id:[0-9]+/statut', [CommandeController::class, 'changerStatut']);

            $router->get('/profil', [ProfilController::class, 'index']);
            $router->post('/profil', [ProfilController::class, 'modifier']);
            $router->post('/profil/mot-de-passe', [ProfilController::class, 'motDePasse']);
        }, [AuthMiddleware::class]);

        // Gestionnaire + Administrateur
        $router->group('', function (Router $router) {
            $router->get('/dashboard', [DashboardController::class, 'index']);

            $router->get('/clients', [ClientController::class, 'liste']);
            $router->get('/clients/', [ClientController::class, 'liste']);
            $router->get('/clients/corbeille', [ClientController::class, 'corbeille']);
            $router->get('/clients/creer', [ClientController::class, 'creerForm']);
            $router->post('/clients/creer', [ClientController::class, 'creer']);
            $router->get('/clients/@id:[0-9]+', [ClientController::class, 'detail']);
            $router->get('/clients/@id:[0-9]+/modifier', [ClientController::class, 'modifierForm']);
            $router->post('/clients/@id:[0-9]+/modifier', [ClientController::class, 'modifier']);
            $router->get('/clients/@id:[0-9]+/supprimer', [ClientController::class, 'supprimerForm']);
            $router->post('/clients/@id:[0-9]+/supprimer', [ClientController::class, 'supprimer']);
            $router->post('/clients/@id:[0-9]+/restaurer', [ClientController::class, 'restaurer']);

            $router->get('/produits/corbeille', [ProduitController::class, 'corbeille']);
            $router->get('/produits/creer', [ProduitController::class, 'creerForm']);
            $router->post('/produits/creer', [ProduitController::class, 'creer']);
            $router->get('/produits/@id:[0-9]+/modifier', [ProduitController::class, 'modifierForm']);
            $router->post('/produits/@id:[0-9]+/modifier', [ProduitController::class, 'modifier']);
            $router->get('/produits/@id:[0-9]+/supprimer', [ProduitController::class, 'supprimerForm']);
            $router->post('/produits/@id:[0-9]+/supprimer', [ProduitController::class, 'supprimer']);
            $router->post('/produits/@id:[0-9]+/restaurer', [ProduitController::class, 'restaurer']);
        }, [AuthMiddleware::class, GestionMiddleware::class]);

        // Administrateur : suppression définitive
        $router->group('', function (Router $router) {
            $router->get('/clients/@id:[0-9]+/supprimer-definitivement', [ClientController::class, 'supprimerDefForm']);
            $router->post('/clients/@id:[0-9]+/supprimer-definitivement', [ClientController::class, 'supprimerDef']);
            $router->get('/produits/@id:[0-9]+/supprimer-definitivement', [ProduitController::class, 'supprimerDefForm']);
            $router->post('/produits/@id:[0-9]+/supprimer-definitivement', [ProduitController::class, 'supprimerDef']);
        }, [AuthMiddleware::class, AdminMiddleware::class]);

        // Administration : journal d'audit et gestion des rôles
        $router->group('/admin', function (Router $router) {
            $router->get('/journal', [AdminController::class, 'journal']);
            $router->get('/utilisateurs', [AdminController::class, 'utilisateurs']);
            $router->post('/utilisateurs/@id:[0-9]+/role', [AdminController::class, 'changerRole']);
        }, [AuthMiddleware::class, AdminMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
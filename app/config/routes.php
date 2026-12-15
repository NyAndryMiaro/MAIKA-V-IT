<?php

use App\Controller\AdminController;
use App\Controller\ClientController;
use App\Controller\CommandeController;
use App\Controller\DashboardController;
use App\Controller\HomeController;
use App\Controller\InscriptionController;
use App\Controller\LoginController;
use App\Controller\PanierController;
use App\Controller\PostController;
use App\Controller\ProduitController;
use App\Controller\ProfilController;
use App\Controller\VisiteurController;
use App\Middleware\AdminMiddleware;
use App\Controller\PasswordController;
use App\Middleware\AuthMiddleware;
use App\Middleware\GestionMiddleware;
use App\Middleware\SecurityHeadersMiddleware;
use App\Utils\DatabaseFactory;
use flight\net\Router;

if (!isset($router, $config)) {
    return;
}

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

        // Reinitialisation de mot de passe
        $router->get('/mot-de-passe-oublie', [PasswordController::class, 'demandeForm']);
        $router->post('/mot-de-passe-oublie', [PasswordController::class, 'demandeSubmit']);
        $router->get('/reset-password', [PasswordController::class, 'resetForm']);
        $router->post('/reset-password', [PasswordController::class, 'resetSubmit']);

        // Authentification
        $router->get('/login', [LoginController::class, 'index']);
        $router->post('/login', [LoginController::class, 'login']);
        $router->post('/logout', [LoginController::class, 'logout']);
        $router->get('/inscription', [InscriptionController::class, 'formulaire']);
        $router->post('/inscription', [InscriptionController::class, 'inscrire']);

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

            // Panier de la table (utilisateur connecté)
            $router->get('/panier', [PanierController::class, 'index']);
            $router->post('/panier/ajouter', [PanierController::class, 'ajouter']);
            $router->post('/panier/quantite', [PanierController::class, 'quantite']);
            $router->post('/panier/note', [PanierController::class, 'note']);
            $router->post('/panier/retirer', [PanierController::class, 'retirer']);
            $router->post('/panier/vider', [PanierController::class, 'vider']);
            $router->post('/panier/type', [PanierController::class, 'type']);
            $router->post('/panier/envoyer', [PanierController::class, 'envoyer']);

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

            $router->get('/password', [PasswordController::class, 'index']);
            $router->get('/password/valider/@id:[0-9]+', [PasswordController::class, 'valider']);
            $router->get('/password/refuser/@id:[0-9]+', [PasswordController::class, 'refuser']);
            
        }, [AuthMiddleware::class, GestionMiddleware::class]);

        // Administrateur : suppression définitive
        $router->group('', function (Router $router) {
            $router->get('/clients/@id:[0-9]+/supprimer-definitivement', [ClientController::class, 'supprimerDefForm']);
            $router->post('/clients/@id:[0-9]+/supprimer-definitivement', [ClientController::class, 'supprimerDef']);
            $router->get('/produits/@id:[0-9]+/supprimer-definitivement', [ProduitController::class, 'supprimerDefForm']);
            $router->post('/produits/@id:[0-9]+/supprimer-definitivement', [ProduitController::class, 'supprimerDef']);

            // Administration : comptes, rôles, journal d'audit
            $router->get('/admin/comptes', [AdminController::class, 'comptes']);
            $router->get('/admin/comptes/creer', [AdminController::class, 'creerForm']);
            $router->post('/admin/comptes/creer', [AdminController::class, 'creer']);
            $router->post('/admin/comptes/@id:[0-9]+/role', [AdminController::class, 'changerRole']);
            $router->post('/admin/comptes/@id:[0-9]+/actif', [AdminController::class, 'basculerActif']);
            $router->post('/admin/comptes/@id:[0-9]+/reinitialiser', [AdminController::class, 'reinitialiserMotDePasse']);
            $router->get('/admin/droits', [AdminController::class, 'droits']);
            $router->get('/admin/journal', [AdminController::class, 'journal']);
        }, [AuthMiddleware::class, AdminMiddleware::class]);
    }
}, [SecurityHeadersMiddleware::class]);
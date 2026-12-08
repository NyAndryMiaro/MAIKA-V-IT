<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Commande;
use App\Model\CommandeLine;
use App\Model\Customer;
use App\Model\Product;
use flight\database\SimplePdo;
use flight\Engine;

/**
 * Example CRUD-ish controller using ActiveRecord + SimplePdo.
 * Run `php runway migrate` first so the posts table exists.
 */
class CommandeController
{
    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }
    public function creerCommande(): void {
        $products = new Product($this->db);
 $this->app->render('commandes/formulaireCreer', [
    'products'  => $products->findAll(),
    'error'     => null,
    'csp_nonce' => $this->app->get('csp_nonce'),
]);
    }
    public function creer(): void
{
    $client = $_POST['client'] ?? [];
    $lignes = $_POST['lignes'] ?? [];

    $nom   = trim((string) ($client['nom'] ?? ''));
    $email = trim((string) ($client['email'] ?? ''));

    // Client : soit rien, soit nom ET email
    if (($nom === '') !== ($email === '')) {
        $this->afficherErreur('Renseigne le nom et l\'email du client, ou laisse les deux vides.');
        return;
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $this->afficherErreur('Email invalide.');
        return;
    }

    if (!is_array($lignes) || count($lignes) === 0) {
        $this->afficherErreur('Ajoute au moins une ligne de produit.');
        return;
    }

    // Validation des lignes + calcul du total depuis les prix en base
    $lignesValides = [];
    $total = 0.0;

    foreach ($lignes as $ligne) {
        $idProduct = (int) ($ligne['idProduct'] ?? 0);
        $quantite  = (float) ($ligne['quantite'] ?? 0);

        if ($idProduct <= 0 || $quantite <= 0) {
            $this->afficherErreur('Ligne invalide : produit ou quantité manquant.');
            return;
        }

        $product = (new Product($this->db))->find($idProduct);
        if (!$product->isHydrated()) {
            $this->afficherErreur('Produit introuvable (id ' . $idProduct . ').');
            return;
        }

        $lignesValides[] = ['idProduct' => $idProduct, 'quantite' => $quantite];
        $total += (float) $product->prix * $quantite;
    }

    // Enregistrement en une transaction : tout ou rien
    try {
        $this->db->beginTransaction();

        $idCustomer = null;
        if ($nom !== '') {
            $customer = new Customer($this->db);
            $customer->nom   = $nom;
            $customer->email = $email;
            $customer->insert();
            $idCustomer = (int) $customer->id;
        }

        $commande = new Commande($this->db);
        $commande->idCustomer = $idCustomer;
        $commande->date       = date('Y-m-d H:i:s');
        $commande->total      = $total;
        $commande->insert();

        foreach ($lignesValides as $l) {
            $commandeLine = new CommandeLine($this->db);
            $commandeLine->idOrder   = (int) $commande->id;
            $commandeLine->idProduct = $l['idProduct'];
            $commandeLine->quantite  = $l['quantite'];
            $commandeLine->insert();
        }

        $this->db->commit();
    } catch (\Throwable $e) {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
        $this->afficherErreur('Erreur lors de l\'enregistrement de la commande.');
        return;
    }

    $this->app->redirect('/visiteur/product/liste');
}

private function afficherErreur(string $message): void
{
    $this->app->response()->status(400);
$this->app->render('commandes/formulaireCreer', [
    'products'  => $products->findAll(),
    'error'     => null,
    'csp_nonce' => $this->app->get('csp_nonce'),
]);
}

    // public function liste(): void {
    //     $category = new Category($this->db);
    //     $products = new Product($this->db);

    //     $this->app->render('visiteur/liste', [
    //         'category' => $category->findAll(),
    //         'products' => $products->findAll(),
    //     ]);
    // }

    // public function detail(string $id_product): void
    // {
    //     if (!ctype_digit($id_product) || (int) $id_product <= 0) {
    //         $this->app->response()->status(400);
    //         $this->app->render('visiteur/detail.twig', [
    //             'error'   => 'Identifiant invalide.',
    //             'product' => null,
    //         ]);
    //         return;
    //     }

    //     $productModel = new Product($this->db);
    //     $product = $productModel->find((int) $id_product);

    //     if (!$product || empty($product->id)) {
    //         $this->app->response()->status(404);
    //         $this->app->render('visiteur/detail.twig', [
    //             'error'   => 'Produit introuvable.',
    //             'product' => null,
    //         ]);
    //         return;
    //     }

    //     $this->app->render('visiteur/detail.twig', [
    //         'error'   => null,
    //         'product' => $product->getData(),
    //     ]);
    // }

    // public function index(): void
    // {
    //     $post = new Post($this->db);
    //     $posts = $post->orderByColumn('id', 'DESC')->findAll();

    //     $this->app->render('posts/index', [
    //         'posts' => $posts,
    //     ]);
    // }

    // /**
    //  * @param string|int $id
    //  */
    // public function show($id): void
    // {
    //     $post = new Post($this->db);
    //     $post->find((int) $id);

    //     if (!$post->isHydrated()) {
    //         $this->app->halt(404, 'Post not found');
    //         return;
    //     }

    //     $this->app->render('posts/show', [
    //         'post' => $post,
    //     ]);
    // }
}
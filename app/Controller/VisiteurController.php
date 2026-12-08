<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Product;
use App\Model\Category;
use flight\database\SimplePdo;
use flight\Engine;

/**
 * Example CRUD-ish controller using ActiveRecord + SimplePdo.
 * Run `php runway migrate` first so the posts table exists.
 */
class VisiteurController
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

    public function liste(): void
    {
        $query = $this->app->request()->query;
        $rawPage = $query['page'] ?? '1';
    
        $page = ctype_digit((string) $rawPage) ? max(1, (int) $rawPage) : 1;
    
        $category = (new Category($this->db))->findAll();
        $product  = (new Product($this->db))->findPages($page, 2);
    
        $this->app->render('visiteur/liste.twig', [
            'categories' => $category,
            'products'   => $product,
            'page'       => $page,
        ]);
    }

    public function detail(string $id_product): void
    {
        if (!ctype_digit($id_product) || (int) $id_product <= 0) {
            $this->app->response()->status(400);
            $this->app->render('visiteur/detail.twig', [
                'error'   => 'Identifiant invalide.',
                'product' => null,
            ]);
            return;
        }

        $productModel = new Product($this->db);
        $product = $productModel->find((int) $id_product);

        if (!$product || empty($product->id)) {
            $this->app->response()->status(404);
            $this->app->render('erreur/404.twig', [
                'error'   => 'Produit introuvable.',
                'product' => null,
            ]);
            return;
        }

        $this->app->render('visiteur/detail.twig', [
            'error'   => null,
            'product' => $product->getData(),
        ]);
    }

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
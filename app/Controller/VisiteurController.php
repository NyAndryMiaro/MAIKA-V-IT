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

    public function liste(): void {
        $category = new Category($this->db);
        $products = new Product($this->db);

        $this->app->render('visiteur/liste', [
            'category' => $category->findAll(),
            'products' => $products->findAll(),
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

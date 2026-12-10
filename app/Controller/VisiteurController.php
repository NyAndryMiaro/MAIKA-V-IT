<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Category;
use App\Model\Product;
use flight\database\SimplePdo;
use flight\Engine;

class VisiteurController
{
    private const PAR_PAGE = 2;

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
        $rawPage = $this->app->request()->query['page'] ?? '1';
        $page    = ctype_digit((string) $rawPage) ? max(1, (int) $rawPage) : 1;

        $produit  = new Product($this->db);
        $products = $produit->findPages($page, self::PAR_PAGE);
        $hasNext  = $produit->findPages($page + 1, self::PAR_PAGE) !== [];

        $this->app->render('visiteur/liste', [
            'products' => $products,
            'page'     => $page,
            'hasNext'  => $hasNext,
        ]);
    }

    public function detail(string $id_product): void
    {
        if (!ctype_digit($id_product) || (int) $id_product <= 0) {
            $this->app->response()->status(400);
            $this->app->render('erreur/404', ['error' => 'Identifiant invalide.']);
            return;
        }

        $product = new Product($this->db);
        $product->find((int) $id_product);

        if (!$product->isHydrated()) {
            $this->app->response()->status(404);
            $this->app->render('erreur/404', ['error' => 'Produit introuvable.']);
            return;
        }

        $category = new Category($this->db);
        $category->find((int) $product->idCategorie);

        $this->app->render('visiteur/detail', [
            'product'   => $product->getData(),
            'categorie' => $category->isHydrated() ? $category->nom : null,
        ]);
    }
}
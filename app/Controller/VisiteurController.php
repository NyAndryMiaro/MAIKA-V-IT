<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Product;
use flight\Engine;
use PDO;

/**
 * Example CRUD-ish controller using ActiveRecord + SimplePdo.
 * Run `php runway migrate` first so the posts table exists.
 */
class VisiteurController
{
    /** @var Engine<object> */
    private Engine $app;

    /** @var PDO */
    private PDO $db;

    public function __construct(Engine $app)
    {
        $this->app = $app;
        $this->db  = $app->db();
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
            $this->app->render('visiteur/detail.twig', [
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
}
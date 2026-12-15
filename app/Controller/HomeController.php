<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

/**
 * Page d'accueil : la carte (catalogue par catégories).
 */
class HomeController
{
    use Requetes;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    public function index(): void
    {
        $query     = $this->app->request()->query;
        $rawCat    = (string) ($query['categorie'] ?? '');
        $categorie = ctype_digit($rawCat) ? (int) $rawCat : 0;

        $categories = $this->requete('SELECT id, nom, description FROM Category ORDER BY id ASC');

        $where  = 'WHERE p.deleted_at IS NULL';
        $params = [];
        if ($categorie > 0) {
            $where   .= ' AND p.idCategorie = ?';
            $params[] = $categorie;
        }

        $products = $this->requete(
            'SELECT p.id, p.nom, p.prix, p.stock, p.description, p.image, p.idCategorie,
                    c.nom AS categorie_nom
             FROM Product p
             LEFT JOIN Category c ON c.id = p.idCategorie
             ' . $where . '
             ORDER BY c.id ASC, p.id ASC',
            $params
        );

        $sections = [];
        foreach ($categories as $cat) {
            $sections[(int) $cat['id']] = [
                'id'          => (int) $cat['id'],
                'nom'         => (string) $cat['nom'],
                'description' => (string) ($cat['description'] ?? ''),
                'products'    => [],
            ];
        }
        foreach ($products as $product) {
            $cid = (int) $product['idCategorie'];
            if (isset($sections[$cid])) {
                $sections[$cid]['products'][] = $product;
            }
        }
        $sections = array_values(array_filter(
            $sections,
            static fn (array $section): bool => $section['products'] !== []
        ));

        $this->app->render('welcome', [
            'sections'         => $sections,
            'categories'       => $categories,
            'categorie_active' => $categorie,
            'panier_count'     => $this->panierCount(),
            'current_page'     => 'accueil',
        ]);
    }

    private function panierCount(): int
    {
        $panier = $this->session->get('panier');
        if (!is_array($panier) || !isset($panier['lignes']) || !is_array($panier['lignes'])) {
            return 0;
        }

        $total = 0;
        foreach ($panier['lignes'] as $ligne) {
            if (is_array($ligne)) {
                $total += (int) ($ligne['quantite'] ?? 0);
            }
        }

        return $total;
    }
}

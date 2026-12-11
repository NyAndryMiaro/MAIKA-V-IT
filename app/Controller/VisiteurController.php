<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ListeParams;
use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;

class VisiteurController
{
    use Requetes;

    private const PAR_PAGE = 10;
    private const COLONNES = [
        'nom'       => 'p.nom',
        'categorie' => 'c.nom',
        'prix'      => 'p.prix',
        'stock'     => 'p.stock',
    ];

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
        $p     = ListeParams::lire($query, self::COLONNES, 'nom');

        $rawCat    = (string) ($query['categorie'] ?? '');
        $categorie = ctype_digit($rawCat) ? (int) $rawCat : 0;

        $where  = 'WHERE p.deleted_at IS NULL';
        $params = [];
        if ($p['q'] !== '') {
            $where   .= ' AND p.nom LIKE ?';
            $params[] = '%' . $p['q'] . '%';
        }
        if ($categorie > 0) {
            $where   .= ' AND p.idCategorie = ?';
            $params[] = $categorie;
        }

        $from  = 'FROM Product p LEFT JOIN Category c ON c.id = p.idCategorie ';
        $total = (int) ($this->ligne('SELECT COUNT(*) AS n ' . $from . $where, $params)['n'] ?? 0);

        $offset   = ($p['page'] - 1) * self::PAR_PAGE;
        $products = $this->requete(
            'SELECT p.*, c.nom AS categorie_nom ' . $from . $where
            . ' ORDER BY ' . $p['colonne'] . ' ' . $p['ordre'] . ', p.id ASC'
            . ' LIMIT ' . self::PAR_PAGE . ' OFFSET ' . $offset,
            $params
        );

        $this->app->render('visiteur/liste', [
            'products'   => $products,
            'categories' => $this->requete('SELECT * FROM Category ORDER BY nom'),
            'total'      => $total,
            'page'       => $p['page'],
            'hasNext'    => ($p['page'] * self::PAR_PAGE) < $total,
            'query'      => array_filter(
                ['q' => $p['q'], 'categorie' => $categorie, 'tri' => $p['tri'], 'ordre' => $p['ordre']],
                static fn ($v) => $v !== '' && $v !== 0
            ),
        ]);
    }

    public function detail(string $id_product): void
    {
        $product = (ctype_digit($id_product) && (int) $id_product > 0)
            ? $this->ligne(
                'SELECT p.*, c.nom AS categorie_nom FROM Product p
                 LEFT JOIN Category c ON c.id = p.idCategorie
                 WHERE p.id = ? AND p.deleted_at IS NULL',
                [(int) $id_product]
            )
            : null;

        if ($product === null) {
            $this->app->response()->status(404);
            $this->app->render('erreur/404', ['error' => 'Produit introuvable.']);
            return;
        }

        $this->app->render('visiteur/detail', [
            'product'   => $product,
            'categorie' => $product['categorie_nom'],
        ]);
    }
}
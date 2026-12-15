<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Commande;
use App\Model\CommandeLine;
use App\Utils\AuditLog;
use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

/**
 * Panier de la table (maquette « Panier - Utilisateur »).
 * Le panier est stocké en session, puis envoyé comme commande brouillon.
 */
class PanierController
{
    use Requetes;

    private const FILTRES = ['tous', 'en_panier', 'en_cuisine', 'servi'];
    private const TABLES = [
        'Table 01 (Salle)',
        'Table 02 (Terrasse)',
        'Table 03 (Salle)',
        'Table 04 (Terrasse)',
        'Comptoir',
    ];
    private const TVA_TAUX = 0.10;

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
        $panier = $this->panier();
        $query  = $this->app->request()->query;
        $filtre = (string) ($query['filtre'] ?? 'tous');
        if (!in_array($filtre, self::FILTRES, true)) {
            $filtre = 'tous';
        }

        $produitsParId = $this->produitsDuPanier(array_keys($panier['lignes']));

        $toutes = [];
        $totalQuantite = 0;
        $total = 0.0;
        foreach ($panier['lignes'] as $idProduct => $ligne) {
            $produit = $produitsParId[(int) $idProduct] ?? null;
            if ($produit === null) {
                continue;
            }
            $quantite = max(1, (int) $ligne['quantite']);
            $prix     = (float) $produit['prix'];
            $total   += $prix * $quantite;
            $totalQuantite += $quantite;
            $toutes[] = [
                'idProduct'    => (int) $idProduct,
                'nom'          => (string) $produit['nom'],
                'prix'         => $prix,
                'image'        => (string) ($produit['image'] ?? ''),
                'categorie'    => (string) ($produit['categorie_nom'] ?? ''),
                'quantite'     => $quantite,
                'note'         => (string) $ligne['note'],
                'sous_total'   => $prix * $quantite,
                'etat'         => 'en_panier',
            ];
        }

        $lignes = array_values(array_filter(
            $toutes,
            static fn (array $l): bool => $filtre === 'tous' || $l['etat'] === $filtre
        ));

        $sousTotal = $total / (1 + self::TVA_TAUX);
        $tva       = $total - $sousTotal;

        $this->app->render('panier/index', [
            'lignes'          => $lignes,
            'toutes_lignes'   => $toutes,
            'nb_lignes'       => count($lignes),
            'nb_total_lignes' => count($toutes),
            'total_quantite'  => $totalQuantite,
            'sous_total'      => $sousTotal,
            'tva'             => $tva,
            'total'           => $total,
            'filtre'          => $filtre,
            'filtres'         => self::FILTRES,
            'table'           => $panier['table'],
            'tables'          => self::TABLES,
            'type'            => $panier['type'],
            'ref'             => $this->prochaineReference(),
            'produits'        => $this->produitsDisponibles(),
            'current_page'    => 'panier',
        ]);
    }

    public function ajouter(): void
    {
        $data      = $this->app->request()->data;
        $idProduct = (int) ($data['idProduct'] ?? 0);
        $quantite  = max(1, (int) ($data['quantite'] ?? 1));

        $produit = $this->produitDisponible($idProduct);
        if ($produit === null) {
            $this->session->set('flash_error', 'Ce plat n\'est pas disponible.');
            $this->app->redirect('/panier');
            return;
        }

        $panier = $this->panier();
        if (isset($panier['lignes'][$idProduct])) {
            $panier['lignes'][$idProduct]['quantite'] += $quantite;
        } else {
            $panier['lignes'][$idProduct] = [
                'quantite' => $quantite,
                'note'     => '',
            ];
        }
        $this->sauverPanier($panier);

        $this->session->set('flash_success', $produit['nom'] . ' ajouté au panier.');
        $retour = (string) ($data['retour'] ?? '');
        $this->app->redirect($retour === 'panier' ? '/panier' : '/');
    }

    public function quantite(): void
    {
        $data      = $this->app->request()->data;
        $idProduct = (int) ($data['idProduct'] ?? 0);
        $delta     = (int) ($data['delta'] ?? 0);

        $panier = $this->panier();
        if (isset($panier['lignes'][$idProduct])) {
            $nouvelle = (int) $panier['lignes'][$idProduct]['quantite'] + $delta;
            if ($nouvelle <= 0) {
                unset($panier['lignes'][$idProduct]);
            } else {
                $panier['lignes'][$idProduct]['quantite'] = $nouvelle;
            }
            $this->sauverPanier($panier);
        }

        $this->app->redirect('/panier');
    }

    public function note(): void
    {
        $data      = $this->app->request()->data;
        $idProduct = (int) ($data['idProduct'] ?? 0);
        $note      = mb_substr(trim((string) ($data['note'] ?? '')), 0, 140);

        $panier = $this->panier();
        if (isset($panier['lignes'][$idProduct])) {
            $panier['lignes'][$idProduct]['note'] = $note;
            $this->sauverPanier($panier);
        }

        $this->app->redirect('/panier');
    }

    public function retirer(): void
    {
        $idProduct = (int) ($this->app->request()->data['idProduct'] ?? 0);
        $panier    = $this->panier();
        unset($panier['lignes'][$idProduct]);
        $this->sauverPanier($panier);

        $this->app->redirect('/panier');
    }

    public function vider(): void
    {
        $panier = $this->panier();
        $panier['lignes'] = [];
        $this->sauverPanier($panier);

        $this->session->set('flash_success', 'Panier vidé.');
        $this->app->redirect('/panier');
    }

    public function type(): void
    {
        $data = $this->app->request()->data;
        $type = (string) ($data['type'] ?? 'sur_place');
        $table = trim((string) ($data['table'] ?? ''));

        $panier = $this->panier();
        $panier['type'] = $type === 'a_emporter' ? 'a_emporter' : 'sur_place';
        if ($table !== '') {
            $panier['table'] = mb_substr($table, 0, 60);
        }
        $this->sauverPanier($panier);

        $this->app->redirect('/panier');
    }

    public function envoyer(): void
    {
        $panier = $this->panier();
        if ($panier['lignes'] === []) {
            $this->session->set('flash_error', 'Le panier est vide.');
            $this->app->redirect('/panier');
            return;
        }

        $produits = $this->produitsDuPanier(array_keys($panier['lignes']));
        if (count($produits) !== count($panier['lignes'])) {
            $this->session->set('flash_error', 'Un plat du panier n\'est plus disponible. Retirez-le puis réessayez.');
            $this->app->redirect('/panier');
            return;
        }

        $userId = (int) $this->session->get('user_id');

        try {
            $this->db->beginTransaction();

            $commande = new Commande($this->db);
            $commande->idCustomer = null;
            $commande->idUser     = $userId;
            $commande->date       = date('Y-m-d H:i:s');
            $commande->total      = 0.0;
            $commande->statut     = 'draft';
            $commande->insert();

            $idCommande = (int) $commande->id;

            foreach ($panier['lignes'] as $idProduct => $ligne) {
                $produit = $produits[(int) $idProduct] ?? null;
                if ($produit === null) {
                    continue;
                }
                $ligneModel = new CommandeLine($this->db);
                $ligneModel->idOrder    = $idCommande;
                $ligneModel->idProduct  = (int) $idProduct;
                $ligneModel->quantite   = (float) $ligne['quantite'];
                $ligneModel->unit_price = (float) $produit['prix'];
                $ligneModel->insert();
            }

            $this->executer(
                'UPDATE Commande
                 SET total = (SELECT COALESCE(SUM(unit_price * quantite), 0) FROM CommandeLine WHERE idOrder = ?)
                 WHERE id = ?',
                [$idCommande, $idCommande]
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'Erreur lors de l\'envoi de la commande. Réessayez.');
            $this->app->redirect('/panier');
            return;
        }

        $panier['lignes'] = [];
        $this->sauverPanier($panier);

        AuditLog::enregistrer($this->db, $userId, 'commande_envoyee', 'Commande #' . $idCommande . ' envoyée depuis le panier');

        $this->session->set('flash_success', 'Commande envoyée. Suivez sa préparation ci-dessous.');
        $this->app->redirect('/commandes/' . $idCommande);
    }

    // ---------- Helpers ----------

    /**
     * @return array{table:string,type:string,lignes:array<int,array{quantite:int,note:string}>}
     */
    private function panier(): array
    {
        $brut = $this->session->get('panier');
        $panier = [
            'table'  => self::TABLES[1],
            'type'   => 'sur_place',
            'lignes' => [],
        ];

        if (!is_array($brut)) {
            return $panier;
        }

        if (isset($brut['table']) && is_string($brut['table']) && $brut['table'] !== '') {
            $panier['table'] = $brut['table'];
        }
        if (isset($brut['type']) && $brut['type'] === 'a_emporter') {
            $panier['type'] = 'a_emporter';
        }
        if (isset($brut['lignes']) && is_array($brut['lignes'])) {
            foreach ($brut['lignes'] as $idProduct => $ligne) {
                if (!ctype_digit((string) $idProduct) || !is_array($ligne)) {
                    continue;
                }
                $quantite = (int) ($ligne['quantite'] ?? 0);
                if ($quantite <= 0) {
                    continue;
                }
                $panier['lignes'][(int) $idProduct] = [
                    'quantite' => $quantite,
                    'note'     => (string) ($ligne['note'] ?? ''),
                ];
            }
        }

        return $panier;
    }

    /**
     * @param array{table:string,type:string,lignes:array<int,array{quantite:int,note:string}>} $panier
     */
    private function sauverPanier(array $panier): void
    {
        $this->session->set('panier', $panier);
    }

    /**
     * @param array<int,int|string> $ids
     * @return array<int,array<string,mixed>>
     */
    private function produitsDuPanier(array $ids): array
    {
        $ids = array_values(array_filter(array_map('intval', $ids), static fn (int $id): bool => $id > 0));
        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $rows = $this->requete(
            'SELECT p.id, p.nom, p.prix, p.image, c.nom AS categorie_nom
             FROM Product p
             LEFT JOIN Category c ON c.id = p.idCategorie
             WHERE p.deleted_at IS NULL AND p.id IN (' . $placeholders . ')',
            $ids
        );

        $parId = [];
        foreach ($rows as $row) {
            $parId[(int) $row['id']] = $row;
        }

        return $parId;
    }

    /** @return array<string,mixed>|null */
    private function produitDisponible(int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }

        return $this->ligne(
            'SELECT id, nom, prix FROM Product WHERE id = ? AND deleted_at IS NULL',
            [$id]
        );
    }

    /** @return array<int,array<string,mixed>> */
    private function produitsDisponibles(): array
    {
        return $this->requete(
            'SELECT p.id, p.nom, p.prix, c.nom AS categorie_nom
             FROM Product p
             LEFT JOIN Category c ON c.id = p.idCategorie
             WHERE p.deleted_at IS NULL
             ORDER BY c.id ASC, p.id ASC'
        );
    }

    private function prochaineReference(): string
    {
        $max = (int) ($this->ligne('SELECT COALESCE(MAX(id), 0) AS n FROM Commande')['n'] ?? 0);

        return '#CMD-' . str_pad((string) ($max + 1), 3, '0', STR_PAD_LEFT);
    }
}

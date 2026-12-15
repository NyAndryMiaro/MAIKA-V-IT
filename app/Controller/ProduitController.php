<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Requetes;
use App\Utils\AuditLogService;
use App\Utils\Csrf;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class ProduitController
{
    use Requetes;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var AuditLogService */
    private $auditLog;

    /** @var bool|null */
    private $hasDeletedAt = null;

    /** @var bool|null */
    private $hasStock = null;

    /**
    * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session, AuditLogService $auditLog)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->auditLog = $auditLog;
    }

    public function creerForm(): void
    {
        $this->formulaire('Nouveau produit', '/produits/creer',
            ['nom' => '', 'idCategorie' => '', 'prix' => '', 'stock' => '0'], []);
    }

    public function creer(): void
    {
        [$saisie, $erreurs] = $this->lireEtValider();
        if ($erreurs !== []) {
            $this->formulaire('Nouveau produit', '/produits/creer', $saisie, $erreurs, 400);
            return;
        }

        try {
            if ($this->stockDisponible()) {
                $this->executer(
                    'INSERT INTO Product (nom, idCategorie, prix, stock) VALUES (?, ?, ?, ?)',
                    [$saisie['nom'], (int) $saisie['idCategorie'], (float) $saisie['prix'], (int) $saisie['stock']]
                );
            } else {
                $this->executer(
                    'INSERT INTO Product (nom, idCategorie, prix) VALUES (?, ?, ?)',
                    [$saisie['nom'], (int) $saisie['idCategorie'], (float) $saisie['prix']]
                );
            }
        } catch (\Throwable $e) {
            $this->formulaire('Nouveau produit', '/produits/creer', $saisie,
                ['general' => 'Erreur lors de l\'enregistrement du produit.'], 500);
            return;
        }

        $this->session->set('flash_success', 'Produit créé avec succès.');
        $this->app->redirect('/visiteur/product/liste');
    }

    /** @param mixed $id */
    public function modifierForm($id): void
    {
        $produit = $this->trouver($id);
        if ($produit === null) {
            $this->introuvable();
            return;
        }

        $this->formulaire('Modifier le produit', '/produits/' . (int) $id . '/modifier', [
            'nom'         => (string) $produit['nom'],
            'idCategorie' => (string) $produit['idCategorie'],
            'prix'        => (string) $produit['prix'],
            'stock'       => (string) ($produit['stock'] ?? '0'),
        ], []);
    }

    /** @param mixed $id */
    public function modifier($id): void
    {
        if ($this->trouver($id) === null) {
            $this->introuvable();
            return;
        }

        [$saisie, $erreurs] = $this->lireEtValider();
        $action = '/produits/' . (int) $id . '/modifier';

        if ($erreurs !== []) {
            $this->formulaire('Modifier le produit', $action, $saisie, $erreurs, 400);
            return;
        }

        try {
            if ($this->stockDisponible()) {
                $this->executer(
                    'UPDATE Product SET nom = ?, idCategorie = ?, prix = ?, stock = ? WHERE id = ?',
                    [$saisie['nom'], (int) $saisie['idCategorie'], (float) $saisie['prix'], (int) $saisie['stock'], (int) $id]
                );
            } else {
                $this->executer(
                    'UPDATE Product SET nom = ?, idCategorie = ?, prix = ? WHERE id = ?',
                    [$saisie['nom'], (int) $saisie['idCategorie'], (float) $saisie['prix'], (int) $id]
                );
            }
        } catch (\Throwable $e) {
            $this->formulaire('Modifier le produit', $action, $saisie,
                ['general' => 'Erreur lors de la modification du produit.'], 500);
            return;
        }

        $this->session->set('flash_success', 'Produit modifié avec succès.');
        $this->app->redirect('/visiteur/product/detail/' . (int) $id);
    }

    // ---------- Suppression logique / corbeille ----------

    /** @param mixed $id */
    public function supprimerForm($id): void
    {
        $produit = $this->trouver($id);
        if ($produit === null) {
            $this->introuvable();
            return;
        }

        $this->app->render('commun/confirmation', [
            'titre'   => 'Mettre le produit à la corbeille',
            'message' => 'Mettre « ' . $produit['nom'] . ' » à la corbeille ? Il ne sera plus proposé dans les nouvelles commandes, mais les anciennes commandes le conservent.',
            'action'  => '/produits/' . (int) $id . '/supprimer',
            'bouton'  => 'Oui, mettre à la corbeille',
            'retour'  => 'visiteur/product/liste',
            'error'   => null,
        ]);
    }

    /** @param mixed $id */
    public function supprimer($id): void
    {
        if (!$this->verifierCsrf()) {
            return;
        }
        if ($this->trouver($id) === null) {
            $this->introuvable();
            return;
        }

        $softDelete = $this->produitSoftDeleteDisponible();
        $this->db->beginTransaction();
        try {
            if ($softDelete) {
                $this->executer('UPDATE Product SET deleted_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $id]);
            } else {
                $this->executer('DELETE FROM Product WHERE id = ?', [(int) $id]);
            }
            $this->auditLog->record(
                $softDelete ? 'product_soft_deleted' : 'product_hard_deleted',
                (int) $this->session->get('user_id'),
                null,
                'Product',
                (int) $id,
                ['deletion_mode' => $softDelete ? 'soft' : 'hard']
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'La suppression du produit a échoué.');
            $this->app->redirect('/visiteur/product/liste');
            return;
        }

        $this->session->set('flash_success', $softDelete
            ? 'Produit mis à la corbeille.'
            : 'Produit supprimé.');
        $this->app->redirect('/visiteur/product/liste');
    }

    public function corbeille(): void
    {
        $lignes = [];
        if ($this->produitSoftDeleteDisponible()) {
            $lignes = $this->requete(
                'SELECT id, nom AS libelle, deleted_at FROM Product WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
            );
        }

        $this->app->render('commun/corbeille', [
            'titre'  => 'Corbeille des produits',
            'chemin' => 'produits',
            'lignes' => $lignes,
        ]);
    }

    /** @param mixed $id */
    public function restaurer($id): void
    {
        if (!$this->verifierCsrf()) {
            return;
        }
        if (!$this->produitSoftDeleteDisponible()) {
            $this->session->set('flash_error', 'La corbeille est indisponible sur cette base de données.');
            $this->app->redirect('/visiteur/product/liste');
            return;
        }

        if ($this->trouver($id, true) === null) {
            $this->session->set('flash_error', 'Ce produit n\'est pas dans la corbeille.');
            $this->app->redirect('/produits/corbeille');
            return;
        }

        $this->db->beginTransaction();
        try {
            $this->executer('UPDATE Product SET deleted_at = NULL WHERE id = ?', [(int) $id]);
            $this->auditLog->record('product_restored', (int) $this->session->get('user_id'), null, 'Product', (int) $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'La restauration du produit a échoué.');
            $this->app->redirect('/produits/corbeille');
            return;
        }

        $this->session->set('flash_success', 'Produit restauré.');
        $this->app->redirect('/visiteur/product/liste');
    }

    // ---------- Suppression définitive (administrateur) ----------

    /** @param mixed $id */
    public function supprimerDefForm($id): void
    {
        $produit = $this->trouver($id, true);
        if ($produit === null) {
            $this->introuvable();
            return;
        }

        $this->afficherDefinitif($produit, null);
    }

    /** @param mixed $id */
    public function supprimerDef($id): void
    {
        if (!$this->verifierCsrf()) {
            return;
        }
        $produit = $this->trouver($id, true);
        if ($produit === null) {
            $this->introuvable();
            return;
        }

        // Règle : blocage si le produit figure dans des lignes de commande
        $liees = (int) ($this->ligne('SELECT COUNT(*) AS n FROM CommandeLine WHERE idProduct = ?', [(int) $id])['n'] ?? 0);
        if ($liees > 0) {
            $this->app->response()->status(409);
            $this->afficherDefinitif($produit, 'Suppression impossible : ce produit figure dans ' . $liees . ' ligne(s) de commande.');
            return;
        }

        $this->db->beginTransaction();
        try {
            $this->executer('DELETE FROM Product WHERE id = ?', [(int) $id]);
            $this->auditLog->record('product_hard_deleted', (int) $this->session->get('user_id'), null, 'Product', (int) $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'La suppression définitive du produit a échoué.');
            $this->app->redirect('/produits/corbeille');
            return;
        }

        $this->session->set('flash_success', 'Produit supprimé définitivement.');
        $this->app->redirect('/produits/corbeille');
    }

    // ---------- Helpers privés ----------

    /**
     * @param mixed $id
     * @return array<string,mixed>|null
     */
    private function trouver($id, bool $supprime = false): ?array
    {
        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            return null;
        }

        $sql = 'SELECT * FROM Product WHERE id = ?';
        if ($this->produitSoftDeleteDisponible()) {
            $sql .= ' AND deleted_at IS ' . ($supprime ? 'NOT NULL' : 'NULL');
        } elseif ($supprime) {
            return null;
        }

        return $this->ligne($sql, [(int) $id]);
    }

    private function introuvable(): void
    {
        $this->app->response()->status(404);
        $this->app->render('erreur/404', ['error' => 'Produit introuvable.']);
    }

    private function verifierCsrf(): bool
    {
        $data = $this->app->request()->data;
        if (Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            return true;
        }

        $this->app->response()->status(403);
        $this->app->render('erreur/404', ['error' => 'Le formulaire a expiré. Veuillez réessayer.']);

        return false;
    }

    /** @return array{0:array<string,string>,1:array<string,string>} */
    private function lireEtValider(): array
    {
        $d = $this->app->request()->data;

        $saisie = [
            'nom'         => trim((string) ($d['nom'] ?? '')),
            'idCategorie' => trim((string) ($d['idCategorie'] ?? '')),
            'prix'        => str_replace(',', '.', trim((string) ($d['prix'] ?? ''))),
            'stock'       => trim((string) ($d['stock'] ?? '')),
        ];

        $erreurs = [];

        if ($saisie['nom'] === '') {
            $erreurs['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($saisie['nom']) > 100) {
            $erreurs['nom'] = 'Le nom est trop long (100 caractères maximum).';
        }

        if (!ctype_digit($saisie['idCategorie'])
            || $this->ligne('SELECT id FROM Category WHERE id = ?', [(int) $saisie['idCategorie']]) === null) {
            $erreurs['idCategorie'] = 'Choisissez une catégorie valide.';
        }

        if (!is_numeric($saisie['prix']) || (float) $saisie['prix'] < 0) {
            $erreurs['prix'] = 'Le prix doit être un nombre supérieur ou égal à 0.';
        }

        if (!ctype_digit($saisie['stock'])) {
            $erreurs['stock'] = 'Le stock doit être un entier supérieur ou égal à 0.';
        }

        return [$saisie, $erreurs];
    }

    /**
     * @param array<string,string> $produit
     * @param array<string,string> $erreurs
     */
    private function formulaire(string $titre, string $action, array $produit, array $erreurs, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('produits/formulaire', [
            'titre'      => $titre,
            'action'     => $action,
            'produit'    => $produit,
            'erreurs'    => $erreurs,
            'categories' => $this->requete('SELECT * FROM Category ORDER BY nom'),
        ]);
    }

    /** @param array<string,mixed> $produit */
    private function afficherDefinitif(array $produit, ?string $erreur): void
    {
        $this->app->render('commun/confirmation', [
            'titre'   => 'Supprimer définitivement le produit',
            'message' => 'Supprimer définitivement « ' . $produit['nom'] . ' » ? Cette action est irréversible.',
            'action'  => '/produits/' . (int) $produit['id'] . '/supprimer-definitivement',
            'bouton'  => 'Oui, supprimer définitivement',
            'retour'  => 'produits/corbeille',
            'error'   => $erreur,
        ]);
    }

    private function produitSoftDeleteDisponible(): bool
    {
        if ($this->hasDeletedAt !== null) {
            return $this->hasDeletedAt;
        }

        try {
            $this->ligne('SELECT deleted_at FROM Product LIMIT 1');
            $this->hasDeletedAt = true;
        } catch (\Throwable $e) {
            $this->hasDeletedAt = false;
        }

        return $this->hasDeletedAt;
    }

    private function stockDisponible(): bool
    {
        if ($this->hasStock !== null) {
            return $this->hasStock;
        }

        try {
            $this->ligne('SELECT stock FROM Product LIMIT 1');
            $this->hasStock = true;
        } catch (\Throwable $e) {
            $this->hasStock = false;
        }

        return $this->hasStock;
    }
}
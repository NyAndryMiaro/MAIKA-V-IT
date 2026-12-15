<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\ListeParams;
use App\Utils\AuditLogService;
use App\Utils\Csrf;
use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class ClientController
{
    use Requetes;

    private const PAR_PAGE = 10;
    private const COLONNES = ['nom' => 'nom', 'email' => 'email', 'id' => 'id'];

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

    // ---------- Liste : tri, recherche, pagination (côté serveur) ----------

    public function liste(): void
    {
        $p = ListeParams::lire($this->app->request()->query, self::COLONNES, 'nom');

        $where  = 'WHERE 1=1';
        $params = [];
        if ($this->clientSoftDeleteDisponible()) {
            $where .= ' AND deleted_at IS NULL';
        }
        if ($p['q'] !== '') {
            $where   .= ' AND (nom LIKE ? OR email LIKE ?)';
            $params[] = '%' . $p['q'] . '%';
            $params[] = '%' . $p['q'] . '%';
        }

        $total   = (int) ($this->ligne('SELECT COUNT(*) AS n FROM Customer ' . $where, $params)['n'] ?? 0);
        $offset  = ($p['page'] - 1) * self::PAR_PAGE;
        $clients = $this->requete(
            'SELECT * FROM Customer ' . $where
            . ' ORDER BY ' . $p['colonne'] . ' ' . $p['ordre'] . ', id ASC'
            . ' LIMIT ' . self::PAR_PAGE . ' OFFSET ' . $offset,
            $params
        );

        $this->app->render('clients/liste', [
            'clients' => $clients,
            'total'   => $total,
            'page'    => $p['page'],
            'hasNext' => ($p['page'] * self::PAR_PAGE) < $total,
            'query'   => array_filter(
                ['q' => $p['q'], 'tri' => $p['tri'], 'ordre' => $p['ordre']],
                static fn ($v) => $v !== ''
            ),
        ]);
    }

    public function corbeille(): void
    {
        $lignes = [];
        if ($this->clientSoftDeleteDisponible()) {
            $lignes = $this->requete(
                'SELECT id, nom || \' (\' || email || \')\' AS libelle, deleted_at
                 FROM Customer WHERE deleted_at IS NOT NULL ORDER BY deleted_at DESC'
            );
        }

        $this->app->render('commun/corbeille', [
            'titre'  => 'Corbeille des clients',
            'chemin' => 'clients',
            'lignes' => $lignes,
        ]);
    }

    // ---------- Détail ----------

    /** @param mixed $id */
    public function detail($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->app->render('clients/detail', ['client' => $client]);
    }

    // ---------- Création ----------

    public function creerForm(): void
    {
        $this->formulaire('Nouveau client', '/clients/creer', ['nom' => '', 'email' => ''], []);
    }

    public function creer(): void
    {
        [$nom, $email] = $this->lireSaisie();
        $erreurs = $this->valider($nom, $email, null);

        if ($erreurs !== []) {
            $this->formulaire('Nouveau client', '/clients/creer', ['nom' => $nom, 'email' => $email], $erreurs, 400);
            return;
        }

        try {
            $this->executer('INSERT INTO Customer (nom, email) VALUES (?, ?)', [$nom, $email]);
        } catch (\Throwable $e) {
            $this->formulaire('Nouveau client', '/clients/creer', ['nom' => $nom, 'email' => $email],
                ['general' => 'Erreur lors de l\'enregistrement du client.'], 500);
            return;
        }

        $this->session->set('flash_success', 'Client créé avec succès.');
        $this->app->redirect('/clients');
    }

    // ---------- Modification ----------

    /** @param mixed $id */
    public function modifierForm($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->formulaire('Modifier le client', '/clients/' . (int) $id . '/modifier',
            ['nom' => $client['nom'], 'email' => $client['email']], []);
    }

    /** @param mixed $id */
    public function modifier($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        [$nom, $email] = $this->lireSaisie();
        $erreurs = $this->valider($nom, $email, (int) $client['id']);
        $action  = '/clients/' . (int) $id . '/modifier';

        if ($erreurs !== []) {
            $this->formulaire('Modifier le client', $action, ['nom' => $nom, 'email' => $email], $erreurs, 400);
            return;
        }

        try {
            $this->executer('UPDATE Customer SET nom = ?, email = ? WHERE id = ?', [$nom, $email, (int) $id]);
        } catch (\Throwable $e) {
            $this->formulaire('Modifier le client', $action, ['nom' => $nom, 'email' => $email],
                ['general' => 'Erreur lors de la modification du client.'], 500);
            return;
        }

        $this->session->set('flash_success', 'Client modifié avec succès.');
        $this->app->redirect('/clients/' . (int) $id);
    }

    // ---------- Suppression logique (avec confirmation) ----------

    /** @param mixed $id */
    public function supprimerForm($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->app->render('commun/confirmation', [
            'titre'   => 'Mettre le client à la corbeille',
            'message' => 'Mettre ' . $client['nom'] . ' (' . $client['email'] . ') à la corbeille ? Ses commandes sont conservées et vous pourrez le restaurer.',
            'action'  => '/clients/' . (int) $id . '/supprimer',
            'bouton'  => 'Oui, mettre à la corbeille',
            'retour'  => 'clients',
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

        $softDelete = $this->clientSoftDeleteDisponible();
        $this->db->beginTransaction();
        try {
            if ($softDelete) {
                $this->executer('UPDATE Customer SET deleted_at = ? WHERE id = ?', [date('Y-m-d H:i:s'), (int) $id]);
            } else {
                $this->executer('DELETE FROM Customer WHERE id = ?', [(int) $id]);
            }
            $this->auditLog->record(
                $softDelete ? 'customer_soft_deleted' : 'customer_hard_deleted',
                (int) $this->session->get('user_id'),
                null,
                'Customer',
                (int) $id,
                ['deletion_mode' => $softDelete ? 'soft' : 'hard']
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'La suppression du client a échoué.');
            $this->app->redirect('/clients');
            return;
        }

        $this->session->set('flash_success', $softDelete
            ? 'Client mis à la corbeille.'
            : 'Client supprimé.');
        $this->app->redirect('/clients');
    }

    /** @param mixed $id */
    public function restaurer($id): void
    {
        if (!$this->verifierCsrf()) {
            return;
        }
        if (!$this->clientSoftDeleteDisponible()) {
            $this->session->set('flash_error', 'La corbeille est indisponible sur cette base de données.');
            $this->app->redirect('/clients');
            return;
        }

        if ($this->trouver($id, true) === null) {
            $this->session->set('flash_error', 'Ce client n\'est pas dans la corbeille.');
            $this->app->redirect('/clients/corbeille');
            return;
        }

        $this->db->beginTransaction();
        try {
            $this->executer('UPDATE Customer SET deleted_at = NULL WHERE id = ?', [(int) $id]);
            $this->auditLog->record('customer_restored', (int) $this->session->get('user_id'), null, 'Customer', (int) $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'La restauration du client a échoué.');
            $this->app->redirect('/clients/corbeille');
            return;
        }

        $this->session->set('flash_success', 'Client restauré.');
        $this->app->redirect('/clients');
    }

    // ---------- Suppression définitive (administrateur) ----------

    /** @param mixed $id */
    public function supprimerDefForm($id): void
    {
        $client = $this->trouver($id, true);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->afficherDefinitif($client, null);
    }

    /** @param mixed $id */
    public function supprimerDef($id): void
    {
        if (!$this->verifierCsrf()) {
            return;
        }
        $client = $this->trouver($id, true);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        // Règle : blocage si des commandes sont liées (l'historique est conservé)
        $liees = (int) ($this->ligne('SELECT COUNT(*) AS n FROM Commande WHERE idCustomer = ?', [(int) $id])['n'] ?? 0);
        if ($liees > 0) {
            $this->app->response()->status(409);
            $this->afficherDefinitif($client, 'Suppression impossible : ' . $liees . ' commande(s) sont liées à ce client.');
            return;
        }

        $this->db->beginTransaction();
        try {
            $this->executer('DELETE FROM Customer WHERE id = ?', [(int) $id]);
            $this->auditLog->record('customer_hard_deleted', (int) $this->session->get('user_id'), null, 'Customer', (int) $id);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'La suppression définitive du client a échoué.');
            $this->app->redirect('/clients/corbeille');
            return;
        }

        $this->session->set('flash_success', 'Client supprimé définitivement.');
        $this->app->redirect('/clients/corbeille');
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

        $sql = 'SELECT * FROM Customer WHERE id = ?';
        if ($this->clientSoftDeleteDisponible()) {
            $sql .= ' AND deleted_at IS ' . ($supprime ? 'NOT NULL' : 'NULL');
        } elseif ($supprime) {
            return null;
        }

        return $this->ligne($sql, [(int) $id]);
    }

    private function introuvable(): void
    {
        $this->app->response()->status(404);
        $this->app->render('erreur/404', ['error' => 'Client introuvable.']);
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

    /** @return array{0:string,1:string} */
    private function lireSaisie(): array
    {
        $data = $this->app->request()->data;

        return [
            trim((string) ($data['nom'] ?? '')),
            strtolower(trim((string) ($data['email'] ?? ''))),
        ];
    }

    /** @return array<string,string> erreurs indexées par champ */
    private function valider(string $nom, string $email, ?int $idExclu): array
    {
        $erreurs = [];

        if ($nom === '') {
            $erreurs['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($nom) > 100) {
            $erreurs['nom'] = 'Le nom est trop long (100 caractères maximum).';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Email invalide.';
        } else {
            $existant = $this->ligne('SELECT id FROM Customer WHERE email = ?', [$email]);
            if ($existant !== null && (int) $existant['id'] !== $idExclu) {
                $erreurs['email'] = 'Cet email est déjà utilisé par un autre client (vérifiez aussi la corbeille).';
            }
        }

        return $erreurs;
    }

    /**
     * @param array<string,string> $client
     * @param array<string,string> $erreurs
     */
    private function formulaire(string $titre, string $action, array $client, array $erreurs, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('clients/formulaire', [
            'titre'   => $titre,
            'action'  => $action,
            'client'  => $client,
            'erreurs' => $erreurs,
        ]);
    }

    /** @param array<string,mixed> $client */
    private function afficherDefinitif(array $client, ?string $erreur): void
    {
        $this->app->render('commun/confirmation', [
            'titre'   => 'Supprimer définitivement le client',
            'message' => 'Supprimer définitivement ' . $client['nom'] . ' (' . $client['email'] . ') ? Cette action est irréversible.',
            'action'  => '/clients/' . (int) $client['id'] . '/supprimer-definitivement',
            'bouton'  => 'Oui, supprimer définitivement',
            'retour'  => 'clients/corbeille',
            'error'   => $erreur,
        ]);
    }

    private function clientSoftDeleteDisponible(): bool
    {
        if ($this->hasDeletedAt !== null) {
            return $this->hasDeletedAt;
        }

        try {
            $this->ligne('SELECT deleted_at FROM Customer LIMIT 1');
            $this->hasDeletedAt = true;
        } catch (\Throwable $e) {
            $this->hasDeletedAt = false;
        }

        return $this->hasDeletedAt;
    }
}
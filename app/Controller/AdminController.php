<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuditLog;
use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

/**
 * Administration : comptes & rôles (maquette Dashboard - Administrateur),
 * droits par rôle et journal d'audit.
 */
class AdminController
{
    use Requetes;

    private const ROLES = ['Utilisateur', 'Gestionnaire', 'Administrateur'];
    private const PAR_PAGE_JOURNAL = 25;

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

    // ---------- Comptes & rôles ----------

    public function comptes(): void
    {
        $query       = $this->app->request()->query;
        $q           = mb_substr(trim((string) ($query['q'] ?? '')), 0, 100);
        $roleFiltre  = (string) ($query['role'] ?? '');
        if (!in_array($roleFiltre, self::ROLES, true)) {
            $roleFiltre = '';
        }

        $where  = ['1=1'];
        $params = [];
        if ($q !== '') {
            $where[]  = '(u.nom LIKE ? OR u.email LIKE ?)';
            $params[] = '%' . $q . '%';
            $params[] = '%' . $q . '%';
        }
        if ($roleFiltre !== '') {
            $where[] = '(SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
                         WHERE ru.idUser = u.id ORDER BY r.id DESC LIMIT 1) = ?';
            $params[] = $roleFiltre;
        }

        $users = $this->requete(
            'SELECT u.id, u.nom, u.email, u.actif, u.derniere_connexion,
                    (SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
                     WHERE ru.idUser = u.id ORDER BY r.id DESC LIMIT 1) AS role
             FROM User u
             WHERE ' . implode(' AND ', $where) . '
             ORDER BY u.id ASC',
            $params
        );

        $stats = [
            'total'         => (int) ($this->ligne('SELECT COUNT(*) AS n FROM User')['n'] ?? 0),
            'actifs'        => (int) ($this->ligne('SELECT COUNT(*) AS n FROM User WHERE actif = 1')['n'] ?? 0),
            'gestionnaires' => (int) ($this->ligne(
                "SELECT COUNT(DISTINCT ru.idUser) AS n FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE r.nom = 'Gestionnaire'"
            )['n'] ?? 0),
            'utilisateurs'  => (int) ($this->ligne(
                "SELECT COUNT(DISTINCT ru.idUser) AS n FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE r.nom = 'Utilisateur'"
            )['n'] ?? 0),
        ];

        $this->app->render('admin/comptes', [
            'users'       => $users,
            'q'           => $q,
            'role_filtre' => $roleFiltre,
            'roles'       => self::ROLES,
            'stats'       => $stats,
            'current_page' => 'comptes',
        ]);
    }

    public function creerForm(): void
    {
        $this->app->render('admin/compte_form', [
            'errors'       => [],
            'saisie'       => ['nom' => '', 'email' => '', 'role' => 'Utilisateur'],
            'roles'        => self::ROLES,
            'current_page' => 'comptes',
        ]);
    }

    public function creer(): void
    {
        $data = $this->app->request()->data;
        $saisie = [
            'nom'   => trim((string) ($data['nom'] ?? '')),
            'email' => strtolower(trim((string) ($data['email'] ?? ''))),
            'role'  => (string) ($data['role'] ?? 'Utilisateur'),
        ];
        $motdepasse = (string) ($data['motdepasse'] ?? '');

        $errors = [];
        if ($saisie['nom'] === '') {
            $errors['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($saisie['nom']) > 100) {
            $errors['nom'] = 'Le nom est trop long (100 caractères maximum).';
        }
        if (!filter_var($saisie['email'], FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Email invalide.';
        } elseif ($this->ligne('SELECT id FROM User WHERE email = ?', [$saisie['email']]) !== null) {
            $errors['email'] = 'Cet email est déjà utilisé.';
        }
        if (strlen($motdepasse) < 8) {
            $errors['motdepasse'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($motdepasse) > 72) {
            $errors['motdepasse'] = 'Le mot de passe est trop long.';
        }
        if (!in_array($saisie['role'], self::ROLES, true)) {
            $errors['role'] = 'Choisissez un rôle valide.';
        }

        if ($errors !== []) {
            $this->app->response()->status(400);
            $this->app->render('admin/compte_form', [
                'errors'       => $errors,
                'saisie'       => $saisie,
                'roles'        => self::ROLES,
                'current_page' => 'comptes',
            ]);
            return;
        }

        try {
            $this->db->beginTransaction();

            $this->executer(
                'INSERT INTO User (nom, email, motdepasse, actif) VALUES (?, ?, ?, 1)',
                [$saisie['nom'], $saisie['email'], password_hash($motdepasse, PASSWORD_DEFAULT)]
            );
            $userId = (int) $this->db->lastInsertId();
            $role = $this->ligne('SELECT id FROM Role WHERE nom = ?', [$saisie['role']]);
            if ($role === null) {
                throw new \RuntimeException('Rôle introuvable.');
            }
            $this->executer('INSERT INTO RoleUser (idUser, idRole) VALUES (?, ?)', [$userId, (int) $role['id']]);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->app->response()->status(500);
            $this->app->render('admin/compte_form', [
                'errors'       => ['general' => 'Erreur lors de la création du compte.'],
                'saisie'       => $saisie,
                'roles'        => self::ROLES,
                'current_page' => 'comptes',
            ]);
            return;
        }

        AuditLog::enregistrer($this->db, $this->adminId(), 'creation_compte', 'Compte #' . $userId . ' (' . $saisie['email'] . ') créé avec le rôle ' . $saisie['role']);
        $this->session->set('flash_success', 'Compte créé : ' . $saisie['nom'] . ' (' . $saisie['role'] . ').');
        $this->app->redirect('/admin/comptes');
    }

    public function changerRole(string $id): void
    {
        $userId = $this->idValide($id);
        if ($userId === null) {
            $this->introuvable();
            return;
        }
        $user = $this->ligne('SELECT id, nom, email FROM User WHERE id = ?', [$userId]);
        if ($user === null) {
            $this->introuvable();
            return;
        }

        $role = (string) ($this->app->request()->data['role'] ?? '');
        if (!in_array($role, self::ROLES, true)) {
            $this->session->set('flash_error', 'Rôle invalide.');
            $this->app->redirect('/admin/comptes');
            return;
        }
        if ($userId === $this->adminId() && $role !== 'Administrateur') {
            $this->session->set('flash_error', 'Vous ne pouvez pas retirer votre propre rôle Administrateur.');
            $this->app->redirect('/admin/comptes');
            return;
        }

        $roleRow = $this->ligne('SELECT id FROM Role WHERE nom = ?', [$role]);
        if ($roleRow === null) {
            $this->session->set('flash_error', 'Rôle absent de la base.');
            $this->app->redirect('/admin/comptes');
            return;
        }

        try {
            $this->db->beginTransaction();
            $this->executer('DELETE FROM RoleUser WHERE idUser = ?', [$userId]);
            $this->executer('INSERT INTO RoleUser (idUser, idRole) VALUES (?, ?)', [$userId, (int) $roleRow['id']]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'Erreur lors du changement de rôle.');
            $this->app->redirect('/admin/comptes');
            return;
        }

        AuditLog::enregistrer($this->db, $this->adminId(), 'changement_role', 'Compte #' . $userId . ' (' . $user['email'] . ') → ' . $role);
        $this->session->set('flash_success', 'Rôle de ' . $user['nom'] . ' mis à jour : ' . $role . '.');
        $this->app->redirect('/admin/comptes');
    }

    public function basculerActif(string $id): void
    {
        $userId = $this->idValide($id);
        if ($userId === null) {
            $this->introuvable();
            return;
        }
        $user = $this->ligne('SELECT id, nom, email, actif FROM User WHERE id = ?', [$userId]);
        if ($user === null) {
            $this->introuvable();
            return;
        }
        if ($userId === $this->adminId()) {
            $this->session->set('flash_error', 'Vous ne pouvez pas désactiver votre propre compte.');
            $this->app->redirect('/admin/comptes');
            return;
        }

        $nouveau = (int) $user['actif'] === 1 ? 0 : 1;
        $this->executer('UPDATE User SET actif = ? WHERE id = ?', [$nouveau, $userId]);

        AuditLog::enregistrer(
            $this->db,
            $this->adminId(),
            $nouveau === 1 ? 'activation_compte' : 'desactivation_compte',
            'Compte #' . $userId . ' (' . $user['email'] . ')'
        );
        $this->session->set('flash_success', 'Compte ' . $user['nom'] . ' ' . ($nouveau === 1 ? 'activé' : 'désactivé') . '.');
        $this->app->redirect('/admin/comptes');
    }

    public function reinitialiserMotDePasse(string $id): void
    {
        $userId = $this->idValide($id);
        if ($userId === null) {
            $this->introuvable();
            return;
        }
        $user = $this->ligne('SELECT id, nom, email FROM User WHERE id = ?', [$userId]);
        if ($user === null) {
            $this->introuvable();
            return;
        }

        $temporaire = bin2hex(random_bytes(5));
        $this->executer(
            'UPDATE User SET motdepasse = ? WHERE id = ?',
            [password_hash($temporaire, PASSWORD_DEFAULT), $userId]
        );

        // Aucun mot de passe n'est écrit dans le journal.
        AuditLog::enregistrer($this->db, $this->adminId(), 'reinitialisation_mot_de_passe', 'Compte #' . $userId . ' (' . $user['email'] . ')');
        $this->session->set(
            'flash_success',
            'Mot de passe temporaire pour ' . $user['nom'] . ' : ' . $temporaire . ' (à communiquer une seule fois).'
        );
        $this->app->redirect('/admin/comptes');
    }

    // ---------- Droits & sécurité ----------

    public function droits(): void
    {
        $this->app->render('admin/droits', ['current_page' => 'comptes']);
    }

    // ---------- Journal d'audit ----------

    public function journal(): void
    {
        $query  = $this->app->request()->query;
        $action = mb_substr(trim((string) ($query['action'] ?? '')), 0, 60);
        $rawPage = (string) ($query['page'] ?? '1');
        $page = ctype_digit($rawPage) ? max(1, (int) $rawPage) : 1;

        $where  = '1=1';
        $params = [];
        if ($action !== '') {
            $where   .= ' AND a.action = ?';
            $params[] = $action;
        }

        $total = (int) ($this->ligne('SELECT COUNT(*) AS n FROM AuditLog a WHERE ' . $where, $params)['n'] ?? 0);
        $offset = ($page - 1) * self::PAR_PAGE_JOURNAL;
        $lignes = $this->requete(
            'SELECT a.id, a.idUser, a.action, a.details, a.created_at, u.nom AS user_nom
             FROM AuditLog a
             LEFT JOIN User u ON u.id = a.idUser
             WHERE ' . $where . '
             ORDER BY a.created_at DESC, a.id DESC
             LIMIT ' . self::PAR_PAGE_JOURNAL . ' OFFSET ' . $offset,
            $params
        );

        $actions = array_map(
            static fn (array $r): string => (string) $r['action'],
            $this->requete('SELECT DISTINCT action FROM AuditLog ORDER BY action ASC')
        );

        $this->app->render('admin/journal', [
            'lignes'      => $lignes,
            'actions'     => $actions,
            'action'      => $action,
            'total'       => $total,
            'page'        => $page,
            'has_next'    => $page * self::PAR_PAGE_JOURNAL < $total,
            'query'       => array_filter(['action' => $action], static fn ($v) => $v !== ''),
            'current_page' => 'journal',
        ]);
    }

    // ---------- Helpers ----------

    /** @param mixed $id */
    private function idValide($id): ?int
    {
        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            return null;
        }

        return (int) $id;
    }

    private function adminId(): int
    {
        return (int) $this->session->get('user_id');
    }

    private function introuvable(): void
    {
        $this->app->response()->status(404);
        $this->app->render('erreur/404', ['error' => 'Utilisateur introuvable.']);
    }
}

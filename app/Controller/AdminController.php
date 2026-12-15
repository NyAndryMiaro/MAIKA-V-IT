<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\AuditLogService;
use App\Utils\Csrf;
use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

/** Pages réservées à l’administration : journal d’audit et gestion des rôles. */
class AdminController
{
    use Requetes;

    private const ALLOWED_ROLES = ['Utilisateur', 'Gestionnaire', 'Administrateur'];

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var AuditLogService */
    private $auditLog;

    /** @param Engine $app */
    public function __construct(Engine $app, SimplePdo $db, Session $session, AuditLogService $auditLog)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->auditLog = $auditLog;
    }

    public function journal(): void
    {
        $result = $this->auditLog->search($this->app->request()->query->getData());
        $this->app->render('admin/journal', [
            'logs' => $result['rows'],
            'total' => $result['total'],
            'page' => $result['page'],
            'hasNext' => $result['hasNext'],
            'filters' => $result['filters'],
            'users' => $this->auditLog->users(),
            'actions' => AuditLogService::actions(),
        ]);
    }

    public function utilisateurs(): void
    {
        $users = $this->requete(
            'SELECT u.id, u.nom,
                    (SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
                     WHERE ru.idUser = u.id ORDER BY r.id DESC LIMIT 1) AS role
             FROM User u ORDER BY u.nom ASC, u.id ASC'
        );
        $roles = $this->requete('SELECT id, nom FROM Role ORDER BY id ASC');

        $this->app->render('admin/utilisateurs', [
            'users' => $users,
            'roles' => $roles,
            'csrf_token' => Csrf::token($this->session),
        ]);
    }

    /** @param mixed $id */
    public function changerRole($id): void
    {
        $data = $this->app->request()->data;
        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->session->set('flash_error', 'Le formulaire a expiré. Veuillez réessayer.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            $this->session->set('flash_error', 'Utilisateur invalide.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $targetId = (int) $id;
        $newRole = trim((string) ($data['role'] ?? ''));
        if (!in_array($newRole, self::ALLOWED_ROLES, true)) {
            $this->session->set('flash_error', 'Rôle invalide.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $target = $this->ligne('SELECT id FROM User WHERE id = ?', [$targetId]);
        $roleRow = $this->ligne('SELECT id, nom FROM Role WHERE nom = ?', [$newRole]);
        if ($target === null || $roleRow === null) {
            $this->session->set('flash_error', 'Utilisateur ou rôle introuvable.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $currentRoleValue = $this->db->fetchField(
            'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole
             WHERE ru.idUser = ? ORDER BY r.id DESC LIMIT 1',
            [$targetId]
        );
        $currentRole = is_string($currentRoleValue) ? $currentRoleValue : '';
        if ($currentRole === $newRole) {
            $this->session->set('flash_success', 'Aucun changement de rôle nécessaire.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $actorId = (int) $this->session->get('user_id');
        if ($targetId === $actorId) {
            $this->session->set('flash_error', 'Vous ne pouvez pas modifier votre propre rôle.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        if ($currentRole === 'Administrateur' && $newRole !== 'Administrateur') {
            $administrators = (int) $this->db->fetchField(
                'SELECT COUNT(DISTINCT ru.idUser)
                 FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE r.nom = ?',
                ['Administrateur']
            );
            if ($administrators <= 1) {
                $this->session->set('flash_error', 'Le dernier administrateur ne peut pas être rétrogradé.');
                $this->app->redirect('/admin/utilisateurs');
                return;
            }
        }

        $this->db->beginTransaction();
        try {
            $delete = $this->db->prepare('DELETE FROM RoleUser WHERE idUser = ?');
            $delete->execute([$targetId]);
            $insert = $this->db->prepare('INSERT INTO RoleUser (idUser, idRole) VALUES (?, ?)');
            $insert->execute([$targetId, (int) $roleRow['id']]);

            $this->auditLog->record(
                $currentRole === '' ? 'user_role_assigned' : 'user_role_changed',
                $actorId,
                $targetId,
                'User',
                $targetId,
                ['from_role' => $currentRole, 'to_role' => $newRole]
            );
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->session->set('flash_error', 'Impossible de modifier le rôle.');
            $this->app->redirect('/admin/utilisateurs');
            return;
        }

        $this->session->set('flash_success', 'Rôle de l’utilisateur mis à jour.');
        $this->app->redirect('/admin/utilisateurs');
    }
}
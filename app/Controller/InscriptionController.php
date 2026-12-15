<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Role;
use App\Model\RoleUser;
use App\Model\User;
use App\Utils\AuditLogService;
use App\Utils\Csrf;
use App\Utils\EmailVerificationService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class InscriptionController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var EmailVerificationService */
    private $emailVerification;

    /** @var AuditLogService */
    private $auditLog;

    /**
    * @param Engine $app
     */
    public function __construct(
        Engine $app,
        SimplePdo $db,
        Session $session,
        EmailVerificationService $emailVerification,
        AuditLogService $auditLog
    )
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->emailVerification = $emailVerification;
        $this->auditLog = $auditLog;
    }

    /** Le formulaire d'inscription est sur la page combinée /login. */
    public function formulaire(): void
    {
        $this->app->redirect('/login');
    }

    public function inscrire(): void
    {
        $data = $this->app->request()->data;

        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->app->response()->status(403);
            $this->afficherErreurs(['general' => 'Le formulaire a expiré. Veuillez réessayer.'], '', '', 403);
            return;
        }

        $nom          = trim((string) ($data['nom'] ?? ''));
        $email        = strtolower(trim((string) ($data['email'] ?? '')));
        $motdepasse   = (string) ($data['motdepasse'] ?? '');
        $confirmation = (string) ($data['confirmation'] ?? '');

        $erreurs = [];

        if ($nom === '') {
            $erreurs['nom'] = 'Le nom est obligatoire.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Email invalide.';
        }
        if (strlen($motdepasse) < 8) {
            $erreurs['motdepasse'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($motdepasse) > 72) {
            $erreurs['motdepasse'] = 'Le mot de passe est trop long.';
        }
        if ($motdepasse !== $confirmation) {
            $erreurs['confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        if (!isset($erreurs['email'])) {
            $existant = new User($this->db);
            $existant->eq('email', $email)->find();
            if ($existant->isHydrated()) {
                $erreurs['email'] = 'Cet email est déjà utilisé.';
            }
        }

        if ($erreurs !== []) {
            $this->afficherErreurs($erreurs, $nom, $email, 400);
            return;
        }

        try {
            // Utilisateur et rôle sont enregistrés ensemble : tout ou rien
            $this->db->beginTransaction();

            $role = new Role($this->db);
            $role->eq('nom', 'Utilisateur')->find();

            if (!$role->isHydrated()) {
                throw new \RuntimeException('Le rôle Utilisateur est absent de la base.');
            }

            $user = new User($this->db);
            $user->nom        = $nom;
            $user->email      = $email;
            $user->motdepasse = password_hash($motdepasse, PASSWORD_DEFAULT);
            $user->insert();

            $roleUser = new RoleUser($this->db);
            $roleUser->idUser = (int) $user->id;
            $roleUser->idRole = (int) $role->id;
            $roleUser->insert();

            $this->auditLog->record(
                'user_role_assigned',
                null,
                (int) $user->id,
                'User',
                (int) $user->id,
                ['to_role' => 'Utilisateur']
            );

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }

            $doublon = $e instanceof \PDOException && (string) $e->getCode() === '23000';

            $this->afficherErreurs(
                $doublon ? ['email' => 'Cet email est déjà utilisé.'] : ['general' => 'Erreur lors de l\'inscription.'],
                $nom,
                $email,
                $doublon ? 400 : 500
            );
            return;
        }

        $sent = $this->emailVerification->issue((int) $user->id, $email);
        $this->session->set(
            $sent ? 'flash_success' : 'flash_error',
            $sent
                ? 'Compte créé. Un lien de vérification a été envoyé à ' . $email . '.'
                : 'Compte créé, mais l’envoi du lien a échoué. Utilisez le formulaire de renvoi ci-dessous.'
        );
        $this->app->redirect('/login');
    }

    /**
     * @param string[] $erreurs
     */
    private function afficherErreurs(array $erreurs, string $nom, string $email, int $status): void
    {
        $this->app->response()->status($status);
        $this->app->render('authentification/login-inscription', [
            'register_errors' => $erreurs,
            'old_register'    => ['name' => $nom, 'email' => $email],
            'csrf_token'      => Csrf::token($this->session),
        ]);
    }
}
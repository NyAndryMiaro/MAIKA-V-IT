<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Role;
use App\Model\RoleUser;
use App\Model\User;
use flight\database\SimplePdo;
use flight\Engine;

class InscriptionController
{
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

    /** Le formulaire d'inscription est sur la page combinée /login. */
    public function formulaire(): void
    {
        $this->app->redirect('/login');
    }

    public function inscrire(): void
    {
        $data = $this->app->request()->data;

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

        $this->app->redirect('/login?inscrit=1');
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
        ]);
    }
}
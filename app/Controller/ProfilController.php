<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Requetes;
use App\Utils\Csrf;
use App\Utils\EmailVerificationService;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class ProfilController
{
    use Requetes;

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var EmailVerificationService */
    private $emailVerification;

    /**
    * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session, EmailVerificationService $emailVerification)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->emailVerification = $emailVerification;
    }

    public function index(): void
    {
        $user = $this->utilisateur();
        $this->afficher($user, [], []);
    }

    /** Seuls « nom » et « email » sont lus : un champ « role » envoyé est ignoré. */
    public function modifier(): void
    {
        $data  = $this->app->request()->data;
        $nom   = trim((string) ($data['nom'] ?? ''));
        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $id    = $this->userId();

        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $user = $this->utilisateur();
            $this->afficher($user, ['general' => 'Le formulaire a expiré. Veuillez réessayer.'], [], 403);
            return;
        }

        $erreurs = [];
        if ($nom === '') {
            $erreurs['nom'] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($nom) > 100) {
            $erreurs['nom'] = 'Le nom est trop long (100 caractères maximum).';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs['email'] = 'Email invalide.';
        } else {
            $autre = $this->ligne(
                'SELECT id FROM User
                 WHERE id != ? AND (email = ? OR id IN (
                     SELECT user_id FROM EmailVerification WHERE target_email = ?
                 ))',
                [$id, $email, $email]
            );
            if ($autre !== null) {
                $erreurs['email'] = 'Cet email est déjà utilisé par un autre compte.';
            }
        }

        if ($erreurs !== []) {
            $this->afficher(['nom' => $nom, 'email' => $email], $erreurs, [], 400);
            return;
        }

        $user = $this->utilisateur();
        $currentEmail = strtolower((string) $user['email']);
        $this->executer('UPDATE User SET nom = ? WHERE id = ?', [$nom, $id]);
        $this->session->set('user_nom', $nom);

        if ($email !== $currentEmail) {
            $sent = $this->emailVerification->issue($id, $email);
            $this->session->set(
                $sent ? 'flash_success' : 'flash_error',
                $sent
                    ? 'Profil mis à jour. Confirmez la nouvelle adresse via le lien envoyé à ' . $email . '. Votre adresse actuelle reste active jusque-là.'
                    : 'Profil mis à jour, mais l’envoi du lien a échoué. Votre adresse actuelle reste active; réessayez plus tard.'
            );
            $this->app->redirect('/profil');
            return;
        }

        // Une nouvelle soumission de l'adresse actuelle annule une demande en attente.
        $this->executer('DELETE FROM EmailVerification WHERE user_id = ?', [$id]);

        $this->session->set('flash_success', 'Profil mis à jour.');
        $this->app->redirect('/profil');
    }

    public function motDePasse(): void
    {
        $data         = $this->app->request()->data;
        $ancien       = (string) ($data['ancien'] ?? '');
        $nouveau      = (string) ($data['nouveau'] ?? '');
        $confirmation = (string) ($data['confirmation'] ?? '');

        $user = $this->utilisateur();

        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->afficher($user, [], ['general' => 'Le formulaire a expiré. Veuillez réessayer.'], 403);
            return;
        }

        $erreurs = [];
        if (!password_verify($ancien, (string) $user['motdepasse'])) {
            $erreurs['ancien'] = 'L\'ancien mot de passe est incorrect.';
        }
        if (strlen($nouveau) < 8) {
            $erreurs['nouveau'] = 'Le mot de passe doit contenir au moins 8 caractères.';
        } elseif (strlen($nouveau) > 72) {
            $erreurs['nouveau'] = 'Le mot de passe est trop long.';
        }
        if ($nouveau !== $confirmation) {
            $erreurs['confirmation'] = 'Les mots de passe ne correspondent pas.';
        }

        if ($erreurs !== []) {
            $this->afficher(['nom' => (string) $user['nom'], 'email' => (string) $user['email']], [], $erreurs, 400);
            return;
        }

        $this->executer('UPDATE User SET motdepasse = ? WHERE id = ?', [password_hash($nouveau, PASSWORD_DEFAULT), $this->userId()]);
        $this->session->regenerate(true);
        Csrf::renew($this->session);

        $this->session->set('flash_success', 'Mot de passe modifié.');
        $this->app->redirect('/profil');
    }

    private function userId(): int
    {
        return (int) $this->session->get('user_id');
    }

    /** @return array<string,mixed> */
    private function utilisateur(): array
    {
        return $this->ligne(
            'SELECT u.id, u.nom, u.email, u.motdepasse, u.email_verified_at, ev.target_email AS pending_email
             FROM User u LEFT JOIN EmailVerification ev ON ev.user_id = u.id WHERE u.id = ?',
            [$this->userId()]
        ) ?? [];
    }

    /**
    * @param array<string,mixed> $user
     * @param array<string,string> $erreursProfil
     * @param array<string,string> $erreursMdp
     */
    private function afficher(array $user, array $erreursProfil, array $erreursMdp, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('profil/index', [
            'user'           => $user,
            'erreurs_profil' => $erreursProfil,
            'erreurs_mdp'    => $erreursMdp,
            'csrf_token'     => Csrf::token($this->session),
        ]);
    }
}
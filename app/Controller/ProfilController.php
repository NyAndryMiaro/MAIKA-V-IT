<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Requetes;
use App\Utils\Csrf;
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
                'SELECT id FROM User WHERE id != ? AND email = ?',
                [$id, $email]
            );
            if ($autre !== null) {
                $erreurs['email'] = 'Cet email est déjà utilisé par un autre compte.';
            }
        }

        if ($erreurs !== []) {
            $this->afficher(['nom' => $nom, 'email' => $email], $erreurs, [], 400);
            return;
        }

        $this->executer('UPDATE User SET nom = ?, email = ? WHERE id = ?', [$nom, $email, $id]);
        $this->session->set('user_nom', $nom);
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
            'SELECT id, nom, email, motdepasse FROM User WHERE id = ?',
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
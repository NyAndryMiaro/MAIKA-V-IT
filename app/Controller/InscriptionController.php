<?php

declare(strict_types=1);

namespace App\Controller;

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

    public function formulaire(): void
    {
        $this->afficher([
            'succes' => $this->app->request()->query['succes'] === '1',
        ]);
    }

    public function inscrire(): void
    {
        $data = $this->app->request()->data;

        $nom          = trim((string) ($data['nom'] ?? ''));
        $email        = strtolower(trim((string) ($data['email'] ?? '')));
        $motdepasse   = (string) ($data['motdepasse'] ?? '');
        $confirmation = (string) ($data['confirmation'] ?? '');

        $anciens = ['nom' => $nom, 'email' => $email];
        $erreurs = [];

        if ($nom === '') {
            $erreurs[] = 'Le nom est obligatoire.';
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'Email invalide.';
        }
        if (strlen($motdepasse) < 8) {
            $erreurs[] = 'Le mot de passe doit contenir au moins 8 caractères.';
        }
        // bcrypt ignore tout ce qui dépasse 72 octets
        if (strlen($motdepasse) > 72) {
            $erreurs[] = 'Le mot de passe est trop long.';
        }
        if ($motdepasse !== $confirmation) {
            $erreurs[] = 'Les mots de passe ne correspondent pas.';
        }

        if ($erreurs === []) {
            $existant = new User($this->db);
            $existant->eq('email', $email)->find();

            if ($existant->isHydrated()) {
                $erreurs[] = 'Cet email est déjà utilisé.';
            }
        }

        if ($erreurs !== []) {
            $this->app->response()->status(400);
            $this->afficher(['erreurs' => $erreurs, 'anciens' => $anciens]);
            return;
        }

        try {
            $user = new User($this->db);
            $user->nom        = $nom;
            $user->email      = $email;
            $user->motdepasse = password_hash($motdepasse, PASSWORD_DEFAULT);
            $user->insert();
        } catch (\PDOException $e) {
            // 23000 / 23505 : contrainte d'unicité (deux inscriptions simultanées)
            $doublon = in_array((string) $e->getCode(), ['23000', '23505'], true);

            $this->app->response()->status($doublon ? 400 : 500);
            $this->afficher([
                'erreurs' => [$doublon ? 'Cet email est déjà utilisé.' : 'Erreur lors de l\'inscription.'],
                'anciens' => $anciens,
            ]);
            return;
        }

        $this->app->redirect('/inscription?succes=1');
    }

    /**
     * @param array<string, mixed> $donnees
     */
    private function afficher(array $donnees = []): void
    {
        $this->app->render('auth/inscription', array_merge([
            'erreurs' => [],
            'anciens' => ['nom' => '', 'email' => ''],
            'succes'  => false,
        ], $donnees));
    }
}
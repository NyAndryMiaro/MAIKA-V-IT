<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Customer;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class ClientController
{
    private const PAR_PAGE = 5;

    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    // ---------- Liste + pagination ----------

    public function liste(): void
    {
        $rawPage = $this->app->request()->query['page'] ?? '1';
        $page    = ctype_digit((string) $rawPage) ? max(1, (int) $rawPage) : 1;

        $customer = new Customer($this->db);
        $total    = $customer->countAll();
        $clients  = $customer->findPages($page, self::PAR_PAGE);

        $this->app->render('clients/liste', [
            'clients' => $clients,
            'page'    => $page,
            'hasNext' => ($page * self::PAR_PAGE) < $total,
            'total'   => $total,
        ]);
    }

    // ---------- Détail ----------

    public function detail($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->app->render('clients/detail', ['client' => $client->getData()]);
    }

    // ---------- Création ----------

    public function creerForm(): void
    {
        $this->afficherFormulaire('Nouveau client', '/clients/creer', ['nom' => '', 'email' => ''], []);
    }

    public function creer(): void
    {
        [$nom, $email] = $this->lireSaisie();
        $erreurs = $this->valider($nom, $email, null);

        if ($erreurs !== []) {
            $this->afficherFormulaire('Nouveau client', '/clients/creer', ['nom' => $nom, 'email' => $email], $erreurs, 400);
            return;
        }

        try {
            $client = new Customer($this->db);
            $client->nom   = $nom;
            $client->email = $email;
            $client->insert();
        } catch (\Throwable $e) {
            $this->afficherFormulaire('Nouveau client', '/clients/creer', ['nom' => $nom, 'email' => $email],
                ['Erreur lors de l\'enregistrement du client.'], 500);
            return;
        }

        $this->session->set('flash_success', 'Client créé avec succès.');
        $this->app->redirect('/clients');
    }

    // ---------- Modification ----------

    public function modifierForm($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->afficherFormulaire(
            'Modifier le client',
            '/clients/' . (int) $id . '/modifier',
            ['nom' => $client->nom, 'email' => $client->email],
            []
        );
    }

    public function modifier($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        [$nom, $email] = $this->lireSaisie();
        $erreurs = $this->valider($nom, $email, (int) $client->id);
        $action  = '/clients/' . (int) $id . '/modifier';

        if ($erreurs !== []) {
            $this->afficherFormulaire('Modifier le client', $action, ['nom' => $nom, 'email' => $email], $erreurs, 400);
            return;
        }

        try {
            $client->nom   = $nom;
            $client->email = $email;
            $client->update();
        } catch (\Throwable $e) {
            $this->afficherFormulaire('Modifier le client', $action, ['nom' => $nom, 'email' => $email],
                ['Erreur lors de la modification du client.'], 500);
            return;
        }

        $this->session->set('flash_success', 'Client modifié avec succès.');
        $this->app->redirect('/clients/' . (int) $id);
    }

    // ---------- Suppression avec confirmation ----------

    public function supprimerForm($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        $this->app->render('clients/supprimer', ['client' => $client->getData(), 'error' => null]);
    }

    public function supprimer($id): void
    {
        $client = $this->trouver($id);
        if ($client === null) {
            $this->introuvable();
            return;
        }

        try {
            $client->delete();
        } catch (\Throwable $e) {
            // Typiquement : le client a déjà des commandes (clé étrangère)
            $this->app->response()->status(409);
            $this->app->render('clients/supprimer', [
                'client' => $client->getData(),
                'error'  => 'Impossible de supprimer ce client : il est lié à des commandes.',
            ]);
            return;
        }

        $this->session->set('flash_success', 'Client supprimé.');
        $this->app->redirect('/clients');
    }

    // ---------- Helpers privés ----------

    /** @param mixed $id */
    private function trouver($id): ?Customer
    {
        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            return null;
        }

        $client = new Customer($this->db);
        $client->find((int) $id);

        return $client->isHydrated() ? $client : null;
    }

    private function introuvable(): void
    {
        $this->app->response()->status(404);
        $this->app->render('erreur/404', ['error' => 'Client introuvable.']);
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

    /** @return string[] */
    private function valider(string $nom, string $email, ?int $idExclu): array
    {
        $erreurs = [];

        if ($nom === '') {
            $erreurs[] = 'Le nom est obligatoire.';
        } elseif (mb_strlen($nom) > 100) {
            $erreurs[] = 'Le nom est trop long (100 caractères maximum).';
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreurs[] = 'Email invalide.';
        } else {
            $existant = new Customer($this->db);
            $existant->eq('email', $email)->find();

            if ($existant->isHydrated() && (int) $existant->id !== $idExclu) {
                $erreurs[] = 'Cet email est déjà utilisé par un autre client.';
            }
        }

        return $erreurs;
    }

    /**
     * @param array<string,string> $client
     * @param string[]             $erreurs
     */
    private function afficherFormulaire(string $titre, string $action, array $client, array $erreurs, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('clients/formulaire', [
            'titre'   => $titre,
            'action'  => $action,
            'client'  => $client,
            'erreurs' => $erreurs,
        ]);
    }
}
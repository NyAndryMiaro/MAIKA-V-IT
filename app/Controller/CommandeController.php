<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\CommandeModel;
use App\Model\CommandeLine;
use App\Model\Customer;
use App\Model\Product;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use App\Utils\CommandeFiltre;
use App\Utils\CommandeStatutService;
use App\Utils\Csrf;
use App\Utils\ListeParams;
use App\Utils\Requetes;
use PDO;


class CommandeController
{
    use Requetes;
    private const PAR_PAGE = 10;

    private const STATUTS = [
        'draft'     => 'Brouillon',
        'validated' => 'Validée',
        'delivered' => 'Livrée',
        'cancelled' => 'Annulée',
    ];

    private const LIBELLES_ACTIONS = [
        'validated' => 'Valider la commande',
        'delivered' => 'Marquer comme livrée',
        'cancelled' => 'Annuler la commande',
    ];

    private const ROLES_GESTION = ['Gestionnaire', 'Administrateur'];

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var CommandeStatutService */
    private $statutService;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session, CommandeStatutService $statutService)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
        $this->statutService = $statutService;
    }

    // ---------- Liste ----------

    public function liste(): void
    {
        $colonnes = ['id' => 'c.id', 'date' => 'c.date', 'client' => 'cu.nom', 'statut' => 'c.statut', 'total' => 'c.total'];
        $query    = $this->app->request()->query;
        $p        = ListeParams::lire($query, $colonnes, 'id');
        $f        = CommandeFiltre::lire($query);

        [$where, $params] = CommandeFiltre::conditions($f);

        $gestion = $this->estGestionnaire();
        if (!$gestion) {
            $where[]  = 'c.idUser = ?';
            $params[] = $this->userId();
        }

        $clause = $where === [] ? '' : 'WHERE ' . implode(' AND ', $where);
        $from   = 'FROM Commande c
                   LEFT JOIN Customer cu ON cu.id = c.idCustomer
                   LEFT JOIN User u ON u.id = c.idUser ';

        $resume = $this->ligne('SELECT COUNT(*) AS n, COALESCE(SUM(c.total), 0) AS somme ' . $from . $clause, $params);
        $total  = (int) ($resume['n'] ?? 0);

        $offset    = ($p['page'] - 1) * self::PAR_PAGE;
        $commandes = $this->requete(
            'SELECT c.*, cu.nom AS client_nom, u.nom AS user_nom ' . $from . $clause
            . ' ORDER BY ' . $p['colonne'] . ' ' . $p['ordre'] . ', c.id DESC'
            . ' LIMIT ' . self::PAR_PAGE . ' OFFSET ' . $offset,
            $params
        );

        $this->app->render('commandes/liste', [
            'commandes' => $commandes,
            'statuts'   => self::STATUTS,
            'gestion'   => $gestion,
            'page'      => $p['page'],
            'hasNext'   => ($p['page'] * self::PAR_PAGE) < $total,
            'total'     => $total,
            'somme'     => (float) ($resume['somme'] ?? 0),
            'query'     => array_filter(
                array_merge(['tri' => $p['tri'], 'ordre' => $p['ordre']], $f),
                static fn ($v) => $v !== ''
            ),
        ]);
    }

    // ---------- Détail ----------

    /** @param mixed $id */
    public function detail($id): void
    {
        $commande = $this->chargerAutorise($id);
        if ($commande === null) {
            return;
        }

        $actions = [];
        foreach ($this->transitionsPermises($commande) as $cible) {
            $actions[] = ['statut' => $cible, 'libelle' => self::LIBELLES_ACTIONS[$cible]];
        }

        $this->app->render('commandes/detail', [
            'commande' => $commande,
            'lignes'   => $this->chargerLignes((int) $commande['id']),
            'statuts'  => self::STATUTS,
            'actions'  => $actions,
            'gestion'  => $this->estGestionnaire(),
            'historique_statuts' => $this->statutService->historique((int) $commande['id']),
        ]);
    }

    // ---------- Création ----------

    public function creerCommande(): void
    {
        $this->afficherFormulaire(
            'Nouvelle commande',
            '/commande/create',
            ['nom' => '', 'email' => '', 'lignes_brutes' => []]
        );
    }

    public function creer(): void
    {
        [$erreur, $saisie] = $this->lireEtValider();
        if ($erreur !== null) {
            $this->afficherFormulaire('Nouvelle commande', '/commande/create', $saisie, $erreur, 400);
            return;
        }

        try {
            $this->db->beginTransaction();

            $idCommande = CommandeModel::creer([
                'idCustomer' => $this->resoudreClient($saisie['nom'], $saisie['email']),
                'idUser'     => $this->userId(),
                'date'       => date('Y-m-d H:i:s'),
                'total'      => 0.0,
                'statut'     => 'draft',
            ], $this->db);

            $this->statutService->enregistrerEtatInitial($idCommande, 'draft', $this->userId());
            $this->enregistrerLignes($idCommande, $saisie['lignes']);
            $this->recalculerTotal($idCommande);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->afficherFormulaire('Nouvelle commande', '/commande/create', $saisie,
                'Erreur lors de l\'enregistrement de la commande.', 500);
            return;
        }

        $this->session->set('flash_success', 'Commande créée (brouillon).');
        $this->app->redirect('/commandes/' . $idCommande);
    }

    // ---------- Modification des lignes (brouillon uniquement) ----------

    /** @param mixed $id */
    public function modifierForm($id): void
    {
        $commande = $this->chargerAutorise($id);
        if ($commande === null) {
            return;
        }
        if ($commande['statut'] !== 'draft') {
            $this->refuser(409, 'Seule une commande en brouillon peut être modifiée.');
            return;
        }

        $lignesBrutes = [];
        foreach ($this->chargerLignes((int) $commande['id']) as $l) {
            $lignesBrutes[] = ['idProduct' => (int) $l['idProduct'], 'quantite' => (float) $l['quantite']];
        }

        $this->afficherFormulaire(
            'Modifier la commande n° ' . (int) $commande['id'],
            '/commandes/' . (int) $commande['id'] . '/modifier',
            [
                'nom'           => (string) ($commande['client_nom'] ?? ''),
                'email'         => (string) ($commande['client_email'] ?? ''),
                'lignes_brutes' => $lignesBrutes,
            ]
        );
    }

    /** @param mixed $id */
    public function modifier($id): void
    {
        $commande = $this->chargerAutorise($id);
        if ($commande === null) {
            return;
        }
        if ($commande['statut'] !== 'draft') {
            $this->refuser(409, 'Seule une commande en brouillon peut être modifiée.');
            return;
        }

        $idCommande = (int) $commande['id'];
        $action     = '/commandes/' . $idCommande . '/modifier';
        $titre      = 'Modifier la commande n° ' . $idCommande;

        [$erreur, $saisie] = $this->lireEtValider();
        if ($erreur !== null) {
            $this->afficherFormulaire($titre, $action, $saisie, $erreur, 400);
            return;
        }

        try {
            $this->db->beginTransaction();

            $donnees = array_merge($commande, [
                'idCustomer' => $this->resoudreClient($saisie['nom'], $saisie['email']),
            ]);
            CommandeModel::modifier($idCommande, $donnees, $this->db);

            $this->executer('DELETE FROM CommandeLine WHERE idOrder = ?', [$idCommande]);
            $this->enregistrerLignes($idCommande, $saisie['lignes']);
            $this->recalculerTotal($idCommande);

            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            $this->afficherFormulaire($titre, $action, $saisie, 'Erreur lors de la modification de la commande.', 500);
            return;
        }

        $this->session->set('flash_success', 'Commande modifiée.');
        $this->app->redirect('/commandes/' . $idCommande);
    }

    // ---------- Changement de statut (validation, livraison, annulation) ----------

    /** @param mixed $id */
    public function changerStatut($id): void
    {
        $data = $this->app->request()->data;
        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->refuser(403, 'Le formulaire a expiré. Veuillez réessayer.');
            return;
        }

        $commande = $this->chargerAutorise($id);
        if ($commande === null) {
            return;
        }

        $cible = (string) ($data['statut'] ?? '');
        $ancienStatut = $this->statutService->changer(
            (int) $commande['id'],
            $cible,
            $this->userId(),
            $this->estGestionnaire()
        );
        if ($ancienStatut === null) {
            $this->refuser(409, 'Ce changement de statut n\'est pas autorisé pour votre rôle ou pour l\'état actuel de la commande.');
            return;
        }

        $this->session->set('flash_success', 'Statut mis à jour : ' . self::STATUTS[$cible] . '.');
        $this->app->redirect('/commandes/' . (int) $commande['id']);
    }

    // ---------- Règles de droits ----------

    private function estGestionnaire(): bool
    {
        return in_array($this->session->get('user_role'), self::ROLES_GESTION, true);
    }

    private function userId(): int
    {
        return (int) $this->session->get('user_id');
    }

    /**
     * Un utilisateur n'accède qu'à ses commandes ; gestionnaire et administrateur à toutes.
     *
     * @param array<string,mixed> $commande
     */
    private function peutAcceder(array $commande): bool
    {
        return $this->estGestionnaire() || (int) ($commande['idUser'] ?? 0) === $this->userId();
    }

    /**
     * La validation est permise au propriétaire ; livraison et annulation au personnel de gestion.
     *
     * @param array<string,mixed> $commande
     * @return string[]
     */
    private function transitionsPermises(array $commande): array
    {
        return CommandeStatutService::transitionsPermises(
            (string) $commande['statut'],
            $this->estGestionnaire()
        );
    }

    // ---------- Accès aux données ----------

    /**
     * Charge la commande si elle existe et si l'utilisateur y a droit, sinon affiche l'erreur.
     *
     * @param mixed $id
     * @return array<string,mixed>|null
     */
    private function chargerAutorise($id): ?array
    {
        if (!ctype_digit((string) $id) || (int) $id <= 0) {
            $this->refuser(404, 'Commande introuvable.');
            return null;
        }

        $commande = CommandeModel::trouver((int) $id, $this->db);

        if ($commande === null) {
            $this->refuser(404, 'Commande introuvable.');
            return null;
        }

        if (!$this->peutAcceder($commande)) {
            $this->refuser(403, 'Accès refusé : cette commande ne vous appartient pas.');
            return null;
        }

        // Champs attendus par les vues (anciennement fournis par les JOIN)
        $client = $commande['idCustomer'] !== null
            ? $this->ligne('SELECT nom, email FROM Customer WHERE id = ?', [(int) $commande['idCustomer']])
            : null;
        $user = $commande['idUser'] !== null
            ? $this->ligne('SELECT nom FROM User WHERE id = ?', [(int) $commande['idUser']])
            : null;

        $commande['client_nom']   = $client['nom'] ?? null;
        $commande['client_email'] = $client['email'] ?? null;
        $commande['user_nom']     = $user['nom'] ?? null;

        return $commande;
    }

    /** @return array<int,array<string,mixed>> */
    private function chargerLignes(int $idCommande): array
    {
        return $this->requete(
            'SELECT cl.*, p.nom AS produit_nom, (cl.unit_price * cl.quantite) AS sous_total
             FROM CommandeLine cl
             JOIN Product p ON p.id = cl.idProduct
             WHERE cl.idOrder = ?
             ORDER BY cl.id ASC',
            [$idCommande]
        );
    }

    /**
     * Le total est toujours recalculé depuis les lignes (prix unitaire copié x quantité).
     */
    private function recalculerTotal(int $idCommande): void
    {
        $res = $this->ligne(
            'SELECT COALESCE(SUM(unit_price * quantite), 0) AS total FROM CommandeLine WHERE idOrder = ?',
            [$idCommande]
        );

        $commande = CommandeModel::trouver($idCommande, $this->db);
        $commande['total'] = (float) ($res['total'] ?? 0);
        CommandeModel::modifier($idCommande, $commande, $this->db);
    }

    /**
     * @param array<int,array{idProduct:int,quantite:float,unit_price:float}> $lignes
     */
    private function enregistrerLignes(int $idCommande, array $lignes): void
    {
        foreach ($lignes as $l) {
            $ligne = new CommandeLine($this->db);
            $ligne->idOrder    = $idCommande;
            $ligne->idProduct  = $l['idProduct'];
            $ligne->quantite   = $l['quantite'];
            $ligne->unit_price = $l['unit_price']; // prix figé au moment de l'enregistrement
            $ligne->insert();
        }
    }

    /** Réutilise le client ayant le même email, sinon le crée. */
    private function resoudreClient(string $nom, string $email): ?int
    {
        if ($nom === '') {
            return null;
        }

        $existant = new Customer($this->db);
        $existant->eq('email', $email)->find();
        if ($existant->isHydrated()) {
            return (int) $existant->id;
        }

        $client = new Customer($this->db);
        $client->nom   = $nom;
        $client->email = $email;
        $client->insert();

        return (int) $client->id;
    }

    // ---------- Validation ----------

    /**
     * @return array{0:?string,1:array<string,mixed>}
     */
    private function lireEtValider(): array
    {
        $data   = $this->app->request()->data;
        $client = $data['client'] ?? [];
        $lignes = $data['lignes'] ?? [];
        $client = is_array($client) ? $client : [];
        $lignes = is_array($lignes) ? $lignes : [];

        $nom   = trim((string) ($client['nom'] ?? ''));
        $email = strtolower(trim((string) ($client['email'] ?? '')));

        $brutes = [];
        foreach ($lignes as $l) {
            if (!is_array($l)) {
                continue;
            }
            $brutes[] = [
                'idProduct' => (int) ($l['idProduct'] ?? 0),
                'quantite'  => (float) ($l['quantite'] ?? 0),
            ];
        }

        $saisie = ['nom' => $nom, 'email' => $email, 'lignes_brutes' => $brutes, 'lignes' => []];

        if (($nom === '') !== ($email === '')) {
            return ['Renseigne le nom et l\'email du client, ou laisse les deux vides.', $saisie];
        }
        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['Email invalide.', $saisie];
        }
        if ($brutes === []) {
            return ['Ajoute au moins une ligne de produit.', $saisie];
        }

        foreach ($brutes as $l) {
            if ($l['idProduct'] <= 0 || $l['quantite'] <= 0) {
                return ['Ligne invalide : produit ou quantité manquant.', $saisie];
            }

            $product = new Product($this->db);
            $product->find($l['idProduct']);
            if (!$product->isHydrated()) {
                return ['Produit introuvable (id ' . $l['idProduct'] . ').', $saisie];
            }

            $saisie['lignes'][] = [
                'idProduct'  => $l['idProduct'],
                'quantite'   => $l['quantite'],
                'unit_price' => (float) $product->prix,
            ];
        }

        $erreurCommande = $this->validerCommande([
            'statut'     => 'draft',
            'date'       => date('Y-m-d'),
            'total'      => 0,
            'idCustomer' => null,
            'idUser'     => $this->userId(),
        ]);
        if ($erreurCommande !== null) {
            return [$erreurCommande, $saisie];
        }

        return [null, $saisie];
    }

    /**
     * Appelle la validation partagée du modèle pour les champs de commande.
     *
     * @param array<string,mixed> $donnees
     */
    private function validerCommande(array $donnees): ?string
    {
        $date = is_string($donnees['date'] ?? null) ? substr($donnees['date'], 0, 10) : '';
        $erreurs = CommandeModel::valider([
            'statut'     => $donnees['statut'] ?? '',
            'date'       => $date,
            'total'      => $donnees['total'] ?? 0,
            'idCustomer' => $donnees['idCustomer'] ?? null,
            'idUser'     => $donnees['idUser'] ?? null,
        ]);

        foreach ($erreurs as $champ => $message) {
            return $champ . ' : ' . $message;
        }

        return null;
    }

    // ---------- Affichage ----------

    /**
     * @param array<string,mixed> $saisie
     */
    private function afficherFormulaire(string $titre, string $action, array $saisie, ?string $erreur = null, int $status = 200): void
    {
        $this->app->response()->status($status);
        $this->app->render('commandes/formulaireCreer', [
            'titre'       => $titre,
            'action'      => $action,
            'error'       => $erreur,
            'products'    => (new Product($this->db))->findAll(),
            'client'      => ['nom' => $saisie['nom'], 'email' => $saisie['email']],
            'lignes_init' => $saisie['lignes_brutes'],
        ]);
    }

    private function refuser(int $status, string $message): void
    {
        $this->app->response()->status($status);
        $this->app->render('erreur/404', ['error' => $message]);
    }
}
<?php

declare(strict_types=1);

namespace App\Controller;

use App\Model\Commande;
use App\Model\CommandeLine;
use App\Model\Customer;
use App\Model\Product;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PDO;

class CommandeController
{
    private const PAR_PAGE = 10;

    private const STATUTS = [
        'draft'     => 'Brouillon',
        'validated' => 'Validée',
        'delivered' => 'Livrée',
        'cancelled' => 'Annulée',
    ];

    /** Changements de statut possibles depuis chaque statut */
    private const TRANSITIONS = [
        'draft'     => ['validated', 'cancelled'],
        'validated' => ['delivered', 'cancelled'],
        'delivered' => [],
        'cancelled' => [],
    ];

    private const LIBELLES_ACTIONS = [
        'validated' => 'Valider la commande',
        'delivered' => 'Marquer comme livrée',
        'cancelled' => 'Annuler la commande',
    ];

    private const ROLES_GESTION = ['Gestionnaire', 'Administrateur'];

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

    // ---------- Liste ----------

    public function liste(): void
    {
        $rawPage = $this->app->request()->query['page'] ?? '1';
        $page    = ctype_digit((string) $rawPage) ? max(1, (int) $rawPage) : 1;
        $gestion = $this->estGestionnaire();

        $where  = $gestion ? '' : 'WHERE c.idUser = ?';
        $params = $gestion ? [] : [$this->userId()];

        $total = (int) ($this->ligne(
            'SELECT COUNT(*) AS n FROM Commande c ' . $where,
            $params
        )['n'] ?? 0);

        $offset    = ($page - 1) * self::PAR_PAGE;
        $commandes = $this->requete(
            'SELECT c.*, cu.nom AS client_nom, u.nom AS user_nom
             FROM Commande c
             LEFT JOIN Customer cu ON cu.id = c.idCustomer
             LEFT JOIN User u ON u.id = c.idUser
             ' . $where . '
             ORDER BY c.id DESC
             LIMIT ' . self::PAR_PAGE . ' OFFSET ' . $offset,
            $params
        );

        $this->app->render('commandes/liste', [
            'commandes' => $commandes,
            'statuts'   => self::STATUTS,
            'gestion'   => $gestion,
            'page'      => $page,
            'hasNext'   => ($page * self::PAR_PAGE) < $total,
            'total'     => $total,
        ]);
    }

    // ---------- Détail ----------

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

            $commande = new Commande($this->db);
            $commande->idCustomer = $this->resoudreClient($saisie['nom'], $saisie['email']);
            $commande->idUser     = $this->userId();
            $commande->date       = date('Y-m-d H:i:s');
            $commande->total      = 0.0;
            $commande->statut     = 'draft';
            $commande->insert();

            $idCommande = (int) $commande->id;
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

            $this->executer(
                'UPDATE Commande SET idCustomer = ? WHERE id = ?',
                [$this->resoudreClient($saisie['nom'], $saisie['email']), $idCommande]
            );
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

    public function changerStatut($id): void
    {
        $commande = $this->chargerAutorise($id);
        if ($commande === null) {
            return;
        }

        $cible = (string) ($this->app->request()->data['statut'] ?? '');

        if (!in_array($cible, $this->transitionsPermises($commande), true)) {
            $this->refuser(403, 'Ce changement de statut n\'est pas autorisé pour votre rôle ou pour l\'état actuel de la commande.');
            return;
        }

        $this->executer('UPDATE Commande SET statut = ? WHERE id = ?', [$cible, (int) $commande['id']]);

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
        $permis = [];
        foreach (self::TRANSITIONS[(string) $commande['statut']] ?? [] as $cible) {
            if ($cible === 'validated' || $this->estGestionnaire()) {
                $permis[] = $cible;
            }
        }

        return $permis;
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

        $commande = $this->ligne(
            'SELECT c.*, cu.nom AS client_nom, cu.email AS client_email, u.nom AS user_nom
             FROM Commande c
             LEFT JOIN Customer cu ON cu.id = c.idCustomer
             LEFT JOIN User u ON u.id = c.idUser
             WHERE c.id = ?',
            [(int) $id]
        );

        if ($commande === null) {
            $this->refuser(404, 'Commande introuvable.');
            return null;
        }

        if (!$this->peutAcceder($commande)) {
            $this->refuser(403, 'Accès refusé : cette commande ne vous appartient pas.');
            return null;
        }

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
        $this->executer(
            'UPDATE Commande
             SET total = (SELECT COALESCE(SUM(unit_price * quantite), 0) FROM CommandeLine WHERE idOrder = ?)
             WHERE id = ?',
            [$idCommande, $idCommande]
        );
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

        return [null, $saisie];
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

    // ---------- SQL ----------

    /**
     * @param array<int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function requete(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<int,mixed> $params
     * @return array<string,mixed>|null
     */
    private function ligne(string $sql, array $params = []): ?array
    {
        return $this->requete($sql, $params)[0] ?? null;
    }

    /**
     * @param array<int,mixed> $params
     */
    private function executer(string $sql, array $params = []): void
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }
}
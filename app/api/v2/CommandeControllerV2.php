<?php

declare(strict_types=1);

namespace App\api\v2;

use App\api\Reponse;
use App\Model\CommandeModel;
use Flight;

class CommandeControllerV2
{
    public static function lister(): void
    {
        $query  = Flight::request()->query;
        $page   = max(1, (int) ($query['page'] ?? 1));
        $limite = min(100, max(1, (int) ($query['limite'] ?? 10)));
        $statut = $query['statut'] ?? null;

        if ($statut !== null) {
            $erreurs = CommandeModel::valider(['statut' => $statut]);
            if ($erreurs !== []) {
                self::erreurValidation($erreurs);
                return;
            }
        }

        $lignes = CommandeModel::lister(
            statut: $statut,
            limite: $limite,
            decalage: ($page - 1) * $limite
        );

        Reponse::ok([
            'data' => array_map([CommandePresenterV2::class, 'presenter'], $lignes),
            'meta' => ['page' => $page, 'limite' => $limite, 'total' => CommandeModel::compter($statut)],
        ]);
    }

    public static function lire(string|int $id): void
    {
        $commande = self::charger($id);
        if ($commande !== null) {
            self::envoyer($commande);
        }
    }

    public static function creer(): void
    {
        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $saisie = self::traduire($data);
        $champs = array_merge([
            'client'     => '',
            'idCustomer' => null,
            'idUser'     => null,
            'date'       => date('Y-m-d'),
            'total'      => 0,
            'statut'     => '',
        ], $saisie);

        $erreurs = CommandeModel::valider($champs);
        if ($erreurs !== []) {
            self::erreurValidation($erreurs);
            return;
        }

        $champs['client'] = trim($champs['client']);
        $champs['date']   = $saisie['date'] ?? date('Y-m-d H:i:s');

        try {
            $id = CommandeModel::creer($champs);
        } catch (\Throwable $e) {
            self::erreurBase($e);
            return;
        }

        Flight::response()->header('Location', '/api/v2/commandes/' . $id);
        self::envoyer(CommandeModel::trouver($id), 201);
    }

    public static function modifier(string|int $id): void
    {
        $existante = self::charger($id);
        if ($existante === null) {
            return;
        }

        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $champs  = self::traduire($data);
        $donnees = array_merge($existante, $champs);

        $aValider = $donnees;
        if (!array_key_exists('client', $champs)) {
            unset($aValider['client']);
        }
        if (!array_key_exists('date', $champs)) {
            if ($existante['date'] === null) {
                unset($aValider['date']);
            } else {
                $aValider['date'] = substr((string) $existante['date'], 0, 10);
            }
        }

        $erreurs = CommandeModel::valider($aValider);
        if ($erreurs !== []) {
            self::erreurValidation($erreurs);
            return;
        }

        if (array_key_exists('client', $champs)) {
            $donnees['client'] = trim($donnees['client']);
        }

        $commandeId = (int) $existante['id'];

        try {
            CommandeModel::modifier($commandeId, $donnees);
        } catch (\Throwable $e) {
            self::erreurBase($e);
            return;
        }

        self::envoyer(CommandeModel::trouver($commandeId));
    }

    public static function supprimer(string|int $id): void
    {
        $commande = self::charger($id);
        if ($commande === null) {
            return;
        }

        try {
            CommandeModel::supprimer((int) $commande['id']);
        } catch (\Throwable $e) {
            self::erreurBase($e);
            return;
        }

        Flight::response()->status(204);
    }

    // ---------- Aides ----------

    private static function envoyer(array $commande, int $code = 200): void
    {
        Reponse::ok(['data' => CommandePresenterV2::presenter($commande)], $code);
    }

    /** Traduit les noms de champs v2 vers ceux du modèle. */
    private static function traduire(array $data): array
    {
        $champs = array_intersect_key($data, array_flip(['client', 'idCustomer', 'idUser', 'statut']));

        if (array_key_exists('date_commande', $data)) {
            $champs['date'] = $data['date_commande'];
        }

        if (array_key_exists('montant', $data)) {
            $montant = $data['montant'];
            $correct = is_array($montant)
                && isset($montant['valeur'])
                && ($montant['devise'] ?? 'MGA') === 'MGA';
            $champs['total'] = $correct ? $montant['valeur'] : 'invalide';
        }

        return $champs;
    }

    private static function erreurValidation(array $erreurs): void
    {
        $noms   = ['date' => 'date_commande', 'total' => 'montant'];
        $champs = [];
        foreach ($erreurs as $champ => $message) {
            $champs[$noms[$champ] ?? $champ] = $champ === 'total'
                ? 'objet { valeur positive, devise MGA } attendu'
                : $message;
        }

        Reponse::erreurV2('VALIDATION', 'Données invalides', 400, $champs);
    }

    private static function charger(string|int $id): ?array
    {
        $commandeId = filter_var($id, FILTER_VALIDATE_INT);
        if ($commandeId === false || $commandeId <= 0) {
            Reponse::erreurV2('ID_INVALIDE', 'ID invalide', 400);
            return null;
        }

        $commande = CommandeModel::trouver($commandeId);
        if ($commande === null) {
            Reponse::erreurV2('INTROUVABLE', 'Commande introuvable', 404);
        }

        return $commande;
    }

    private static function lireCorps(): ?array
    {
        $data = json_decode(Flight::request()->getBody(), true);
        if (!is_array($data)) {
            Reponse::erreurV2('JSON_INVALIDE', 'Corps JSON invalide', 400);
            return null;
        }

        return $data;
    }

    private static function erreurBase(\Throwable $e): void
    {
        if ($e instanceof \PDOException && (string) $e->getCode() === '23000') {
            Reponse::erreurV2('CONTRAINTE', 'Contrainte non respectée', 400);
            return;
        }

        error_log($e->getMessage());
        Reponse::erreurV2('INTERNE', 'Erreur interne', 500);
    }
}
<?php

declare(strict_types=1);

namespace App\api\v1;

use App\api\Reponse;
use App\Model\CommandeModel;
use Flight;

class CommandeControllerV1
{
    private const CHAMPS = ['client', 'idCustomer', 'idUser', 'date', 'total', 'statut'];

    public static function lister(): void
    {
        Reponse::ok(array_map([CommandePresenterV1::class, 'presenter'], CommandeModel::lister()));
    }

    public static function lire(string|int $id): void
    {
        $commande = self::charger($id);
        if ($commande === null) {
            return;
        }

        Reponse::ok(CommandePresenterV1::presenter($commande));
    }

    public static function creer(): void
    {
        $data = self::lireCorps();
        if ($data === null) {
            return;
        }

        $champs = [
            'client'     => $data['client'] ?? '',
            'idCustomer' => $data['idCustomer'] ?? null,
            'idUser'     => $data['idUser'] ?? null,
            'date'       => $data['date'] ?? date('Y-m-d'),
            'total'      => $data['total'] ?? 0,
            'statut'     => $data['statut'] ?? '',
        ];

        $erreurs = CommandeModel::valider($champs);
        if ($erreurs !== []) {
            Reponse::erreur(self::messageErreurs($erreurs), 400);
            return;
        }

        $champs['client'] = trim($champs['client']);
        $champs['date']   = $data['date'] ?? date('Y-m-d H:i:s');

        try {
            $id = CommandeModel::creer($champs);
        } catch (\Throwable $e) {
            self::erreurBase($e);
            return;
        }

        Flight::response()->header('Location', '/api/v1/commandes/' . $id);
        Reponse::ok(CommandePresenterV1::presenter(CommandeModel::trouver($id)), 201);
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

        // Seuls les champs modifiables sont pris en compte
        $champs  = array_intersect_key($data, array_flip(self::CHAMPS));
        $donnees = array_merge($existante, $champs);

        $aValider = $donnees;
        if (!array_key_exists('client', $champs)) {
            // client non envoyé : on garde celui de la base sans le revalider
            unset($aValider['client']);
        }
        if (!array_key_exists('date', $champs)) {
            if ($existante['date'] === null) {
                // pas de date en base : rien à valider
                unset($aValider['date']);
            } else {
                // date venant de la base : on retire l'heure
                $aValider['date'] = substr((string) $existante['date'], 0, 10);
            }
        }

        $erreurs = CommandeModel::valider($aValider);
        if ($erreurs !== []) {
            Reponse::erreur(self::messageErreurs($erreurs), 400);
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

        Reponse::ok(CommandePresenterV1::presenter(CommandeModel::trouver($commandeId)));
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

    /** Retourne la commande, ou répond 400/404 et retourne null. */
    private static function charger(string|int $id): ?array
    {
        $commandeId = filter_var($id, FILTER_VALIDATE_INT);
        if ($commandeId === false || $commandeId <= 0) {
            Reponse::erreur('ID invalide', 400);
            return null;
        }

        $commande = CommandeModel::trouver($commandeId);
        if ($commande === null) {
            Reponse::erreur('Commande introuvable', 404);
        }

        return $commande;
    }

    /** Retourne le corps JSON décodé, ou répond 400 et retourne null. */
    private static function lireCorps(): ?array
    {
        $data = json_decode(Flight::request()->getBody(), true);
        if (!is_array($data)) {
            Reponse::erreur('Corps JSON invalide', 400);
            return null;
        }

        return $data;
    }

    private static function messageErreurs(array $erreurs): string
    {
        $details = [];
        foreach ($erreurs as $champ => $message) {
            $details[] = "$champ : $message";
        }

        return implode(', ', $details);
    }

    /** Contrainte de base violée : 400. Autre problème : 500. */
    private static function erreurBase(\Throwable $e): void
    {
        if ($e instanceof \PDOException && (string) $e->getCode() === '23000') {
            Reponse::erreur('Contrainte non respectée (référence idCustomer, idUser ou commande liée)', 400);
            return;
        }

        error_log($e->getMessage());
        Reponse::erreur('Erreur interne', 500);
    }
}
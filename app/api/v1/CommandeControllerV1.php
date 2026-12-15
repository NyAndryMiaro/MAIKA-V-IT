<?php

namespace App\api\v1;

use App\api\Reponse;
use App\Model\CommandeModel;
use Flight;

use Flight;


class CommandeControllerV1
{
    public static function lister(): void
    {
        Reponse::ok(CommandeModel::lister());
    }

    public static function lire(string|int $id): void
    {
        $commandeId = filter_var($id, FILTER_VALIDATE_INT);
        if ($commandeId === false || $commandeId <= 0) {
            Reponse::erreur('ID invalide', 400);
            return;
        }
    }

    public static function creer(): void
    {
        $data = json_decode(Flight::request()->getBody(), true);
        if (!is_array($data)) {
            Reponse::erreur('Corps JSON invalide', 400);
            return;
        }

        if (empty($data['statut'])) {
            Reponse::erreur('Le champ "statut" est obligatoire', 400);
            return;
        }

        try {
            $id = CommandeModel::creer([
                'idCustomer' => isset($data['idCustomer']) ? (int) $data['idCustomer'] : null,
                'idUser'     => isset($data['idUser']) ? (int) $data['idUser'] : null,
                'date'       => $data['date'] ?? date('Y-m-d H:i:s'),
                'total'      => isset($data['total']) ? (float) $data['total'] : 0,
                'statut'     => (string) $data['statut'],
            ]);
        } catch (\Throwable $e) {
            Reponse::erreur('Données invalides ou erreur lors de la création', 400);
            return;
        }

        $commande = CommandeModel::trouver($id);

        Flight::response()->header('Location', '/api/v1/commandes/' . $id);
        // Flight::response()->header('Location', "/api/v1/commandes/$id");
        Flight::json($commande ?? ['id' => $id], 201);

    }

    public static function modifier(string|int $id): void
    {
        $commandeId = filter_var($id, FILTER_VALIDATE_INT);
        if ($commandeId === false || $commandeId <= 0) {
            Reponse::erreur('ID invalide', 400);
            return;
        }

        $data = json_decode(Flight::request()->getBody(), true);
        if (!is_array($data)) {
            Reponse::erreur('Corps JSON invalide', 400);
            return;
        }

        $existante = CommandeModel::trouver($commandeId);
        if ($existante === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        // On ne garde que les champs modifiables ; les autres restent ceux de la base
        $champs = array_intersect_key($data, array_flip(['idCustomer', 'idUser', 'date', 'total', 'statut']));
        $donnees = array_merge($existante, $champs);

        if (!is_string($donnees['statut']) || !in_array($donnees['statut'], ['draft', 'validated', 'delivered', 'cancelled'], true)) {
            Reponse::erreur('Statut invalide', 400);
            return;
        }
        if ($donnees['total'] !== null && !is_numeric($donnees['total'])) {
            Reponse::erreur('Total invalide', 400);
            return;
        }
        foreach (['idCustomer', 'idUser'] as $cle) {
            if ($donnees[$cle] !== null && filter_var($donnees[$cle], FILTER_VALIDATE_INT) === false) {
                Reponse::erreur("$cle invalide", 400);
                return;
            }
        }

        CommandeModel::modifier($commandeId, $donnees);

        Reponse::ok(CommandeModel::trouver($commandeId));
    }

    public static function supprimer(string|int $id): void
    {
        $commandeId = filter_var($id, FILTER_VALIDATE_INT);
        if ($commandeId === false || $commandeId <= 0) {
            Reponse::erreur('ID invalide', 400);
            return;
        }

        if (CommandeModel::trouver($commandeId) === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        CommandeModel::supprimer($commandeId);

        // 204 : succès, sans corps
        Flight::response()->status(204);
    }
}
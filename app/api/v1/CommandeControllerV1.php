<?php

namespace App\api\v1;

use App\api\Reponse;
use App\Model\CommandeModel;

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

}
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

        $dateValidation = $data['date'] ?? date('Y-m-d');
        $erreurs = CommandeModel::valider([
            'statut' => $data['statut'] ?? '',
            'date'   => $dateValidation,
            'total'  => $data['total'] ?? 0,
        ]);

        if (!empty($erreurs)) {
            $details = [];
            foreach ($erreurs as $champ => $msg) {
                $details[] = "$champ : $msg";
            }
            Reponse::erreur(implode(', ', $details), 400);
            return;
        }

        try {
            $id = CommandeModel::creer([
                'idCustomer' => isset($data['idCustomer']) ? (int) $data['idCustomer'] : null,
                'idUser'     => isset($data['idUser']) ? (int) $data['idUser'] : null,
                'date'       => isset($data['date']) ? (string) $data['date'] : date('Y-m-d H:i:s'),
                'total'      => isset($data['total']) ? (float) $data['total'] : 0,
                'statut'     => (string) $data['statut'],
            ]);
        } catch (\Throwable $e) {
            Reponse::erreur('Erreur lors de la création', 400);
            return;
        }

        $commande = CommandeModel::trouver($id);
        Flight::response()->header('Location', '/api/v1/commandes/' . $id);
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
    
        // Si la base stocke "AAAA-MM-JJ HH:MM:SS", on extrait la date pour valider le format AAAA-MM-JJ
        $dateAValider = is_string($donnees['date'] ?? null)
            ? substr($donnees['date'], 0, 10)
            : '';
    
        $erreurs = CommandeModel::valider([
            'statut'     => $donnees['statut'] ?? '',
            'date'       => $dateAValider,
            'total'      => $donnees['total'] ?? 0,
            'idCustomer' => $donnees['idCustomer'] ?? null,
            'idUser'     => $donnees['idUser'] ?? null,
        ]);
    
        if (!empty($erreurs)) {
            $details = [];
            foreach ($erreurs as $champ => $msg) {
                $details[] = "$champ : $msg";
            }
            Reponse::erreur(implode(', ', $details), 400);
            return;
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
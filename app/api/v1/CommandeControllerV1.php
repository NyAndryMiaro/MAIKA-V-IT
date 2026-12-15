<?php

namespace App\api\v1;

use App\api\Reponse;
use App\Model\CommandeModel;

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

        $commande = CommandeModel::trouver($commandeId);
        if ($commande === null) {
            Reponse::erreur('Commande introuvable', 404);
            return;
        }

        Reponse::ok($commande);
    }
}
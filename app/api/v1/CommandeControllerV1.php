<?php

namespace App\api\v1;

use App\Model\CommandeModel;
use Flight;

class CommandeControllerV1
{
    public static function lister(): void
    {
        $liste = CommandeModel::lister();
        Flight::json($liste);
    }

    public static function lire(string|int $id): void
    {
        $commandeId = filter_var($id, FILTER_VALIDATE_INT);
        if ($commandeId === false) {
            Flight::jsonHalt(['erreur' => 'ID invalide'], 400);
            return;
        }
    
        $commande = CommandeModel::trouver($commandeId);
    
        if ($commande === null) {
            Flight::jsonHalt(['erreur' => 'Commande introuvable'], 404);
            return;
        }
    
        Flight::json($commande, 200);
    }

}
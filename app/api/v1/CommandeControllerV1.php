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

    public static function lire(int $id): void
    {
        $commande = CommandeModel::trouver($id);
    
        if (!$commande) {
            Flight::jsonHalt(['erreur' => 'Commande introuvable'], 404);
            return;
        }
    
        Flight::json($commande, 200);
    }

    }
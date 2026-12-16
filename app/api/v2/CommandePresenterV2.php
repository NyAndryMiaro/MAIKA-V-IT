<?php

declare(strict_types=1);

namespace App\api\v2;

class CommandePresenterV2
{
    public static function presenter(array $c): array
    {
        return [
            'id'            => (int) $c['id'],
            'client'        => $c['client'],
            'idCustomer'    => $c['idCustomer'] !== null ? (int) $c['idCustomer'] : null,
            'idUser'        => $c['idUser'] !== null ? (int) $c['idUser'] : null,
            'montant'       => ['valeur' => (float) $c['total'], 'devise' => 'MGA'],
            'statut'        => $c['statut'],
            'date_commande' => $c['date'] !== null ? substr((string) $c['date'], 0, 10) : null,
        ];
    }
}
<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int         $id
 * @property int|null    $idCustomer
 * @property int|null    $idUser
 * @property string|null $date
 * @property float|null  $total
 * @property string      $statut
 */
class Commande extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'Commande');
    }
}
<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int      $id
 * @property int|null $idOrder
 * @property int|null $idProduct
 * @property float    $quantite
 *
 * @link https://docs.flightphp.com/awesome-plugins/active-record
 */
class CommandeLine extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'CommandeLine');
    }
}
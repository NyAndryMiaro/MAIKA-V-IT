<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int    $id
 * @property string $nom
 * @property int    $idCategorie
 * @property float  $prix
 *
 * @link https://docs.flightphp.com/awesome-plugins/active-record
 */
class Product extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'Product');
    }
}
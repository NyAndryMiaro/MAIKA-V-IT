<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;

/**
 * @property int    $id
 * @property string $nom
 * @property string $email
 * @property string $motdepasse
 * @property string|null $email_verified_at
 *
 * @link https://docs.flightphp.com/awesome-plugins/active-record
 */
class User extends ActiveRecord
{
    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'User');
    }

    public function findByEmail(string $email): ?self
    {
        $this->eq('email', $email)->find();

        return $this->isHydrated() ? $this : null;
    }
}
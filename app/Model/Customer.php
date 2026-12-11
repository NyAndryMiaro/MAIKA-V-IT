<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use PDO;

/**
 * @property int    $id
 * @property string $nom
 * @property string $email
 *
 * @link https://docs.flightphp.com/awesome-plugins/active-record
 */
class Customer extends ActiveRecord
{
    /** @var mixed */
    private $connection;

    /**
     * @param mixed $databaseConnection PDO / SimplePdo / mysqli connection
     */
    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'Customer');
        $this->connection = $databaseConnection;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findPages(int $page, int $limit = 5): array
    {
        $offset = ($page - 1) * $limit;

        $stmt = $this->connection->prepare(
            'SELECT * FROM Customer ORDER BY id ASC LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function countAll(): int
    {
        return (int) $this->connection->query('SELECT COUNT(*) FROM Customer')->fetchColumn();
    }
}
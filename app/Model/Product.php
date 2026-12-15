<?php

declare(strict_types=1);

namespace App\Model;

use flight\ActiveRecord;
use PDO;

/**
 * @property int         $id
 * @property string      $nom
 * @property int         $idCategorie
 * @property float       $prix
 * @property int         $stock
 * @property string|null $description
 * @property string|null $image
 * @property string|null $deleted_at
 */
class Product extends ActiveRecord
{
    /** @var mixed */
    private $connection;

    public function __construct($databaseConnection)
    {
        parent::__construct($databaseConnection, 'Product');
        $this->connection = $databaseConnection;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function findPages(int $page, int $limit = 2): array
    {
        $offset = ($page - 1) * $limit;

        $stmt = $this->connection->prepare(
            'SELECT * FROM Product ORDER BY id ASC LIMIT :limit OFFSET :offset'
        );
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
<?php

declare(strict_types=1);

namespace App\Utils;

use PDO;

/** Petites aides SQL pour les controllers (nécessite une propriété $this->db). */
trait Requetes
{
    /**
     * @param array<int,mixed> $params
     * @return array<int,array<string,mixed>>
     */
    private function requete(string $sql, array $params = []): array
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * @param array<int,mixed> $params
     * @return array<string,mixed>|null
     */
    private function ligne(string $sql, array $params = []): ?array
    {
        return $this->requete($sql, $params)[0] ?? null;
    }

    /**
     * @param array<int,mixed> $params
     */
    private function executer(string $sql, array $params = []): void
    {
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
    }
}
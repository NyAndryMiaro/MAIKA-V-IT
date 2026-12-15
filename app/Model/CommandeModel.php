<?php

declare(strict_types=1);

namespace App\Model;

use Flight;
use PDO;

class CommandeModel
{
    public static function lister(?PDO $pdo = null): array
    {
        $pdo ??= Flight::db();
        return $pdo->query('SELECT * FROM Commande ORDER BY id')
                   ->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function trouver(int $id, ?PDO $pdo = null): ?array
    {
        $pdo ??= Flight::db();
        $stmt = $pdo->prepare('SELECT * FROM Commande WHERE id = :id');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    }

    public static function creer(array $data, ?PDO $pdo = null): int
    {
        $pdo ??= Flight::db();
        $stmt = $pdo->prepare(
            'INSERT INTO Commande (idCustomer, idUser, date, total, statut)
             VALUES (:idCustomer, :idUser, :date, :total, :statut)'
        );
        $stmt->execute([
            ':idCustomer' => $data['idCustomer'] ?? null,
            ':idUser'     => $data['idUser'] ?? null,
            ':date'       => $data['date'] ?? null,
            ':total'      => $data['total'] ?? null,
            ':statut'     => $data['statut'],
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function modifier(int $id, array $data, ?PDO $pdo = null): bool
    {
        $pdo ??= Flight::db();
        $stmt = $pdo->prepare(
            'UPDATE Commande
             SET idCustomer = :idCustomer,
                 idUser     = :idUser,
                 date       = :date,
                 total      = :total,
                 statut     = :statut
             WHERE id = :id'
        );
        $stmt->execute([
            ':idCustomer' => $data['idCustomer'] ?? null,
            ':idUser'     => $data['idUser'] ?? null,
            ':date'       => $data['date'] ?? null,
            ':total'      => $data['total'] ?? null,
            ':statut'     => $data['statut'],
            ':id'         => $id,
        ]);
        return $stmt->rowCount() > 0;
    }

    public static function supprimer(int $id, ?PDO $pdo = null): bool
    {
        $pdo ??= Flight::db();
        $stmt = $pdo->prepare('DELETE FROM Commande WHERE id = :id');
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() > 0;
    }
}
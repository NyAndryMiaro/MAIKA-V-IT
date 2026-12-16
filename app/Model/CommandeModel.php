<?php

declare(strict_types=1);

namespace App\Model;

use DateTime;
use Flight;
use PDO;

class CommandeModel
{
    public static function lister(?PDO $pdo = null, ?string $statut = null, ?int $limite = null, int $decalage = 0): array
    {
        $pdo ??= Flight::db();

        $sql = 'SELECT * FROM Commande';
        if ($statut !== null) {
            $sql .= ' WHERE statut = :statut';
        }
        $sql .= ' ORDER BY id';
        if ($limite !== null) {
            $sql .= ' LIMIT :limite OFFSET :decalage';
        }

        $stmt = $pdo->prepare($sql);
        if ($statut !== null) {
            $stmt->bindValue(':statut', $statut);
        }
        if ($limite !== null) {
            $stmt->bindValue(':limite', $limite, PDO::PARAM_INT);
            $stmt->bindValue(':decalage', $decalage, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public static function compter(?string $statut = null, ?PDO $pdo = null): int
    {
        $pdo ??= Flight::db();

        $sql = 'SELECT COUNT(*) FROM Commande';
        if ($statut !== null) {
            $sql .= ' WHERE statut = :statut';
        }

        $stmt = $pdo->prepare($sql);
        $stmt->execute($statut !== null ? [':statut' => $statut] : []);

        return (int) $stmt->fetchColumn();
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
            'INSERT INTO Commande (client, idCustomer, idUser, date, total, statut)
             VALUES (:client, :idCustomer, :idUser, :date, :total, :statut)'
        );
        $stmt->execute([
            ':client'     => $data['client'] ?? '',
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
             SET client     = :client,
                 idCustomer = :idCustomer,
                 idUser     = :idUser,
                 date       = :date,
                 total      = :total,
                 statut     = :statut
             WHERE id = :id'
        );
        $stmt->execute([
            ':client'     => $data['client'] ?? '',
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

    /**
     * Validation commune (API et formulaire web).
     * Retourne un tableau [champ => message], vide si tout est valide.
     * "client" et "date" ne sont contrôlés que si la clé est présente dans $data.
     */
    public static function valider(array $data): array
    {
        $erreurs = [];

        // 1. Client : texte non vide (si fourni)
        if (array_key_exists('client', $data)) {
            if (!is_string($data['client']) || trim($data['client']) === '') {
                $erreurs['client'] = 'obligatoire';
            }
        }

        // 2. Statut parmi la liste autorisée
        $statutsAutorises = ['draft', 'validated', 'delivered', 'cancelled'];
        if (!isset($data['statut']) || !is_string($data['statut']) || !in_array($data['statut'], $statutsAutorises, true)) {
            $erreurs['statut'] = 'valeur attendue : ' . implode(', ', $statutsAutorises);
        }

        // 3. Date au format strict AAAA-MM-JJ (si fournie)
        if (array_key_exists('date', $data)) {
            $dateStr = is_string($data['date']) ? $data['date'] : '';
            $dt = DateTime::createFromFormat('Y-m-d', $dateStr);
            if ($dt === false || $dt->format('Y-m-d') !== $dateStr) {
                $erreurs['date'] = 'format AAAA-MM-JJ attendu';
            }
        }

        // 4. Total numérique et positif (ou nul)
        if (isset($data['total'])) {
            if (!is_numeric($data['total']) || (float) $data['total'] < 0) {
                $erreurs['total'] = 'nombre positif attendu';
            }
        }

        // 5. Identifiants optionnels (null autorisé, sinon entier)
        foreach (['idCustomer', 'idUser'] as $cle) {
            if (array_key_exists($cle, $data) && $data[$cle] !== null
                && filter_var($data[$cle], FILTER_VALIDATE_INT) === false) {
                $erreurs[$cle] = 'entier attendu';
            }
        }

        return $erreurs;
    }
}
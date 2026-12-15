<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;

/**
 * Écriture du journal d'audit (actions sensibles, sans mot de passe ni jeton).
 */
final class AuditLog
{
    public static function enregistrer(SimplePdo $db, ?int $idUser, string $action, string $details = ''): void
    {
        try {
            $stmt = $db->prepare('INSERT INTO AuditLog (idUser, action, details, created_at) VALUES (?, ?, ?, ?)');
            $stmt->execute([$idUser, $action, $details !== '' ? mb_substr($details, 0, 255) : null, date('Y-m-d H:i:s')]);
        } catch (\Throwable $e) {
            // Le journal ne doit pas casser l'action métier.
        }
    }
}

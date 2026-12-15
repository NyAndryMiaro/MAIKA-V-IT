<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use flight\util\Collection;

/** Contrôle les transitions métier et conserve leur historique de manière atomique. */
class CommandeStatutService
{
    /** @var SimplePdo */
    private $db;

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /** @return string[] */
    public static function transitionsPermises(string $statut, bool $gestionnaire): array
    {
        if ($statut === 'draft') {
            return $gestionnaire ? ['validated', 'cancelled'] : ['validated'];
        }
        if ($statut === 'validated' && $gestionnaire) {
            return ['delivered', 'cancelled'];
        }

        return [];
    }

    /** Enregistre la situation connue lors de la création d'une commande. */
    public function enregistrerEtatInitial(int $commandeId, string $statut, ?int $userId): void
    {
        $stmt = $this->db->prepare(
            'INSERT INTO CommandeStatutHistorique
                (idCommande, ancienStatut, nouveauStatut, idUser, dateChangement)
             VALUES (?, NULL, ?, ?, ?)'
        );
        $stmt->execute([$commandeId, $statut, $userId, gmdate('Y-m-d H:i:s')]);
    }

    /**
     * Met à jour le statut et ajoute son historique dans une seule transaction.
     * Retourne l'ancien statut, ou null si la transition n'est plus applicable.
     */
    public function changer(int $commandeId, string $nouveauStatut, int $userId, bool $gestionnaire): ?string
    {
        $this->db->beginTransaction();
        try {
            $currentValue = $this->db->fetchField('SELECT statut FROM Commande WHERE id = ?', [$commandeId]);
            if (!is_string($currentValue)
                || !in_array($nouveauStatut, self::transitionsPermises($currentValue, $gestionnaire), true)
            ) {
                $this->db->rollBack();
                return null;
            }

            $update = $this->db->prepare('UPDATE Commande SET statut = ? WHERE id = ? AND statut = ?');
            $update->execute([$nouveauStatut, $commandeId, $currentValue]);
            if ($update->rowCount() !== 1) {
                $this->db->rollBack();
                return null;
            }

            $history = $this->db->prepare(
                'INSERT INTO CommandeStatutHistorique
                    (idCommande, ancienStatut, nouveauStatut, idUser, dateChangement)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $history->execute([$commandeId, $currentValue, $nouveauStatut, $userId, gmdate('Y-m-d H:i:s')]);

            $this->db->commit();

            return $currentValue;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    /** @return array<int,array<string,mixed>> */
    public function historique(int $commandeId): array
    {
        $rows = $this->db->fetchAll(
            'SELECT h.id, h.ancienStatut, h.nouveauStatut, h.idUser, h.dateChangement, u.nom AS user_nom
             FROM CommandeStatutHistorique h
             LEFT JOIN User u ON u.id = h.idUser
             WHERE h.idCommande = ?
             ORDER BY h.dateChangement ASC, h.id ASC',
            [$commandeId]
        );
        $history = [];
        foreach ($rows as $row) {
            if ($row instanceof Collection) {
                $history[] = $row->getData();
            } elseif (is_array($row)) {
                $history[] = $row;
            }
        }

        return $history;
    }
}
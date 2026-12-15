<?php

declare(strict_types=1);

namespace App\Utils;

use DateTimeImmutable;
use DateTimeZone;
use flight\database\SimplePdo;
use flight\util\Collection;

/** Enregistre uniquement des événements et métadonnées explicitement autorisés. */
class AuditLogService
{
    private const PER_PAGE = 25;

    /** @var SimplePdo */
    private $db;

    /** @var array<string,string> */
    private const ACTION_LABELS = [
        'login_failed' => 'Échec de connexion',
        'customer_soft_deleted' => 'Client mis à la corbeille',
        'customer_hard_deleted' => 'Client supprimé définitivement',
        'customer_restored' => 'Client restauré',
        'product_soft_deleted' => 'Produit mis à la corbeille',
        'product_hard_deleted' => 'Produit supprimé définitivement',
        'product_restored' => 'Produit restauré',
        'user_role_assigned' => 'Rôle initial attribué',
        'user_role_changed' => 'Rôle modifié',
    ];

    public function __construct(SimplePdo $db)
    {
        $this->db = $db;
    }

    /**
     * Les seuls détails persistés sont les rôles et le mode de suppression.
     * Les e-mails, mots de passe, jetons et données de requête sont ignorés.
     *
     * @param array<string,mixed> $details
     */
    public function record(
        string $action,
        ?int $actorUserId = null,
        ?int $subjectUserId = null,
        ?string $entityType = null,
        ?int $entityId = null,
        array $details = []
    ): void {
        if (!isset(self::ACTION_LABELS[$action])) {
            throw new \InvalidArgumentException('Action d’audit inconnue.');
        }
        if ($entityType !== null && !in_array($entityType, ['User', 'Customer', 'Product'], true)) {
            throw new \InvalidArgumentException('Type d’objet d’audit inconnu.');
        }

        $safeDetails = $this->safeDetails($details, $action);
        $encodedDetails = $safeDetails === []
            ? null
            : json_encode($safeDetails, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        $stmt = $this->db->prepare(
            'INSERT INTO AuditLog
                (occurred_at, action_key, actor_user_id, subject_user_id, entity_type, entity_id, details_json)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            gmdate('Y-m-d H:i:s'),
            $action,
            $actorUserId,
            $subjectUserId,
            $entityType,
            $entityId,
            $encodedDetails,
        ]);
    }

    /** @return array<string,string> */
    public static function actions(): array
    {
        return self::ACTION_LABELS;
    }

    /** @return array<int,array{id:int,nom:string}> */
    public function users(): array
    {
        $rows = $this->db->fetchAll('SELECT id, nom FROM User ORDER BY nom ASC, id ASC');
        $users = [];
        foreach ($rows as $row) {
            $users[] = ['id' => (int) $row['id'], 'nom' => (string) $row['nom']];
        }

        return $users;
    }

    /**
     * @param array<string,mixed> $input
     * @return array{rows:array<int,array<string,mixed>>,total:int,page:int,hasNext:bool,filters:array{action:string,user_id:string,from:string,to:string}}
     */
    public function search(array $input): array
    {
        $rawAction = isset($input['action']) && is_scalar($input['action'])
            ? (string) $input['action']
            : '';
        $action = isset(self::ACTION_LABELS[$rawAction]) ? $rawAction : '';

        $rawUserId = isset($input['user_id']) && is_scalar($input['user_id'])
            ? (string) $input['user_id']
            : '';
        $userId = ctype_digit($rawUserId) && (int) $rawUserId > 0 ? (int) $rawUserId : null;

        $from = $this->normalizeDate($input['from'] ?? null);
        $to = $this->normalizeDate($input['to'] ?? null);
        if ($from !== '' && $to !== '' && $from > $to) {
            $from = '';
            $to = '';
        }

        $rawPage = isset($input['page']) && is_scalar($input['page']) ? (string) $input['page'] : '1';
        $page = ctype_digit($rawPage) ? min(100000, max(1, (int) $rawPage)) : 1;

        $filters = ['action' => $action, 'user_id' => $userId === null ? '' : (string) $userId, 'from' => $from, 'to' => $to];
        $conditions = [];
        $params = [];

        if ($action !== '') {
            $conditions[] = 'al.action_key = ?';
            $params[] = $action;
        }
        if ($userId !== null) {
            $conditions[] = '(al.actor_user_id = ? OR al.subject_user_id = ?)';
            $params[] = $userId;
            $params[] = $userId;
        }
        if ($from !== '') {
            $conditions[] = 'al.occurred_at >= ?';
            $params[] = $from . ' 00:00:00';
        }
        if ($to !== '') {
            $endExclusive = (new DateTimeImmutable($to, new DateTimeZone('UTC')))
                ->modify('+1 day')->format('Y-m-d 00:00:00');
            $conditions[] = 'al.occurred_at < ?';
            $params[] = $endExclusive;
        }

        $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
        $total = (int) $this->db->fetchField('SELECT COUNT(*) FROM AuditLog al' . $where, $params);
        $offset = ($page - 1) * self::PER_PAGE;
        $resultRows = $this->db->fetchAll(
            'SELECT al.id, al.occurred_at, al.action_key, al.actor_user_id, al.subject_user_id,
                    al.entity_type, al.entity_id, al.details_json,
                    actor.nom AS actor_name, subject.nom AS subject_name
             FROM AuditLog al
             LEFT JOIN User actor ON actor.id = al.actor_user_id
             LEFT JOIN User subject ON subject.id = al.subject_user_id'
            . $where
            . ' ORDER BY al.occurred_at DESC, al.id DESC LIMIT ' . self::PER_PAGE . ' OFFSET ' . $offset,
            $params
        );
        $rows = [];
        foreach ($resultRows as $row) {
            if ($row instanceof Collection) {
                $rows[] = $row->getData();
            } elseif (is_array($row)) {
                $rows[] = $row;
            }
        }

        return [
            'rows' => $rows,
            'total' => $total,
            'page' => $page,
            'hasNext' => ($page * self::PER_PAGE) < $total,
            'filters' => $filters,
        ];
    }

    /** @param mixed $value */
    private function normalizeDate($value): string
    {
        if (!is_string($value) || preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value) !== 1) {
            return '';
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone('UTC'));

        return $date !== false && $date->format('Y-m-d') === $value ? $value : '';
    }

    /**
     * @param array<string,mixed> $details
     * @return array<string,string>
     */
    private function safeDetails(array $details, string $action): array
    {
        $safe = [];
        if (in_array($action, ['user_role_assigned', 'user_role_changed'], true)) {
            foreach (['from_role', 'to_role'] as $key) {
                if (isset($details[$key]) && is_string($details[$key])
                    && in_array($details[$key], ['Utilisateur', 'Gestionnaire', 'Administrateur'], true)
                ) {
                    $safe[$key] = $details[$key];
                }
            }
        }
        if (in_array($action, [
            'customer_soft_deleted', 'customer_hard_deleted',
            'product_soft_deleted', 'product_hard_deleted',
        ], true) && isset($details['deletion_mode'])
            && in_array($details['deletion_mode'], ['soft', 'hard'], true)
        ) {
            $safe['deletion_mode'] = (string) $details['deletion_mode'];
        }

        return $safe;
    }
}
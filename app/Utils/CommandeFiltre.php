<?php

declare(strict_types=1);

namespace App\Utils;

final class CommandeFiltre
{
    private const STATUTS = ['draft', 'validated', 'delivered', 'cancelled', 'ca', 'attente'];

    /**
     * @param mixed $query
     * @return array{q:string,statut:string,date_debut:string,date_fin:string}
     */
    public static function lire($query): array
    {
        $statut = (string) ($query['statut'] ?? '');
        if (!in_array($statut, self::STATUTS, true)) {
            $statut = '';
        }

        return [
            'q'          => mb_substr(trim((string) ($query['q'] ?? '')), 0, 100),
            'statut'     => $statut,
            'date_debut' => self::date($query['date_debut'] ?? ''),
            'date_fin'   => self::date($query['date_fin'] ?? ''),
        ];
    }

    /**
     * Conditions SQL (alias : c = Commande, cu = Customer) et paramètres liés.
     *
     * @param array{q:string,statut:string,date_debut:string,date_fin:string} $f
     * @return array{0:string[],1:array<int,mixed>}
     */
    public static function conditions(array $f): array
    {
        $where  = [];
        $params = [];

        if ($f['q'] !== '') {
            $like    = '%' . $f['q'] . '%';
            $where[] = '(cu.nom LIKE ? OR cu.email LIKE ? OR CAST(c.id AS TEXT) = ?)';
            array_push($params, $like, $like, $f['q']);
        }

        if ($f['statut'] === 'ca') {
            $where[] = "c.statut IN ('validated', 'delivered')";
        } elseif ($f['statut'] === 'attente') {
            $where[] = "c.statut IN ('draft', 'validated')";
        } elseif ($f['statut'] !== '') {
            $where[]  = 'c.statut = ?';
            $params[] = $f['statut'];
        }

        if ($f['date_debut'] !== '') {
            $where[]  = 'date(c.date) >= ?';
            $params[] = $f['date_debut'];
        }
        if ($f['date_fin'] !== '') {
            $where[]  = 'date(c.date) <= ?';
            $params[] = $f['date_fin'];
        }

        return [$where, $params];
    }

    /** @param mixed $v */
    private static function date($v): string
    {
        $v = (string) $v;

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : '';
    }
}
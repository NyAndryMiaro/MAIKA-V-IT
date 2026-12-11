<?php

declare(strict_types=1);

namespace App\Utils;

final class ListeParams
{
    /**
     * @param mixed                $query    Paramètres de l'adresse (?q=...&tri=...)
     * @param array<string,string> $colonnes Nom public => colonne SQL (liste blanche)
     * @return array{q:string,tri:string,ordre:string,page:int,colonne:string}
     */
    public static function lire($query, array $colonnes, string $triDefaut): array
    {
        $tri = (string) ($query['tri'] ?? $triDefaut);
        if (!isset($colonnes[$tri])) {
            $tri = $triDefaut;
        }

        $ordre   = strtolower((string) ($query['ordre'] ?? 'asc')) === 'desc' ? 'desc' : 'asc';
        $rawPage = (string) ($query['page'] ?? '1');

        return [
            'q'       => mb_substr(trim((string) ($query['q'] ?? '')), 0, 100),
            'tri'     => $tri,
            'ordre'   => $ordre,
            'page'    => ctype_digit($rawPage) ? max(1, (int) $rawPage) : 1,
            'colonne' => $colonnes[$tri],
        ];
    }
}
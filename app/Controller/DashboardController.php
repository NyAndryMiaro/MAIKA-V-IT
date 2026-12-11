<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Requetes;
use flight\database\SimplePdo;
use flight\Engine;

class DashboardController
{
    use Requetes;

    private const PERIODES = [7 => '7 derniers jours', 30 => '30 derniers jours', 90 => '90 derniers jours'];

    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var bool|null */
    private $hasCommandeStatut = null;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, SimplePdo $db)
    {
        $this->app = $app;
        $this->db = $db;
    }

    public function index(): void
    {
        $jours = (int) ($this->app->request()->query['jours'] ?? 7);
        if (!isset(self::PERIODES[$jours])) {
            $jours = 7;
        }

        $aujourdhui = date('Y-m-d');
        $debut      = date('Y-m-d', strtotime('-' . ($jours - 1) . ' days'));

        $duJour  = (int) ($this->ligne('SELECT COUNT(*) AS n FROM Commande c WHERE date(c.date) = ?', [$aujourdhui])['n'] ?? 0);
        if ($this->commandeStatutDisponible()) {
            $ca = $this->ligne(
                "SELECT COALESCE(SUM(c.total), 0) AS somme, COUNT(*) AS n FROM Commande c
                 WHERE c.statut IN ('validated', 'delivered') AND date(c.date) BETWEEN ? AND ?",
                [$debut, $aujourdhui]
            );
            $attente = (int) ($this->ligne(
                "SELECT COUNT(*) AS n FROM Commande c
                 WHERE c.statut IN ('draft', 'validated') AND date(c.date) BETWEEN ? AND ?",
                [$debut, $aujourdhui]
            )['n'] ?? 0);

            $serie = $this->requete(
                "SELECT date(c.date) AS jour, SUM(c.total) AS ca FROM Commande c
                 WHERE c.statut IN ('validated', 'delivered') AND date(c.date) BETWEEN ? AND ?
                 GROUP BY date(c.date)",
                [$debut, $aujourdhui]
            );
        } else {
            $ca = $this->ligne(
                'SELECT COALESCE(SUM(c.total), 0) AS somme, COUNT(*) AS n FROM Commande c WHERE date(c.date) BETWEEN ? AND ?',
                [$debut, $aujourdhui]
            );
            $attente = 0;
            $serie = $this->requete(
                'SELECT date(c.date) AS jour, SUM(c.total) AS ca FROM Commande c WHERE date(c.date) BETWEEN ? AND ? GROUP BY date(c.date)',
                [$debut, $aujourdhui]
            );
        }

        $this->app->render('dashboard/index', [
            'periodes'   => self::PERIODES,
            'jours'      => $jours,
            'debut'      => $debut,
            'aujourdhui' => $aujourdhui,
            'du_jour'    => $duJour,
            'ca'         => (float) ($ca['somme'] ?? 0),
            'ca_nb'      => (int) ($ca['n'] ?? 0),
            'attente'    => $attente,
            'graphique'  => $this->preparerGraphique($serie, $debut, $jours),
        ]);
    }

    /**
     * Courbe : une valeur par jour (0 si aucune vente), coordonnées SVG calculées ici.
     *
     * @param array<int,array<string,mixed>> $serie
     * @return array<string,mixed>
     */
    private function preparerGraphique(array $serie, string $debut, int $jours): array
    {
        $parJour = [];
        foreach ($serie as $l) {
            $parJour[(string) $l['jour']] = (float) $l['ca'];
        }

        $l = 50; $r = 15; $t = 15; $b = 30; $w = 640; $h = 220;
        $valeurs = [];
        for ($i = 0; $i < $jours; $i++) {
            $timestamp = strtotime($debut . ' +' . $i . ' days');
            $jour = date('Y-m-d', $timestamp === false ? time() : $timestamp);
            $valeurs[] = ['jour' => $jour, 'ca' => $parJour[$jour] ?? 0.0];
        }

        $max = max(1.0, ...array_column($valeurs, 'ca'));
        $n   = count($valeurs);

        $points = [];
        foreach ($valeurs as $i => $v) {
            $points[] = [
                'x'     => round($l + $i * ($w - $l - $r) / max(1, $n - 1), 1),
                'y'     => round($h - $b - ($v['ca'] / $max) * ($h - $t - $b), 1),
                'jour'  => $v['jour'],
                'ca'    => $v['ca'],
            ];
        }

        return [
            'w' => $w, 'h' => $h, 'l' => $l, 'b' => $b, 't' => $t, 'r' => $r,
            'max'      => $max,
            'points'   => $points,
            'polyline' => implode(' ', array_map(static fn ($p) => $p['x'] . ',' . $p['y'], $points)),
        ];
    }

    private function commandeStatutDisponible(): bool
    {
        if ($this->hasCommandeStatut !== null) {
            return $this->hasCommandeStatut;
        }

        try {
            $this->ligne('SELECT statut FROM Commande LIMIT 1');
            $this->hasCommandeStatut = true;
        } catch (\Throwable $e) {
            $this->hasCommandeStatut = false;
        }

        return $this->hasCommandeStatut;
    }
}
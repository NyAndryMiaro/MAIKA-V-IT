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
    private const JOURS_COURTS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mer', 4 => 'Jeu', 5 => 'Ven', 6 => 'Sam', 7 => 'Dim'];

    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /**
     * @param Engine $app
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
        $hier       = date('Y-m-d', strtotime('-1 day'));
        $debut      = date('Y-m-d', strtotime('-' . ($jours - 1) . ' days'));
        $debutPrec  = date('Y-m-d', strtotime('-' . ($jours * 2 - 1) . ' days'));
        $finPrec    = date('Y-m-d', strtotime('-' . $jours . ' days'));

        // --- Indicateurs du jour ---
        $caJour = $this->ligne(
            "SELECT COALESCE(SUM(total), 0) AS somme FROM Commande
             WHERE statut IN ('validated', 'delivered') AND date(date) = ?",
            [$aujourdhui]
        );
        $caHier = $this->ligne(
            "SELECT COALESCE(SUM(total), 0) AS somme FROM Commande
             WHERE statut IN ('validated', 'delivered') AND date(date) = ?",
            [$hier]
        );
        $caJourValeur = (float) ($caJour['somme'] ?? 0);
        $caHierValeur = (float) ($caHier['somme'] ?? 0);

        $commandesJour = (int) ($this->ligne(
            'SELECT COUNT(*) AS n FROM Commande WHERE date(date) = ?',
            [$aujourdhui]
        )['n'] ?? 0);
        $enCours = (int) ($this->ligne(
            "SELECT COUNT(*) AS n FROM Commande
             WHERE date(date) = ? AND statut IN ('draft', 'validated')",
            [$aujourdhui]
        )['n'] ?? 0);

        // --- Période affichée (graphique + panier moyen) ---
        $periode = $this->ligne(
            "SELECT COALESCE(SUM(total), 0) AS somme, COUNT(*) AS n FROM Commande
             WHERE statut IN ('validated', 'delivered') AND date(date) BETWEEN ? AND ?",
            [$debut, $aujourdhui]
        );
        $periodeSomme = (float) ($periode['somme'] ?? 0);
        $periodeNb    = (int) ($periode['n'] ?? 0);
        $panierMoyen  = $periodeNb > 0 ? $periodeSomme / $periodeNb : 0.0;

        $precedente = $this->ligne(
            "SELECT COALESCE(SUM(total), 0) AS somme, COUNT(*) AS n FROM Commande
             WHERE statut IN ('validated', 'delivered') AND date(date) BETWEEN ? AND ?",
            [$debutPrec, $finPrec]
        );
        $precNb    = (int) ($precedente['n'] ?? 0);
        $precSomme = (float) ($precedente['somme'] ?? 0);
        $panierMoyenPrec = $precNb > 0 ? $precSomme / $precNb : 0.0;

        // --- Meilleur plat et classement du jour ---
        $top = $this->ligne(
            "SELECT p.nom, COALESCE(SUM(cl.quantite), 0) AS q
             FROM Commande c
             JOIN CommandeLine cl ON cl.idOrder = c.id
             JOIN Product p ON p.id = cl.idProduct
             WHERE c.statut IN ('validated', 'delivered') AND date(c.date) = ?
             GROUP BY p.id, p.nom
             ORDER BY q DESC, p.nom ASC
             LIMIT 1",
            [$aujourdhui]
        );

        $classement = $this->requete(
            "SELECT p.nom, p.prix, ca.nom AS categorie_nom, SUM(cl.quantite) AS q
             FROM Commande c
             JOIN CommandeLine cl ON cl.idOrder = c.id
             JOIN Product p ON p.id = cl.idProduct
             LEFT JOIN Category ca ON ca.id = p.idCategorie
             WHERE c.statut IN ('validated', 'delivered') AND date(c.date) = ?
             GROUP BY p.id, p.nom, p.prix, ca.nom
             ORDER BY q DESC, p.nom ASC
             LIMIT 5",
            [$aujourdhui]
        );

        // --- Série par jour pour le graphique ---
        $serie = $this->requete(
            "SELECT date(date) AS jour, COALESCE(SUM(total), 0) AS ca
             FROM Commande
             WHERE statut IN ('validated', 'delivered') AND date(date) BETWEEN ? AND ?
             GROUP BY date(date)",
            [$debut, $aujourdhui]
        );
        $parJour = [];
        foreach ($serie as $ligneSerie) {
            $parJour[(string) $ligneSerie['jour']] = (float) $ligneSerie['ca'];
        }

        $this->app->render('dashboard/index', [
            'periodes'          => self::PERIODES,
            'jours'             => $jours,
            'debut'             => $debut,
            'aujourdhui'        => $aujourdhui,
            'du_jour'           => $commandesJour,
            'en_cours'          => $enCours,
            'ca_jour'           => $caJourValeur,
            'delta_ca_jour'     => $this->variation($caJourValeur, $caHierValeur),
            'panier_moyen'      => $panierMoyen,
            'delta_panier'      => $this->variation($panierMoyen, $panierMoyenPrec),
            'top_produit'       => $top !== null ? (string) $top['nom'] : '—',
            'top_produit_qte'   => $top !== null ? (int) $top['q'] : 0,
            'classement'        => $classement,
            'graphique'         => $this->preparerBarres($parJour, $debut, $jours, $aujourdhui),
            'total_periode'     => $periodeSomme,
            'current_page'      => 'dashboard',
        ]);
    }

    /** Variation en pourcentage entre deux valeurs (null si la référence est nulle). */
    private function variation(float $valeur, float $reference): ?float
    {
        if ($reference <= 0.0) {
            return null;
        }

        return (($valeur - $reference) / $reference) * 100;
    }

    /**
     * Barres verticales du graphique : une barre par jour, coordonnées SVG prêtes pour Twig.
     *
     * @param array<string,float> $parJour
     * @return array{w:int,h:int,bars:array<int,array<string,mixed>>,max:float,total:float,top:int,bottom:int,left:int,right:int}
     */
    private function preparerBarres(array $parJour, string $debut, int $jours, string $aujourdhui): array
    {
        $w = 640;
        $h = 260;
        $gauche = 20;
        $droite = 10;
        $haut = 34;
        $bas = 34;

        $valeurs = [];
        for ($i = 0; $i < $jours; $i++) {
            $ts = strtotime($debut . ' +' . $i . ' days');
            $jour = date('Y-m-d', $ts === false ? time() : $ts);
            $valeurs[] = ['jour' => $jour, 'ca' => $parJour[$jour] ?? 0.0];
        }

        $maxValeur = max(1.0, ...array_column($valeurs, 'ca'));
        $n = count($valeurs);
        $largeurZone = $w - $gauche - $droite;
        $emplacement = $largeurZone / max(1, $n);
        $largeurBarre = max(8.0, min(38.0, $emplacement * 0.52));
        $hauteurZone = $h - $haut - $bas;

        $bars = [];
        $total = 0.0;
        foreach ($valeurs as $i => $v) {
            $total += $v['ca'];
            $ts = strtotime($v['jour']);
            $numJour = $ts === false ? 1 : (int) date('N', $ts);
            $estAujourdhui = $v['jour'] === $aujourdhui;
            $hauteurBarre = $v['ca'] > 0 ? max(4.0, ($v['ca'] / $maxValeur) * $hauteurZone) : 2.0;
            $x = $gauche + $i * $emplacement + ($emplacement - $largeurBarre) / 2;
            $y = $h - $bas - $hauteurBarre;

            $bars[] = [
                'x'        => round($x, 1),
                'y'        => round($y, 1),
                'w'        => round($largeurBarre, 1),
                'h'        => round($hauteurBarre, 1),
                'cx'       => round($x + $largeurBarre / 2, 1),
                'label'    => $estAujourdhui ? 'Auj.' : (self::JOURS_COURTS[$numJour] ?? ''),
                'ca'       => $v['ca'],
                'jour'     => $v['jour'],
                'aujourdhui' => $estAujourdhui,
            ];
        }

        return [
            'w' => $w, 'h' => $h, 'bars' => $bars, 'max' => $maxValeur, 'total' => $total,
            'top' => $haut, 'bottom' => $bas, 'left' => $gauche, 'right' => $droite,
        ];
    }
}

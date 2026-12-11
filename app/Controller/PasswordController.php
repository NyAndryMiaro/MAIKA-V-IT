<?php

declare(strict_types=1);

namespace App\Controller;

use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class PasswordController
{
    /** @var Engine<object> */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /**
     * @param Engine<object> $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    public function index(): void
    {
        $sql = '
            SELECT
                d.id,
                d.idUser,
                d.daty,
                d.idEtat,
                e.libelle AS etat_libelle
            FROM DemandeReinitialisation d
            LEFT JOIN EtatDemande e ON e.id = d.idEtat
            ORDER BY d.daty DESC, d.id DESC
        ';

        $demandes = $this->db->fetchAll($sql);

        $this->app->render('demandeReinitialisation/demandes', [
            'titre'    => 'Demandes de réinitialisation',
            'demandes' => $demandes,
        ]);
    }
}
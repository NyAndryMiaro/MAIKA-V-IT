<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\CommandeController;
use App\Utils\CommandeStatutService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\net\Response;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class CommandeControllerStatutTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/commande_controller_status_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE User (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE Customer (id INTEGER PRIMARY KEY, nom TEXT, email TEXT)');
        $this->db->exec(
            'CREATE TABLE Commande (
                id INTEGER PRIMARY KEY,
                idCustomer INTEGER NULL,
                idUser INTEGER NULL,
                date TEXT NULL,
                statut TEXT NOT NULL,
                total REAL NULL
            )'
        );
        $this->db->exec("INSERT INTO User (id, nom) VALUES (10, 'Alice')");
        $this->db->exec("INSERT INTO Commande (id, idUser, date, statut) VALUES (1, 10, '2026-12-10 10:00:00', 'draft')");
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000003_create_commande_status_history.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);

        $this->session = new Session(['test_mode' => true]);
        $this->session->set('user_id', 10);
        $this->session->set('user_role', 'Utilisateur');
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testStatusPostWithoutValidCsrfDoesNotChangeOrderOrHistory(): void
    {
        $request = (object) ['data' => new Collection([
            'statut' => 'validated',
            'csrf_token' => 'invalid-token',
        ])];
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(403);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'response', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with('erreur/404', $this->isType('array'));

        $controller = new CommandeController(
            $app,
            $this->db,
            $this->session,
            new CommandeStatutService($this->db)
        );
        $controller->changerStatut(1);

        $this->assertSame('draft', $this->db->fetchField('SELECT statut FROM Commande WHERE id = 1'));
        $this->assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM CommandeStatutHistorique'));
    }
}
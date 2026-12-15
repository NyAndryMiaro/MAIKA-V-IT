<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\CommandeStatutService;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class CommandeStatutServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var CommandeStatutService */
    private $service;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/commande_status_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE User (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)');
        $this->db->exec(
            'CREATE TABLE Commande (
                id INTEGER PRIMARY KEY,
                statut TEXT NOT NULL,
                idUser INTEGER NULL,
                date TEXT NULL
            )'
        );
        $this->db->exec("INSERT INTO User (id, nom) VALUES (9, 'Bob')");
        $this->db->exec("INSERT INTO Commande (id, statut, idUser, date) VALUES (1, 'draft', 9, '2026-12-01 10:00:00')");
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000003_create_commande_status_history.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);
        $this->service = new CommandeStatutService($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testTransitionsAreRoleAndStateBound(): void
    {
        $this->assertSame(['validated'], CommandeStatutService::transitionsPermises('draft', false));
        $this->assertSame(['validated', 'cancelled'], CommandeStatutService::transitionsPermises('draft', true));
        $this->assertSame([], CommandeStatutService::transitionsPermises('delivered', true));
        $this->assertSame([], CommandeStatutService::transitionsPermises('unknown', true));
    }

    public function testAllowedTransitionsAreStoredChronologicallyWithActor(): void
    {
        $this->assertSame('draft', $this->service->changer(1, 'validated', 9, false));
        $this->assertSame('validated', $this->service->changer(1, 'delivered', 9, true));

        $history = $this->service->historique(1);
        $this->assertCount(3, $history);
        $this->assertNull($history[0]['ancienStatut']);
        $this->assertSame('draft', $history[0]['nouveauStatut']);
        $this->assertSame('draft', $history[1]['ancienStatut']);
        $this->assertSame('validated', $history[1]['nouveauStatut']);
        $this->assertSame('Bob', $history[1]['user_nom']);
        $this->assertSame('validated', $history[2]['ancienStatut']);
        $this->assertSame('delivered', $history[2]['nouveauStatut']);
        $this->assertSame(9, (int) $history[2]['idUser']);
    }

    public function testForbiddenTransitionDoesNotChangeStatusOrAddHistory(): void
    {
        $this->assertNull($this->service->changer(1, 'delivered', 9, false));
        $this->assertSame('draft', $this->db->fetchField('SELECT statut FROM Commande WHERE id = 1'));
        $this->assertSame(1, (int) $this->db->fetchField('SELECT COUNT(*) FROM CommandeStatutHistorique'));
    }
}
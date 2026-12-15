<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\ClientController;
use App\Utils\AuditLogService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class ClientControllerAuditTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /** @var AuditLogService */
    private $auditLog;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/client_audit_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec(
            'CREATE TABLE Customer (
                id INTEGER PRIMARY KEY,
                nom TEXT NOT NULL,
                email TEXT NOT NULL,
                deleted_at TEXT
            )'
        );
        $this->db->exec('CREATE TABLE Commande (id INTEGER PRIMARY KEY, idCustomer INTEGER)');
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000001_create_audit_log.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);

        $this->session = new Session(['test_mode' => true]);
        $this->session->set('user_id', 9);
        $this->auditLog = new AuditLogService($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testSoftDeleteIsAuditedWithActorAndEntityId(): void
    {
        $this->db->exec("INSERT INTO Customer (id, nom, email) VALUES (7, 'Client', 'client@example.test')");
        $controller = $this->controller('/clients');
        $controller->supprimer('7');

        $this->assertNotNull($this->db->fetchField('SELECT deleted_at FROM Customer WHERE id = 7'));
        $row = $this->db->fetchAll('SELECT * FROM AuditLog')[0];
        $this->assertSame('customer_soft_deleted', $row['action_key']);
        $this->assertSame(9, (int) $row['actor_user_id']);
        $this->assertSame('Customer', $row['entity_type']);
        $this->assertSame(7, (int) $row['entity_id']);
    }

    public function testPermanentDeleteIsAuditedAndAuditSurvivesEntityRemoval(): void
    {
        $this->db->exec("INSERT INTO Customer (id, nom, email, deleted_at) VALUES (7, 'Client', 'client@example.test', '2026-12-01 10:00:00')");
        $controller = $this->controller('/clients/corbeille');
        $controller->supprimerDef('7');

        $this->assertFalse($this->db->fetchField('SELECT id FROM Customer WHERE id = 7'));
        $this->assertSame('customer_hard_deleted', $this->db->fetchField('SELECT action_key FROM AuditLog'));
        $this->assertSame(7, (int) $this->db->fetchField('SELECT entity_id FROM AuditLog'));
    }

    private function controller(string $redirect): ClientController
    {
        $request = (object) ['data' => new Collection(['csrf_token' => Csrf::token($this->session)])];
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects($this->once())->method('redirect')->with($redirect);

        return new ClientController($app, $this->db, $this->session, $this->auditLog);
    }
}
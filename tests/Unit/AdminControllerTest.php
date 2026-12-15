<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminController;
use App\Utils\AuditLogService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class AdminControllerTest extends TestCase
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
        $this->dbPath = sys_get_temp_dir() . '/admin_audit_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec('CREATE TABLE User (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)');
        $this->db->exec('CREATE TABLE Role (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)');
        $this->db->exec(
            'CREATE TABLE RoleUser (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                idUser INTEGER NOT NULL,
                idRole INTEGER NOT NULL
            )'
        );
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000001_create_audit_log.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);

        $this->db->exec("INSERT INTO User (id, nom) VALUES (1, 'Admin'), (2, 'Utilisateur')");
        $this->db->exec("INSERT INTO Role (id, nom) VALUES (1, 'Utilisateur'), (2, 'Gestionnaire'), (3, 'Administrateur')");
        $this->db->exec('INSERT INTO RoleUser (idUser, idRole) VALUES (1, 3), (2, 1)');

        $this->session = new Session(['test_mode' => true]);
        $this->session->set('user_id', 1);
        $this->auditLog = new AuditLogService($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRoleChangeAndAuditAreCommittedTogether(): void
    {
        $controller = $this->controller(['role' => 'Gestionnaire']);
        $controller->changerRole(2);

        $role = $this->db->fetchField(
            'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE ru.idUser = ?',
            [2]
        );
        $this->assertSame('Gestionnaire', $role);
        $this->assertSame('user_role_changed', $this->db->fetchField('SELECT action_key FROM AuditLog'));
        $details = json_decode((string) $this->db->fetchField('SELECT details_json FROM AuditLog'), true);
        $this->assertSame(['from_role' => 'Utilisateur', 'to_role' => 'Gestionnaire'], $details);
        $this->assertSame(1, (int) $this->db->fetchField('SELECT actor_user_id FROM AuditLog'));
        $this->assertSame(2, (int) $this->db->fetchField('SELECT subject_user_id FROM AuditLog'));
    }

    public function testLastAdministratorCannotBeDemoted(): void
    {
        $this->session->set('user_id', 2);
        $controller = $this->controller(['role' => 'Gestionnaire']);
        $controller->changerRole(1);

        $role = $this->db->fetchField(
            'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE ru.idUser = ?',
            [1]
        );
        $this->assertSame('Administrateur', $role);
        $this->assertSame(0, (int) $this->db->fetchField('SELECT COUNT(*) FROM AuditLog'));
    }

    /** @param array<string,string> $data */
    private function controller(array $data): AdminController
    {
        $data['csrf_token'] = Csrf::token($this->session);
        $request = (object) ['data' => new Collection($data), 'query' => new Collection()];
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects($this->once())->method('redirect')->with('/admin/utilisateurs');

        return new AdminController($app, $this->db, $this->session, $this->auditLog);
    }
}
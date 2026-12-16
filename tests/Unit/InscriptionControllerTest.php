<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\InscriptionController;
use App\Utils\AuditLogService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class InscriptionControllerTest extends TestCase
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
        $this->dbPath = sys_get_temp_dir() . '/inscription_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec(
            'CREATE TABLE User (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                motdepasse TEXT NOT NULL
            )'
        );
        $this->db->exec('CREATE TABLE Role (id INTEGER PRIMARY KEY AUTOINCREMENT, nom TEXT NOT NULL UNIQUE)');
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
        $this->db->exec("INSERT INTO Role (nom) VALUES ('Utilisateur')");

        $this->session = new Session(['test_mode' => true]);
        $this->auditLog = new AuditLogService($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testRegistrationCreatesAccountAndRedirectsToLogin(): void
    {
        $request = (object) [
            'data' => new Collection([
                'csrf_token' => Csrf::token($this->session),
                'nom' => 'Nouveau',
                'email' => 'nouveau@example.test',
                'motdepasse' => 'motdepasse-solide',
                'confirmation' => 'motdepasse-solide',
            ]),
        ];
        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->expects($this->once())->method('redirect')->with('/login');

        $controller = new InscriptionController($app, $this->db, $this->session, $this->auditLog);
        $controller->inscrire();

        $user = $this->db->fetchAll('SELECT * FROM User WHERE email = ?', ['nouveau@example.test']);
        $this->assertCount(1, $user);
        $this->assertTrue(password_verify('motdepasse-solide', (string) $user[0]['motdepasse']));
        $role = $this->db->fetchField(
            'SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE ru.idUser = ?',
            [(int) $user[0]['id']]
        );
        $this->assertSame('Utilisateur', $role);
        $this->assertSame(
            'Compte créé. Vous pouvez maintenant vous connecter.',
            $this->session->get('flash_success')
        );
    }
}

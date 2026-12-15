<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\LoginController;
use App\Utils\AuditLogService;
use App\Utils\Config;
use App\Utils\Csrf;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use flight\net\Response;
use flight\util\Collection;
use PHPUnit\Framework\TestCase;

class LoginControllerAuditTest extends TestCase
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
        $this->dbPath = sys_get_temp_dir() . '/login_audit_' . uniqid('', true) . '.sqlite';
        $this->db = DatabaseFactory::create(new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
        ]));
        $this->db->exec(
            'CREATE TABLE User (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL,
                motdepasse TEXT NOT NULL,
                email_verified_at TEXT DEFAULT NULL
            )'
        );
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000001_create_audit_log.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);

        $this->session = new Session(['test_mode' => true]);
        $this->auditLog = new AuditLogService($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testUnknownLoginAttemptIsRecordedWithoutEmailOrPassword(): void
    {
        $csrfToken = Csrf::token($this->session);
        $request = (object) [
            'data' => new Collection([
                'email' => 'private@example.test',
                'mdp' => 'DO_NOT_LOG_THIS_PASSWORD',
                'csrf_token' => $csrfToken,
            ]),
        ];
        $response = $this->getMockBuilder(Response::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['status'])
            ->getMock();
        $response->expects($this->once())->method('status')->with(401);

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'response', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('response')->willReturn($response);
        $app->expects($this->once())->method('render')->with('authentification/login-inscription', $this->isType('array'));

        $controller = new LoginController($app, $this->db, $this->session, $this->auditLog);
        $controller->login();

        $row = $this->db->fetchAll('SELECT * FROM AuditLog')[0];
        $this->assertSame('login_failed', $row['action_key']);
        $this->assertNull($row['subject_user_id']);
        $this->assertNull($row['details_json']);
        $serialized = json_encode($row);
        $this->assertIsString($serialized);
        $this->assertStringNotContainsString('private@example.test', $serialized);
        $this->assertStringNotContainsString('DO_NOT_LOG_THIS_PASSWORD', $serialized);
    }
}
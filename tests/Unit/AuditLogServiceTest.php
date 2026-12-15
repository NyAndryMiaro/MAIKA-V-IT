<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\AuditLogService;
use App\Utils\Config;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class AuditLogServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var AuditLogService */
    private $auditLog;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/audit_log_' . uniqid('', true) . '.sqlite';
        $config = new Config(['database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath]]);
        $this->db = DatabaseFactory::create($config);
        $this->db->exec('CREATE TABLE User (id INTEGER PRIMARY KEY, nom TEXT NOT NULL)');

        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000001_create_audit_log.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);

        $this->db->exec("INSERT INTO User (id, nom) VALUES (1, 'Alice'), (2, 'Bob')");
        $this->auditLog = new AuditLogService($this->db);
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testAuditDetailsNeverPersistPasswordsEmailsOrTokens(): void
    {
        $this->auditLog->record(
            'login_failed',
            null,
            1,
            'User',
            1,
            [
                'password' => 'SECRET_PASSWORD',
                'email' => 'private@example.test',
                'token' => 'SECRET_TOKEN',
                'to_role' => 'Administrateur',
            ]
        );

        $row = $this->db->fetchAll('SELECT * FROM AuditLog')[0];
        $this->assertNull($row['actor_user_id']);
        $this->assertNull($row['details_json']);
        $serialized = json_encode($row);
        $this->assertIsString($serialized);
        $this->assertStringNotContainsString('SECRET_PASSWORD', $serialized);
        $this->assertStringNotContainsString('private@example.test', $serialized);
        $this->assertStringNotContainsString('SECRET_TOKEN', $serialized);
    }

    public function testDeletionEventStoresOnlyItsAllowlistedMode(): void
    {
        $this->auditLog->record(
            'customer_hard_deleted',
            1,
            null,
            'Customer',
            42,
            [
                'deletion_mode' => 'hard',
                'password' => 'SECRET_PASSWORD',
                'email' => 'private@example.test',
            ]
        );

        $row = $this->db->fetchAll('SELECT details_json FROM AuditLog')[0];
        $this->assertSame(['deletion_mode' => 'hard'], json_decode((string) $row['details_json'], true));
    }

    public function testSearchFiltersByActionUserAndDateAndPaginates(): void
    {
        for ($i = 0; $i < 30; $i++) {
            if ($i % 2 === 0) {
                $this->auditLog->record('login_failed', null, 1, 'User', 1);
            } else {
                $this->auditLog->record('customer_soft_deleted', 2, null, 'Customer', $i + 1, ['deletion_mode' => 'soft']);
            }
        }

        $all = $this->auditLog->search([]);
        $this->assertSame(30, $all['total']);
        $this->assertCount(25, $all['rows']);
        $this->assertTrue($all['hasNext']);

        $today = gmdate('Y-m-d');
        $filtered = $this->auditLog->search([
            'action' => 'login_failed',
            'user_id' => '1',
            'from' => $today,
            'to' => $today,
            'page' => '1',
        ]);
        $this->assertSame(15, $filtered['total']);
        $this->assertCount(15, $filtered['rows']);
        $this->assertFalse($filtered['hasNext']);
        $this->assertSame('Alice', $filtered['rows'][0]['subject_name']);
    }

    public function testInvalidFiltersAreDiscardedAndActionNamesAreAllowlisted(): void
    {
        $this->auditLog->record('login_failed');
        $result = $this->auditLog->search([
            'action' => "login_failed' OR 1=1 --",
            'user_id' => '1 OR 1=1',
            'from' => '2026-99-99',
            'to' => 'not-a-date',
            'page' => '-1',
        ]);

        $this->assertSame(1, $result['total']);
        $this->assertSame(1, $result['page']);
        $this->assertSame('', $result['filters']['action']);
        $this->assertSame('', $result['filters']['user_id']);
        $this->assertSame('', $result['filters']['from']);
        $this->assertSame('', $result['filters']['to']);
    }
}
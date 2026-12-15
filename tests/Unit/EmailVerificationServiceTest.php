<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Config;
use App\Utils\EmailSender;
use App\Utils\EmailVerificationService;
use App\Utils\DatabaseFactory;
use flight\database\SimplePdo;
use PHPUnit\Framework\TestCase;

class EmailVerificationServiceTest extends TestCase
{
    /** @var string */
    private $dbPath;

    /** @var SimplePdo */
    private $db;

    /** @var RecordingEmailSender */
    private $sender;

    /** @var int */
    private $userId;

    protected function setUp(): void
    {
        $this->dbPath = sys_get_temp_dir() . '/email_verification_' . uniqid('', true) . '.sqlite';
        $config = new Config([
            'database' => ['driver' => 'sqlite', 'file_path' => $this->dbPath],
            'app' => ['url' => 'https://example.test', 'base_url' => '/shop'],
        ]);
        $this->db = DatabaseFactory::create($config);
        $this->db->exec(
            'CREATE TABLE User (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                nom TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                motdepasse TEXT NOT NULL,
                email_verified_at TEXT DEFAULT NULL
            )'
        );
        $migrationPath = dirname(__DIR__, 2) . '/migrations/20261215000000_create_email_verification.sql';
        $migration = file_get_contents($migrationPath);
        self::assertNotFalse($migration);
        $this->db->exec($migration);
        $insert = $this->db->prepare(
            'INSERT INTO User (nom, email, motdepasse, email_verified_at) VALUES (?, ?, ?, ?)'
        );
        $insert->execute(['Test', 'ancien@example.test', 'hash', null]);
        $this->userId = (int) $this->db->lastInsertId();
        $this->sender = new RecordingEmailSender();
    }

    protected function tearDown(): void
    {
        if (is_file($this->dbPath)) {
            unlink($this->dbPath);
        }
    }

    public function testVerificationTokenIsStoredHashedAndCanOnlyBeUsedOnce(): void
    {
        $service = $this->service();

        $this->assertTrue($service->issue($this->userId, 'ancien@example.test'));
        $token = $this->tokenFromMessage();
        $this->assertStringContainsString('https://example.test/shop/email-verification/confirmer', $this->sender->messages[0]['body']);
        $storedHash = $this->db->fetchField(
            'SELECT token_hash FROM EmailVerification WHERE user_id = ?',
            [$this->userId]
        );
        $this->assertSame(hash('sha256', $token), $storedHash);
        $this->assertNotSame($token, $storedHash);

        $this->assertTrue($service->verify($token));
        $this->assertNotEmpty($this->db->fetchField('SELECT email_verified_at FROM User WHERE id = ?', [$this->userId]));
        $this->assertFalse($service->verify($token));
    }

    public function testAddressChangeKeepsOldAddressUntilNewAddressIsVerified(): void
    {
        $this->setVerifiedAt(gmdate('Y-m-d H:i:s'));
        $service = $this->service();

        $this->assertTrue($service->issue($this->userId, 'nouveau@example.test'));
        $this->assertSame('ancien@example.test', $this->db->fetchField('SELECT email FROM User WHERE id = ?', [$this->userId]));

        $this->assertTrue($service->verify($this->tokenFromMessage()));
        $this->assertSame('nouveau@example.test', $this->db->fetchField('SELECT email FROM User WHERE id = ?', [$this->userId]));
    }

    public function testExpiredTokenCannotVerifyAddress(): void
    {
        $service = $this->service();
        $this->assertTrue($service->issue($this->userId, 'ancien@example.test'));
        $this->db->exec("UPDATE EmailVerification SET expires_at = '2000-01-01 00:00:00'");

        $this->assertFalse($service->verify($this->tokenFromMessage()));
        $this->assertNull($this->db->fetchField('SELECT email_verified_at FROM User WHERE id = ?', [$this->userId]));
    }

    public function testResendDoesNotSendAgainDuringCooldown(): void
    {
        $service = $this->service();
        $this->assertTrue($service->issue($this->userId, 'ancien@example.test'));
        $service->resend('ancien@example.test');

        $this->assertCount(1, $this->sender->messages);
    }

    private function service(): EmailVerificationService
    {
        return new EmailVerificationService(
            $this->db,
            $this->sender,
            new Config([
                'app' => ['url' => 'https://example.test', 'base_url' => '/shop'],
                'mail' => ['from' => 'no-reply@example.test'],
            ])
        );
    }

    private function setVerifiedAt(string $timestamp): void
    {
        $stmt = $this->db->prepare('UPDATE User SET email_verified_at = ? WHERE id = ?');
        $stmt->execute([$timestamp, $this->userId]);
    }

    private function tokenFromMessage(): string
    {
        $this->assertNotEmpty($this->sender->messages);
        $body = $this->sender->messages[count($this->sender->messages) - 1]['body'];
        $this->assertSame(1, preg_match('/[?&]token=([a-f0-9]{64})/', $body, $matches));

        return isset($matches[1]) ? $matches[1] : '';
    }
}

class RecordingEmailSender extends EmailSender
{
    /** @var array<int,array{recipient:string,subject:string,body:string}> */
    public $messages = [];

    public function __construct()
    {
    }

    public function send(string $recipient, string $subject, string $body): bool
    {
        $this->messages[] = ['recipient' => $recipient, 'subject' => $subject, 'body' => $body];

        return true;
    }
}
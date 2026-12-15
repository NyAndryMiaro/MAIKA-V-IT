<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\AdminController;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class AdminControllerTest extends TestCase
{
    private function createDb(): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
        $db->exec("INSERT INTO Role (id, nom) VALUES (1, 'Utilisateur'), (2, 'Gestionnaire'), (3, 'Administrateur')");
        $db->exec("INSERT INTO User (id, nom, email, motdepasse, actif) VALUES
            (1, 'Admin', 'admin@maikavit.mg', 'x', 1),
            (3, 'Toky', 'toky.salle@maikavit.mg', 'x', 1)");
        $db->exec('INSERT INTO RoleUser (idUser, idRole) VALUES (1, 3), (3, 1)');

        return $db;
    }

    /**
     * @param array<string,mixed> $data
     * @param array<int,string>   $redirects
     */
    private function mockEngine(array $data, array &$redirects): Engine
    {
        $request = new \stdClass();
        $request->data = new \ArrayObject($data);
        $request->query = [];

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['request', 'redirect', 'render'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('redirect')->willReturnCallback(static function (string $url) use (&$redirects): void {
            $redirects[] = $url;
        });

        return $app;
    }

    /**
     * @param array<string,mixed> $store
     */
    private function mockSession(array &$store): Session
    {
        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get', 'set'])
            ->getMock();
        $session->method('get')->willReturnCallback(static function (string $key) use (&$store) {
            return $store[$key] ?? null;
        });
        $session->method('set')->willReturnCallback(static function (string $key, $value) use (&$store, &$session): Session {
            $store[$key] = $value;
            return $session;
        });

        return $session;
    }

    public function testChangerRoleMetAJourLeRoleEtJournalise(): void
    {
        $db = $this->createDb();
        $redirects = [];
        $store = ['user_id' => 1];
        $engine = $this->mockEngine(['role' => 'Gestionnaire'], $redirects);
        $session = $this->mockSession($store);

        $controller = new AdminController($engine, $db, $session);
        $controller->changerRole('3');

        $stmt = $db->prepare('SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE ru.idUser = 3');
        $stmt->execute();
        $this->assertSame('Gestionnaire', (string) $stmt->fetchColumn());
        $this->assertSame(['/admin/comptes'], $redirects);

        $stmt = $db->prepare("SELECT COUNT(*) FROM AuditLog WHERE action = 'changement_role'");
        $stmt->execute();
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }

    public function testAdminNePeutPasRetirerSonPropreRoleAdministrateur(): void
    {
        $db = $this->createDb();
        $redirects = [];
        $store = ['user_id' => 1];
        $engine = $this->mockEngine(['role' => 'Utilisateur'], $redirects);
        $session = $this->mockSession($store);

        $controller = new AdminController($engine, $db, $session);
        $controller->changerRole('1');

        $stmt = $db->prepare('SELECT r.nom FROM RoleUser ru JOIN Role r ON r.id = ru.idRole WHERE ru.idUser = 1');
        $stmt->execute();
        $this->assertSame('Administrateur', (string) $stmt->fetchColumn());
        $this->assertSame(['/admin/comptes'], $redirects);
    }

    public function testReinitialiserMotDePasseNeJournalisePasLeMotDePasse(): void
    {
        $db = $this->createDb();
        $redirects = [];
        $store = ['user_id' => 1];
        $engine = $this->mockEngine([], $redirects);
        $session = $this->mockSession($store);

        $controller = new AdminController($engine, $db, $session);
        $controller->reinitialiserMotDePasse('3');

        $stmt = $db->prepare("SELECT details FROM AuditLog WHERE action = 'reinitialisation_mot_de_passe'");
        $stmt->execute();
        $details = (string) $stmt->fetchColumn();
        $this->assertStringContainsString('Compte #3', $details);

        $flash = $store['flash_success'] ?? '';
        $this->assertIsString($flash);
        $this->assertStringContainsString('Mot de passe temporaire', $flash);
    }
}

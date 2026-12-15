<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\PanierController;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class PanierControllerTest extends TestCase
{
    private function createDb(): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
        $db->exec("INSERT INTO Role (id, nom) VALUES (1, 'Utilisateur')");
        $db->exec("INSERT INTO User (id, nom, email, motdepasse, actif) VALUES (3, 'Rabe Toky', 'toky.salle@maikavit.mg', 'x', 1)");
        $db->exec("INSERT INTO Category (id, nom, description) VALUES (1, 'Burgers', 'Classiques')");
        $db->exec("INSERT INTO Product (id, nom, idCategorie, prix, stock, description, image)
                   VALUES (1, 'Le Classic', 1, 8900, 10, 'Steak grillé.', 'images/products/classic.jpg')");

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

    public function testAjouterAjouteLePlatAuPanierEnSession(): void
    {
        $db = $this->createDb();
        $redirects = [];
        $store = ['user_id' => 3];
        $engine = $this->mockEngine(['idProduct' => 1, 'retour' => 'panier'], $redirects);
        $session = $this->mockSession($store);

        $controller = new PanierController($engine, $db, $session);
        $controller->ajouter();

        $panier = $store['panier'] ?? null;
        $this->assertIsArray($panier);
        $this->assertSame(1, $panier['lignes'][1]['quantite']);
        $this->assertSame(['/panier'], $redirects);
    }

    public function testEnvoyerCreeUneCommandeBrouillonEtVideLePanier(): void
    {
        $db = $this->createDb();
        $redirects = [];
        $store = [
            'user_id' => 3,
            'panier'  => [
                'table'  => 'Table 02 (Terrasse)',
                'type'   => 'sur_place',
                'lignes' => [
                    1 => ['quantite' => 2, 'note' => 'Sans oignon'],
                ],
            ],
        ];
        $engine = $this->mockEngine([], $redirects);
        $session = $this->mockSession($store);

        $controller = new PanierController($engine, $db, $session);
        $controller->envoyer();

        $this->assertSame(['/commandes/1'], $redirects);

        $stmt = $db->prepare('SELECT idUser, statut, total FROM Commande WHERE id = 1');
        $stmt->execute();
        $commande = $stmt->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($commande);
        $this->assertSame(3, (int) $commande['idUser']);
        $this->assertSame('draft', (string) $commande['statut']);
        $this->assertEqualsWithDelta(17800.0, (float) $commande['total'], 0.01);

        $stmt = $db->prepare('SELECT quantite, unit_price FROM CommandeLine WHERE idOrder = 1');
        $stmt->execute();
        $ligne = $stmt->fetch(\PDO::FETCH_ASSOC);
        $this->assertIsArray($ligne);
        $this->assertEqualsWithDelta(2.0, (float) $ligne['quantite'], 0.01);
        $this->assertEqualsWithDelta(8900.0, (float) $ligne['unit_price'], 0.01);

        $panier = $store['panier'] ?? null;
        $this->assertIsArray($panier);
        $this->assertSame([], $panier['lignes']);

        $stmt = $db->prepare("SELECT COUNT(*) FROM AuditLog WHERE action = 'commande_envoyee'");
        $stmt->execute();
        $this->assertSame(1, (int) $stmt->fetchColumn());
    }

    public function testEnvoyerAvecPanierVideRedirigeSansCreerDeCommande(): void
    {
        $db = $this->createDb();
        $redirects = [];
        $store = ['user_id' => 3];
        $engine = $this->mockEngine([], $redirects);
        $session = $this->mockSession($store);

        $controller = new PanierController($engine, $db, $session);
        $controller->envoyer();

        $this->assertSame(['/panier'], $redirects);
        $stmt = $db->prepare('SELECT COUNT(*) FROM Commande');
        $stmt->execute();
        $this->assertSame(0, (int) $stmt->fetchColumn());
    }
}

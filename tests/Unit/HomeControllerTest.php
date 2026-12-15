<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controller\HomeController;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;
use PHPUnit\Framework\TestCase;

class HomeControllerTest extends TestCase
{
    private function createDb(): SimplePdo
    {
        $db = new SimplePdo('sqlite::memory:');
        $db->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
        $db->exec("INSERT INTO Category (id, nom, description) VALUES (1, 'Burgers', 'Du classique au double steak.')");
        $db->exec("INSERT INTO Product (id, nom, idCategorie, prix, stock, description, image)
                   VALUES (1, 'Le Classic', 1, 8900, 10, 'Steak grillé, cheddar.', 'images/products/classic.jpg')");

        return $db;
    }

    public function testIndexRendersWelcomeGroupedByCategory(): void
    {
        $request = new \stdClass();
        $request->query = [];

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'request'])
            ->getMock();
        $app->method('request')->willReturn($request);

        $rendered = null;
        $app->expects($this->once())
            ->method('render')
            ->willReturnCallback(static function (string $template, array $data) use (&$rendered): void {
                $rendered = ['template' => $template, 'data' => $data];
            });

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $session->method('get')->willReturn(null);

        $controller = new HomeController($app, $this->createDb(), $session);
        $controller->index();

        $this->assertIsArray($rendered);
        $this->assertSame('welcome', $rendered['template']);
        $sections = $rendered['data']['sections'];
        $this->assertIsArray($sections);
        $this->assertCount(1, $sections);
        $this->assertSame('Burgers', $sections[0]['nom']);
        $this->assertSame('Le Classic', $sections[0]['products'][0]['nom']);
        $this->assertSame(0, $rendered['data']['panier_count']);
    }

    public function testPanierCountSumsQuantitiesFromSession(): void
    {
        $request = new \stdClass();
        $request->query = [];

        $app = $this->getMockBuilder(Engine::class)
            ->disableOriginalConstructor()
            ->addMethods(['render', 'request'])
            ->getMock();
        $app->method('request')->willReturn($request);
        $app->method('render');

        $session = $this->getMockBuilder(Session::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['get'])
            ->getMock();
        $session->method('get')->willReturn([
            'table'  => 'Table 02 (Terrasse)',
            'type'   => 'sur_place',
            'lignes' => [
                1 => ['quantite' => 2, 'note' => ''],
                2 => ['quantite' => 1, 'note' => ''],
            ],
        ]);

        $rendered = null;
        $app->expects($this->once())
            ->method('render')
            ->willReturnCallback(static function (string $template, array $data) use (&$rendered): void {
                $rendered = $data;
            });

        $controller = new HomeController($app, $this->createDb(), $session);
        $controller->index();

        $this->assertIsArray($rendered);
        $this->assertSame(3, $rendered['panier_count']);
    }
}

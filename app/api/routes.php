    <?php
    use App\api\v1\CommandeControllerV1;

    Flight::group('/api/v1', function () {
        Flight::route('GET /commandes',      [CommandeControllerV1::class, 'lister']);
        Flight::route('GET /commandes/@id',  [CommandeControllerV1::class, 'lire']);
        Flight::route('POST /commandes',      [CommandeControllerV1::class, 'creer']);
    });

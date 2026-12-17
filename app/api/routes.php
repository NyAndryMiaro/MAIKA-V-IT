<?php

declare(strict_types=1);

use App\api\v1\CommandeControllerV1;
use App\api\DeprecationMiddleware;

Flight::group('/api/v1', function () {
    Flight::route('GET /commandes',               [CommandeControllerV1::class, 'lister']);
    Flight::route('GET /commandes/@id:[0-9]+',    [CommandeControllerV1::class, 'lire']);
    Flight::route('POST /commandes',              [CommandeControllerV1::class, 'creer']);
    Flight::route('PUT /commandes/@id:[0-9]+',    [CommandeControllerV1::class, 'modifier']);
    Flight::route('DELETE /commandes/@id:[0-9]+', [CommandeControllerV1::class, 'supprimer']);
}, [new DeprecationMiddleware()]);

Flight::group('/api/v2', function () {
    $c = \App\api\v2\CommandeControllerV2::class;

    Flight::route('GET /commandes',               [$c, 'lister']);
    Flight::route('GET /commandes/@id:[0-9]+',    [$c, 'lire']);
    Flight::route('POST /commandes',              [$c, 'creer']);
    Flight::route('PUT /commandes/@id:[0-9]+',    [$c, 'modifier']);
    Flight::route('DELETE /commandes/@id:[0-9]+', [$c, 'supprimer']);
});
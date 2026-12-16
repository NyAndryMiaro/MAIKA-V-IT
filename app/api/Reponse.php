<?php

declare(strict_types=1);

namespace App\api;

use Flight;

class Reponse
{
    public static function ok($data, int $code = 200): void
    {
        Flight::json($data, $code);
    }

    public static function erreur(string $message, int $code): void
    {
        Flight::json(['erreur' => $message], $code);
    }

    public static function erreurV2(string $codeErreur, string $message, int $code, array $champs = []): void
    {
        $erreur = ['code' => $codeErreur, 'message' => $message];
        if ($champs !== []) {
            $erreur['champs'] = $champs;
        }

        Flight::json(['erreur' => $erreur], $code);
    }
}
<?php

declare(strict_types=1);

namespace App\Utils;

use flight\Session;

/** Jetons CSRF pour les formulaires utilisant la session de l'application. */
final class Csrf
{
    private const SESSION_KEY = 'csrf_token';

    public static function token(Session $session): string
    {
        $token = $session->get(self::SESSION_KEY);
        if (!is_string($token) || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            $token = bin2hex(random_bytes(32));
            $session->set(self::SESSION_KEY, $token);
        }

        return $token;
    }

    public static function renew(Session $session): string
    {
        $token = bin2hex(random_bytes(32));
        $session->set(self::SESSION_KEY, $token);

        return $token;
    }

    /** @param mixed $submitted */
    public static function isValid(Session $session, $submitted): bool
    {
        $expected = $session->get(self::SESSION_KEY);

        return is_string($expected)
            && is_string($submitted)
            && hash_equals($expected, $submitted);
    }
}
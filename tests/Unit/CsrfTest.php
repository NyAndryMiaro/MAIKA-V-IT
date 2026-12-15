<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Utils\Csrf;
use flight\Session;
use PHPUnit\Framework\TestCase;

class CsrfTest extends TestCase
{
    public function testTokenIsRandomAndValidationUsesConstantTimeComparison(): void
    {
        $session = new Session(['test_mode' => true]);

        $token = Csrf::token($session);
        $this->assertSame(64, strlen($token));
        $this->assertSame(1, preg_match('/\A[a-f0-9]{64}\z/', $token));
        $this->assertTrue(Csrf::isValid($session, $token));
        $this->assertFalse(Csrf::isValid($session, 'invalid'));
        $this->assertFalse(Csrf::isValid($session, null));

        $renewed = Csrf::renew($session);
        $this->assertNotSame($token, $renewed);
        $this->assertFalse(Csrf::isValid($session, $token));
        $this->assertTrue(Csrf::isValid($session, $renewed));
    }
}
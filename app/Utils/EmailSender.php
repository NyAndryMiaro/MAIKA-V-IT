<?php

declare(strict_types=1);

namespace App\Utils;

/** Envoi simple via le MTA configuré sur l'hébergement (fonction mail() de PHP). */
class EmailSender
{
    /** @var Config */
    private $config;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    public function send(string $recipient, string $subject, string $body): bool
    {
        $from = (string) $this->config->get('mail.from', 'no-reply@example.com');
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)
            || !filter_var($from, FILTER_VALIDATE_EMAIL)
            || strpos($from, "\r") !== false
            || strpos($from, "\n") !== false
        ) {
            return false;
        }

        return mail($recipient, $subject, $body, [
            'From' => $from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=UTF-8',
        ]);
    }
}
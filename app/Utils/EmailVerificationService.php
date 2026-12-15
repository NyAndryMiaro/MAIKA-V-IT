<?php

declare(strict_types=1);

namespace App\Utils;

use flight\database\SimplePdo;
use PDO;

/** Création, renvoi et consommation des liens de vérification à usage unique. */
class EmailVerificationService
{
    private const TOKEN_TTL_SECONDS = 86400;
    private const RESEND_DELAY_SECONDS = 60;

    /** @var SimplePdo */
    private $db;

    /** @var EmailSender */
    private $sender;

    /** @var Config */
    private $config;

    public function __construct(SimplePdo $db, EmailSender $sender, Config $config)
    {
        $this->db = $db;
        $this->sender = $sender;
        $this->config = $config;
    }

    /** Enregistre un jeton hashé puis envoie son lien à l'adresse cible. */
    public function issue(int $userId, string $email): bool
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        $token = bin2hex(random_bytes(32));
        $now = gmdate('Y-m-d H:i:s');
        $expiresAt = gmdate('Y-m-d H:i:s', time() + self::TOKEN_TTL_SECONDS);

        $this->db->beginTransaction();
        try {
            $delete = $this->db->prepare('DELETE FROM EmailVerification WHERE user_id = ?');
            $delete->execute([$userId]);

            $insert = $this->db->prepare(
                'INSERT INTO EmailVerification (user_id, target_email, token_hash, expires_at, sent_at)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insert->execute([$userId, $email, hash('sha256', $token), $expiresAt, $now]);
            $this->db->commit();
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }

        $baseUrl = rtrim((string) $this->config->get('app.url', 'http://localhost:8000'), '/');
        $urlParts = parse_url($baseUrl);
        if (!filter_var($baseUrl, FILTER_VALIDATE_URL)
            || !is_array($urlParts)
            || !isset($urlParts['scheme'], $urlParts['host'])
            || !in_array(strtolower((string) $urlParts['scheme']), ['http', 'https'], true)
            || isset($urlParts['user'])
            || isset($urlParts['pass'])
            || isset($urlParts['query'])
            || isset($urlParts['fragment'])
            || (isset($urlParts['path']) && $urlParts['path'] !== '')
        ) {
            return false;
        }
        $link = $baseUrl . $this->config->baseUrl()
            . 'email-verification/confirmer?token=' . rawurlencode($token);
        $body = "Bonjour,\n\n"
            . "Confirmez votre adresse e-mail en ouvrant le lien suivant :\n"
            . $link . "\n\n"
            . "Ce lien expire dans 24 heures. Si vous n'êtes pas à l'origine de cette demande, ignorez ce message.\n";

        return $this->sender->send($email, "Verification de l'adresse e-mail", $body);
    }

    /** Renvoi avec réponse indistincte pour éviter l'énumération des comptes. */
    public function resend(string $email): void
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT ev.user_id, ev.target_email, ev.sent_at
             FROM EmailVerification ev
             WHERE ev.target_email = ?'
        );
        $stmt->execute([$email]);
        $verification = $stmt->fetch(PDO::FETCH_ASSOC);

        if (is_array($verification)) {
            if (!$this->delaiEcoule((string) $verification['sent_at'])) {
                return;
            }
            $this->issue((int) $verification['user_id'], (string) $verification['target_email']);
            return;
        }

        $stmt = $this->db->prepare(
            'SELECT id, email FROM User WHERE email = ? AND email_verified_at IS NULL'
        );
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        if (is_array($user)) {
            $this->issue((int) $user['id'], (string) $user['email']);
        }
    }

    /** Vérifie le jeton et remplace l'adresse seulement après confirmation. */
    public function verify(string $token): bool
    {
        if (preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1) {
            return false;
        }

        $tokenHash = hash('sha256', $token);
        $this->db->beginTransaction();
        try {
            $stmt = $this->db->prepare(
                'SELECT ev.user_id, ev.target_email, ev.expires_at, u.email
                 FROM EmailVerification ev
                 JOIN User u ON u.id = ev.user_id
                 WHERE ev.token_hash = ?'
            );
            $stmt->execute([$tokenHash]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row) || strtotime((string) $row['expires_at'] . ' UTC') <= time()) {
                $delete = $this->db->prepare('DELETE FROM EmailVerification WHERE token_hash = ?');
                $delete->execute([$tokenHash]);
                $this->db->commit();
                return false;
            }

            $userId = (int) $row['user_id'];
            $targetEmail = (string) $row['target_email'];
            $currentEmail = (string) $row['email'];

            $consume = $this->db->prepare(
                'DELETE FROM EmailVerification WHERE user_id = ? AND token_hash = ?'
            );
            $consume->execute([$userId, $tokenHash]);
            if ($consume->rowCount() !== 1) {
                $this->db->commit();
                return false;
            }

            if ($targetEmail !== $currentEmail) {
                $duplicate = $this->db->prepare('SELECT id FROM User WHERE email = ? AND id != ?');
                $duplicate->execute([$targetEmail, $userId]);
                if ($duplicate->fetch(PDO::FETCH_ASSOC) !== false) {
                    $this->db->commit();
                    return false;
                }
            }

            $update = $this->db->prepare(
                'UPDATE User SET email = ?, email_verified_at = ? WHERE id = ?'
            );
            $update->execute([$targetEmail, gmdate('Y-m-d H:i:s'), $userId]);

            $this->db->commit();

            return true;
        } catch (\Throwable $e) {
            if ($this->db->inTransaction()) {
                $this->db->rollBack();
            }
            throw $e;
        }
    }

    private function delaiEcoule(string $sentAt): bool
    {
        $sentTimestamp = strtotime($sentAt . ' UTC');

        return $sentTimestamp === false || time() - $sentTimestamp >= self::RESEND_DELAY_SECONDS;
    }
}
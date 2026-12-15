<?php

declare(strict_types=1);

namespace App\Controller;

use DateTimeImmutable;
use flight\database\SimplePdo;
use flight\Engine;
use flight\Session;

class PasswordController
{
    /** @var Engine */
    private $app;

    /** @var SimplePdo */
    private $db;

    /** @var Session */
    private $session;

    /**
     * @param Engine $app
     */
    public function __construct(Engine $app, SimplePdo $db, Session $session)
    {
        $this->app = $app;
        $this->db = $db;
        $this->session = $session;
    }

    public function index(): void
    {
        $sql = '
            SELECT
                d.id,
                d.idUser,
                d.daty,
                d.expires_at,
                d.used_at,
                d.idEtat,
                e.libelle AS etat_libelle
            FROM DemandeReinitialisation d
            LEFT JOIN EtatDemande e ON e.id = d.idEtat
            ORDER BY d.daty DESC, d.id DESC
        ';

        $demandes = $this->db->fetchAll($sql);

        // Récupération puis suppression immédiate du lien généré (affichage ponctuel)
        $resetLink = $this->session->get('reset_link_generated');
        $flashMessage = $this->session->get('password_flash_message');
        $this->session->delete('reset_link_generated');
        $this->session->delete('password_flash_message');

        $this->app->render('demandeReinitialisation/demandes', [
            'titre'        => 'Demandes de réinitialisation',
            'demandes'     => $demandes,
            'resetLink'    => $resetLink,
            'flashMessage' => $flashMessage,
        ]);
    }

    public function valider(string $id): void
    {
        $demandeId = (int) $id;

        if ($demandeId <= 0) {
            $this->session->set('password_flash_message', 'Identifiant de demande invalide.');
            $this->app->redirect('/password');
            return;
        }

        $demande = $this->db->fetchRow(
            'SELECT id, idUser, idEtat, used_at FROM DemandeReinitialisation WHERE id = ?',
            [$demandeId]
        );

        if (!$demande) {
            $this->session->set('password_flash_message', 'Demande introuvable.');
            $this->app->redirect('/password');
            return;
        }

        if (!empty($demande['used_at'])) {
            $this->session->set('password_flash_message', 'Cette demande a déjà été utilisée.');
            $this->app->redirect('/password');
            return;
        }

        $etatValideeId = $this->getEtatIdByLibelle('Validée');
        if ($etatValideeId === null) {
            $this->session->set('password_flash_message', 'État Validée introuvable dans EtatDemande.');
            $this->app->redirect('/password');
            return;
        }

        $rawToken = bin2hex(random_bytes(32));
        $tokenHash = hash('sha256', $rawToken);
        $expiresAt = (new DateTimeImmutable('+15 minutes'))->format('Y-m-d H:i:s');

        $this->db->runQuery(
            'UPDATE DemandeReinitialisation
             SET token_hash = ?,
                 expires_at = ?,
                 used_at = NULL,
                 idEtat = ?
             WHERE id = ?',
            [
                $tokenHash,
                $expiresAt,
                $etatValideeId,
                $demandeId,
            ]
        );

        $baseUrl = rtrim((string) $this->app->request()->base, '/');
        $resetLink = $baseUrl . '/reset-password?token=' . urlencode($rawToken);

        $this->session->set('reset_link_generated', $resetLink);
        $this->session->set(
            'password_flash_message',
            'Demande #' . $demandeId . ' validée. Lien valable 15 minutes (usage unique) :'
        );

        $this->app->redirect('/password');
    }

    public function refuser(string $id): void
    {
        $demandeId = (int) $id;

        if ($demandeId <= 0) {
            $this->session->set('password_flash_message', 'Identifiant de demande invalide.');
            $this->app->redirect('/password');
            return;
        }

        $demande = $this->db->fetchRow(
            'SELECT id, used_at FROM DemandeReinitialisation WHERE id = ?',
            [$demandeId]
        );

        if (!$demande) {
            $this->session->set('password_flash_message', 'Demande introuvable.');
            $this->app->redirect('/password');
            return;
        }

        if (!empty($demande['used_at'])) {
            $this->session->set('password_flash_message', 'Impossible de refuser une demande déjà consommée.');
            $this->app->redirect('/password');
            return;
        }

        $etatRefuseeId = $this->getEtatIdByLibelle('Refusée');
        if ($etatRefuseeId === null) {
            $this->session->set('password_flash_message', 'État Refusée introuvable dans EtatDemande.');
            $this->app->redirect('/password');
            return;
        }

        $this->db->runQuery(
            'UPDATE DemandeReinitialisation
             SET token_hash = NULL,
                 expires_at = NULL,
                 idEtat = ?
             WHERE id = ?',
            [
                $etatRefuseeId,
                $demandeId,
            ]
        );

        $this->session->set('password_flash_message', 'Demande #' . $demandeId . ' refusée.');
        $this->app->redirect('/password');
    }

    private function getEtatIdByLibelle(string $libelle): ?int
    {
        $row = $this->db->fetchRow(
            'SELECT id FROM EtatDemande WHERE LOWER(libelle) = LOWER(?)',
            [$libelle]
        );

        return isset($row['id']) ? (int) $row['id'] : null;
    }

    /** Page « Mot de passe oublié » : demande de réinitialisation. */
    public function demandeForm(): void
    {
        $this->app->render('demandeReinitialisation/demande', [
            'message' => null,
            'error'   => null,
            'email'   => '',
        ]);
    }

    public function demandeSubmit(): void
    {
        $email = strtolower(trim((string) ($this->app->request()->data['email'] ?? '')));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->app->response()->status(400);
            $this->app->render('demandeReinitialisation/demande', [
                'message' => null,
                'error'   => 'Veuillez saisir une adresse e-mail valide.',
                'email'   => $email,
            ]);
            return;
        }

        $user = $this->db->fetchRow('SELECT id FROM User WHERE email = ?', [$email]);
        if ($user !== null) {
            $etatId = $this->getEtatIdByLibelle('En attente');
            $this->db->runQuery(
                'INSERT INTO DemandeReinitialisation (idUser, daty, idEtat) VALUES (?, ?, ?)',
                [(int) $user['id'], date('Y-m-d H:i:s'), $etatId]
            );
        }

        // Message identique que le compte existe ou non.
        $this->app->render('demandeReinitialisation/demande', [
            'message' => 'Si un compte correspond à cette adresse, une demande de réinitialisation a été enregistrée. Un gestionnaire vous transmettra le lien.',
            'error'   => null,
            'email'   => '',
        ]);
    }

    public function resetForm(): void
    {
        $rawToken = trim((string) ($this->app->request()->query['token'] ?? ''));
        $validation = $this->findValidResetRequest($rawToken);

        $this->app->render('demandeReinitialisation/reset_password', [
            'titre'        => 'Nouveau mot de passe',
            'token'        => $rawToken,
            'tokenValid'   => $validation['valid'],
            'errorMessage' => $validation['error'],
        ]);
    }

    public function resetSubmit(): void
    {
        $data = $this->app->request()->data;
        $rawToken = trim((string) ($data->token ?? ''));
        $password = (string) ($data->password ?? '');
        $passwordConfirm = (string) ($data->password_confirm ?? '');

        $validation = $this->findValidResetRequest($rawToken);
        if (!$validation['valid']) {
            $this->app->render('demandeReinitialisation/reset_password', [
                'titre'        => 'Nouveau mot de passe',
                'token'        => $rawToken,
                'tokenValid'   => false,
                'errorMessage' => $validation['error'],
            ]);
            return;
        }

        if (strlen($password) < 8) {
            $this->app->render('demandeReinitialisation/reset_password', [
                'titre'        => 'Nouveau mot de passe',
                'token'        => $rawToken,
                'tokenValid'   => true,
                'errorMessage' => 'Le mot de passe doit contenir au moins 8 caractères.',
            ]);
            return;
        }

        if ($password !== $passwordConfirm) {
            $this->app->render('demandeReinitialisation/reset_password', [
                'titre'        => 'Nouveau mot de passe',
                'token'        => $rawToken,
                'tokenValid'   => true,
                'errorMessage' => 'La confirmation du mot de passe ne correspond pas.',
            ]);
            return;
        }

        $demande = $validation['demande'];
        if ($demande === null) {
            $this->app->render('demandeReinitialisation/reset_password', [
                'titre'        => 'Nouveau mot de passe',
                'token'        => $rawToken,
                'tokenValid'   => false,
                'errorMessage' => 'Ce lien de réinitialisation est invalide.',
            ]);
            return;
        }
        $idUser = (int) $demande['idUser'];
        $idDemande = (int) $demande['id'];
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $now = (new DateTimeImmutable())->format('Y-m-d H:i:s');
        $etatUtiliseeId = $this->getEtatIdByLibelle('Utilisée');

        $this->db->runQuery(
            'UPDATE User SET motdepasse = ? WHERE id = ?',
            [
                $passwordHash,
                $idUser,
            ]
        );

        if ($etatUtiliseeId !== null) {
            $this->db->runQuery(
                'UPDATE DemandeReinitialisation
                 SET used_at = ?,
                     token_hash = NULL,
                     idEtat = ?
                 WHERE id = ?',
                [
                    $now,
                    $etatUtiliseeId,
                    $idDemande,
                ]
            );
        } else {
            $this->db->runQuery(
                'UPDATE DemandeReinitialisation
                 SET used_at = ?,
                     token_hash = NULL
                 WHERE id = ?',
                [
                    $now,
                    $idDemande,
                ]
            );
        }

        $this->session->set('password_flash_message', 'Votre mot de passe a bien été mis à jour. Vous pouvez vous connecter.');
        $this->app->redirect('/login');
    }

    /**
     * @return array{valid: bool, error: ?string, demande: ?array<string, mixed>}
     */
    private function findValidResetRequest(string $rawToken): array
    {
        if ($rawToken === '') {
            return [
                'valid'   => false,
                'error'   => 'Lien de réinitialisation invalide ou incomplet.',
                'demande' => null,
            ];
        }

        $tokenHash = hash('sha256', $rawToken);

        $ligneDemande = $this->db->fetchRow(
            'SELECT id, idUser, expires_at, used_at
             FROM DemandeReinitialisation
             WHERE token_hash = ?
             ORDER BY id DESC
             LIMIT 1',
            [$tokenHash]
        );
        $demande = $ligneDemande !== null ? $ligneDemande->getData() : null;

        if (!$demande) {
            return [
                'valid'   => false,
                'error'   => 'Ce lien de réinitialisation est invalide, déjà utilisé ou a été annulé.',
                'demande' => null,
            ];
        }

        if (!empty($demande['used_at'])) {
            return [
                'valid'   => false,
                'error'   => 'Ce lien de réinitialisation a déjà été utilisé.',
                'demande' => null,
            ];
        }

        if (empty($demande['expires_at'])) {
            return [
                'valid'   => false,
                'error'   => 'Ce lien de réinitialisation n\'a pas de date d\'expiration valide.',
                'demande' => null,
            ];
        }

        $now = new DateTimeImmutable();
        $expiresAt = new DateTimeImmutable((string) $demande['expires_at']);

        if ($now >= $expiresAt) {
            return [
                'valid'   => false,
                'error'   => 'Ce lien de réinitialisation a expiré.',
                'demande' => null,
            ];
        }

        return [
            'valid'   => true,
            'error'   => null,
            'demande' => $demande,
        ];
    }

}
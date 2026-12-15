<?php

declare(strict_types=1);

namespace App\Controller;

use App\Utils\Csrf;
use App\Utils\EmailVerificationService;
use flight\Engine;
use flight\Session;

class EmailVerificationController
{
    /** @var Engine */
    private $app;

    /** @var Session */
    private $session;

    /** @var EmailVerificationService */
    private $verification;

    /** @param Engine $app */
    public function __construct(Engine $app, Session $session, EmailVerificationService $verification)
    {
        $this->app = $app;
        $this->session = $session;
        $this->verification = $verification;
    }

    public function confirmerFormulaire(): void
    {
        $token = (string) ($this->app->request()->query['token'] ?? '');
        $this->app->render('authentification/verification-email', [
            'token' => $token,
            'csrf_token' => Csrf::token($this->session),
        ]);
    }

    public function confirmer(): void
    {
        $data = $this->app->request()->data;
        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->app->response()->status(403);
            $this->app->render('authentification/verification-email', [
                'token' => (string) ($data['token'] ?? ''),
                'csrf_token' => Csrf::token($this->session),
                'verification_error' => 'Le formulaire a expiré. Veuillez rouvrir le lien reçu par e-mail.',
            ]);
            return;
        }

        $verified = $this->verification->verify((string) ($data['token'] ?? ''));
        $this->session->set(
            $verified ? 'flash_success' : 'flash_error',
            $verified
                ? 'Adresse e-mail vérifiée. Vous pouvez maintenant vous connecter.'
                : 'Ce lien est invalide, expiré ou ne peut plus être utilisé. Demandez un nouveau lien.'
        );
        $this->app->redirect('/login');
    }

    public function renvoyer(): void
    {
        $data = $this->app->request()->data;
        if (!Csrf::isValid($this->session, $data['csrf_token'] ?? null)) {
            $this->app->response()->status(403);
            $this->app->render('authentification/login-inscription', [
                'csrf_token' => Csrf::token($this->session),
                'resend_error' => 'Le formulaire a expiré. Veuillez réessayer.',
            ]);
            return;
        }

        $email = strtolower(trim((string) ($data['email'] ?? '')));
        $this->verification->resend($email);
        $this->session->set(
            'flash_success',
            'Si cette adresse correspond à un compte non vérifié, un nouveau lien sera envoyé.'
        );
        $this->app->redirect('/login');
    }
}
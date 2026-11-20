<?php

declare(strict_types=1);

namespace CaptainPbx\CaptainCore\Security;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * Session-bound CSRF. JSON Content-Type is not a CSRF control.
 */
final class CsrfTokenManager
{
    public const SESSION_KEY = '_captain_csrf';
    public const HEADER = 'X-CSRF-Token';

    public function __construct(
        private readonly RequestStack $requestStack,
    ) {
    }

    public function token(): string
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $existing = $session->get(self::SESSION_KEY);
        if (is_string($existing) && $existing !== '') {
            return $existing;
        }
        $token = bin2hex(random_bytes(32));
        $session->set(self::SESSION_KEY, $token);

        return $token;
    }

    public function verify(?string $provided): void
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $expected = $session->get(self::SESSION_KEY);
        if (!is_string($expected) || $expected === '' || !is_string($provided) || $provided === '') {
            throw CsrfRejectedException::missing();
        }
        if (!hash_equals($expected, $provided)) {
            throw CsrfRejectedException::missing();
        }
    }

    public function rotate(): string
    {
        $session = $this->requestStack->getSession();
        if (!$session->isStarted()) {
            $session->start();
        }
        $token = bin2hex(random_bytes(32));
        $session->set(self::SESSION_KEY, $token);

        return $token;
    }
}

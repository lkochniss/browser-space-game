<?php

declare(strict_types=1);

namespace App\Common\Service;

use Symfony\Component\HttpFoundation\RequestStack;

/**
 * T-200: CSRF-Schutz der Web-Formulare mit einem Token je Sitzung. Eigener Dienst, weil
 * `symfony/security-csrf` `security-core` mitzieht, das Composer wegen offener
 * Sicherheitsmeldungen nicht installiert.
 */
final readonly class CsrfTokens
{
    private const KEY = 'csrf_token';

    public function __construct(private RequestStack $requests)
    {
    }

    public function get(): string
    {
        $session = $this->requests->getSession();
        $token = $session->get(self::KEY);
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(32));
            $session->set(self::KEY, $token);
        }

        return $token;
    }

    public function isValid(string $submitted): bool
    {
        $token = $this->requests->getSession()->get(self::KEY);

        return is_string($token) && $token !== '' && hash_equals($token, $submitted);
    }
}

<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\OAuth;

/**
 * A PKCE S256 verifier + challenge pair for "Login with SendSeven" OAuth 2.0.
 */
final readonly class PkcePair
{
    public function __construct(
        public string $verifier,
        public string $challenge,
        public string $method = 'S256',
    ) {}

    public static function generate(): self
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return new self($verifier, $challenge);
    }
}

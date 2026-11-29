<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks;

use SensitiveParameter;

/**
 * Verifies SendSeven's `X-SendSeven-Signature: t=<unix>,v1=<hex>[,v1=<old>]`
 * signature format used by:
 *
 * - Conversational Agent Context Endpoints (`s7cs_...`)
 * - WhatsApp Flows Custom Webhook Data Sources (`whfs_...`, sending two `v1`
 *   signatures during the 24-hour secret rotation window)
 *
 * Unlike standard webhooks (which send timestamp in `X-SendSeven-Timestamp` and
 * `sha256=<hex>` in `X-SendSeven-Signature`), these protocols pack both `t=` and
 * one or more `v1=` values into `X-SendSeven-Signature`.
 */
final readonly class SignatureHeaderVerifier
{
    public const int DEFAULT_TOLERANCE_SECONDS = 300;

    public function __construct(
        #[SensitiveParameter] private string $secret,
        private int $toleranceSeconds = self::DEFAULT_TOLERANCE_SECONDS,
    ) {}

    /**
     * @param  array<string, string|list<string>>  $headers  any letter case
     * @param  int|null  $now  Unix time; defaults to the current time
     *
     * @throws InvalidSignature
     */
    public function verify(string $body, array $headers, ?int $now = null): void
    {
        $normalised = Headers::normalize($headers);
        $header = $normalised['x-sendseven-signature'] ?? '';

        if ($header === '') {
            throw InvalidSignature::missingHeaders();
        }

        $timestamp = null;
        $signatures = [];

        foreach (explode(',', $header) as $part) {
            $trimmed = trim($part);

            if (! str_contains($trimmed, '=')) {
                continue;
            }

            [$key, $value] = explode('=', $trimmed, 2);
            $key = trim($key);
            $value = trim($value);

            if ($key === 't' && preg_match('/^\d+$/', $value) === 1) {
                $timestamp = $value;
            } elseif ($key === 'v1' && $value !== '') {
                $signatures[] = $value;
            }
        }

        if ($timestamp === null || $signatures === []) {
            throw InvalidSignature::missingHeaders();
        }

        $age = ($now ?? time()) - (int) $timestamp;

        if ($this->toleranceSeconds > 0 && abs($age) > $this->toleranceSeconds) {
            throw InvalidSignature::stale($age, $this->toleranceSeconds);
        }

        $expected = hash_hmac('sha256', $timestamp.'.'.$body, $this->secret);

        foreach ($signatures as $candidate) {
            if (hash_equals($expected, $candidate)) {
                return;
            }
        }

        throw InvalidSignature::mismatch();
    }

    /**
     * @param  array<string, string|list<string>>  $headers
     */
    public function isValid(string $body, array $headers, ?int $now = null): bool
    {
        try {
            $this->verify($body, $headers, $now);

            return true;
        } catch (InvalidSignature) {
            return false;
        }
    }

    /**
     * Build a signed `X-SendSeven-Signature` header value for tests.
     *
     * @param  list<string>  $extraSecrets  additional secrets to emit as extra `v1=` signatures
     */
    public static function header(
        #[SensitiveParameter] string $secret,
        string $body,
        ?int $timestamp = null,
        array $extraSecrets = [],
    ): string {
        $t = (string) ($timestamp ?? time());
        $parts = ["t={$t}", 'v1='.hash_hmac('sha256', $t.'.'.$body, $secret)];

        foreach ($extraSecrets as $extra) {
            $parts[] = 'v1='.hash_hmac('sha256', $t.'.'.$body, $extra);
        }

        return implode(',', $parts);
    }
}

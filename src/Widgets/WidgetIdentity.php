<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Widgets;

use InvalidArgumentException;
use SensitiveParameter;

/**
 * Signs a logged-in user's identity for SendSeven's Live Chat widget (v1).
 *
 * The signed message is "v1\n{user_id}\n{email}\n{phone}\n{issued_at}" keyed
 * with your widget's identity-verification secret (HMAC-SHA256, lowercase hex).
 *
 * @see https://docs.sendseven.com/guides/channels/widget-identity-verification
 */
final class WidgetIdentity
{
    /**
     * Build the signed identity array for `window.SendSevenConfig.identity`.
     *
     * @return array{user_id?: string, email?: string, phone?: string, name?: string, issued_at: int, signature: string}
     */
    public static function sign(
        #[SensitiveParameter] string $secret,
        string $userId = '',
        string $email = '',
        string $phone = '',
        ?string $name = null,
        ?int $issuedAt = null,
    ): array {
        if ($secret === '') {
            throw new InvalidArgumentException('A widget identity verification secret is required.');
        }

        if ($userId === '' && $email === '' && $phone === '') {
            throw new InvalidArgumentException('At least one of userId, email or phone must be non-empty.');
        }

        foreach (['userId' => $userId, 'email' => $email, 'phone' => $phone] as $field => $value) {
            if (str_contains($value, "\n") || str_contains($value, "\r")) {
                throw new InvalidArgumentException("{$field} must not contain newline characters.");
            }
        }

        $timestamp = $issuedAt ?? time();
        $message = implode("\n", ['v1', $userId, $email, $phone, (string) $timestamp]);
        $signature = hash_hmac('sha256', $message, $secret);

        $identity = [
            'issued_at' => $timestamp,
            'signature' => $signature,
        ];

        if ($userId !== '') {
            $identity['user_id'] = $userId;
        }

        if ($email !== '') {
            $identity['email'] = $email;
        }

        if ($phone !== '') {
            $identity['phone'] = $phone;
        }

        if ($name !== null && $name !== '') {
            $identity['name'] = $name;
        }

        return $identity;
    }
}

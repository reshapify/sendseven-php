<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\OAuth;

use Reshapify\SendSeven\Data\Data;
use Reshapify\SendSeven\Support\Attributes;
use SensitiveParameter;

/**
 * The response from POST /api/v1/oauth-apps/token.
 */
final readonly class OAuthTokens extends Data
{
    /**
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        #[SensitiveParameter] public string $accessToken,
        public string $tokenType,
        public int $expiresIn,
        #[SensitiveParameter] public ?string $refreshToken = null,
        public ?string $scope = null,
        public ?string $idToken = null,
        public ?string $tenantId = null,
        public ?string $tenantName = null,
        array $raw = [],
    ) {
        parent::__construct($raw);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'accessToken' => '[redacted]',
            'tokenType' => $this->tokenType,
            'expiresIn' => $this->expiresIn,
            'refreshToken' => $this->refreshToken === null ? null : '[redacted]',
            'scope' => $this->scope,
            'tenantId' => $this->tenantId,
            'tenantName' => $this->tenantName,
        ];
    }

    /**
     * @param  array<array-key, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $attributes = new Attributes($data, 'oauth_tokens');

        return new self(
            accessToken: $attributes->string('access_token'),
            tokenType: $attributes->nullableString('token_type') ?? 'Bearer',
            expiresIn: $attributes->int('expires_in'),
            refreshToken: $attributes->nullableString('refresh_token'),
            scope: $attributes->nullableString('scope'),
            idToken: $attributes->nullableString('id_token'),
            tenantId: $attributes->nullableString('tenant_id'),
            tenantName: $attributes->nullableString('tenant_name'),
            raw: $data,
        );
    }
}

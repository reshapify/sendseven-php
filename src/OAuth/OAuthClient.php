<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\OAuth;

use Reshapify\SendSeven\Exceptions\ApiException;
use Reshapify\SendSeven\Exceptions\ErrorFactory;
use Reshapify\SendSeven\Http\Method;
use Reshapify\SendSeven\Http\PsrTransport;
use Reshapify\SendSeven\Http\Request;
use Reshapify\SendSeven\Http\Transport;
use Reshapify\SendSeven\SendSeven;
use SensitiveParameter;

/**
 * OAuth 2.0 Authorization Code (+ PKCE S256) client for "Login with SendSeven".
 *
 * @see https://docs.sendseven.com/guides/oauth/login-with-sendseven
 */
final readonly class OAuthClient
{
    public const string AUTHORIZE_URL = 'https://app.sendseven.com/oauth/consent';

    private Transport $transport;

    public function __construct(
        private string $clientId,
        #[SensitiveParameter] private string $clientSecret,
        private string $redirectUri,
        ?Transport $transport = null,
        private string $authorizeUrl = self::AUTHORIZE_URL,
        string $baseUri = SendSeven::BASE_URI,
    ) {
        $this->transport = $transport ?? new PsrTransport($baseUri);
    }

    /**
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return [
            'clientId' => $this->clientId,
            'clientSecret' => '[redacted]',
            'redirectUri' => $this->redirectUri,
            'authorizeUrl' => $this->authorizeUrl,
        ];
    }

    /**
     * Build the consent URL to redirect the user to.
     *
     * @param  list<string>  $scopes
     */
    public function authorizationUrl(
        string $state,
        array $scopes = ['openid', 'profile', 'email'],
        ?string $tenantId = null,
        ?PkcePair $pkce = null,
    ): string {
        $query = [
            'response_type' => 'code',
            'client_id' => $this->clientId,
            'redirect_uri' => $this->redirectUri,
            'scope' => implode(' ', $scopes),
            'state' => $state,
        ];

        if ($tenantId !== null && $tenantId !== '') {
            $query['tenant_id'] = $tenantId;
        }

        if ($pkce instanceof PkcePair) {
            $query['code_challenge'] = $pkce->challenge;
            $query['code_challenge_method'] = $pkce->method;
        }

        return $this->authorizeUrl.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Exchange an authorization code for access and refresh tokens.
     *
     * @throws ApiException
     */
    public function exchangeCode(string $code, ?string $codeVerifier = null): OAuthTokens
    {
        $form = [
            'grant_type' => 'authorization_code',
            'code' => $code,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
            'redirect_uri' => $this->redirectUri,
        ];

        if ($codeVerifier !== null) {
            $form['code_verifier'] = $codeVerifier;
        }

        $request = new Request(Method::Post, '/oauth-apps/token', headers: ['Accept' => 'application/json'], form: $form);
        $response = $this->transport->send($request);

        if (! $response->successful()) {
            throw ErrorFactory::make($request, $response);
        }

        return OAuthTokens::fromArray($response->data());
    }

    /**
     * Refresh an access token using a long-lived refresh token.
     *
     * @throws ApiException
     */
    public function refreshToken(#[SensitiveParameter] string $refreshToken): OAuthTokens
    {
        $request = new Request(
            Method::Post,
            '/oauth-apps/token',
            headers: ['Accept' => 'application/json'],
            form: [
                'grant_type' => 'refresh_token',
                'refresh_token' => $refreshToken,
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ],
        );

        $response = $this->transport->send($request);

        if (! $response->successful()) {
            throw ErrorFactory::make($request, $response);
        }

        return OAuthTokens::fromArray($response->data());
    }

    /**
     * Fetch the signed-in user's OIDC profile (sub, name, email, picture, tenant_id).
     *
     * @return array<array-key, mixed>
     *
     * @throws ApiException
     */
    public function userInfo(#[SensitiveParameter] string $accessToken): array
    {
        $request = (new Request(Method::Get, '/oauth-apps/userinfo'))
            ->withHeader('Authorization', 'Bearer '.$accessToken)
            ->withHeader('Accept', 'application/json');

        $response = $this->transport->send($request);

        if (! $response->successful()) {
            throw ErrorFactory::make($request->withoutHeader('Authorization'), $response);
        }

        return $response->data();
    }

    /**
     * Revoke an access or refresh token (RFC 7009).
     *
     * @throws ApiException
     */
    public function revokeToken(#[SensitiveParameter] string $token, ?string $tokenTypeHint = null): void
    {
        $form = [
            'token' => $token,
            'client_id' => $this->clientId,
            'client_secret' => $this->clientSecret,
        ];

        if ($tokenTypeHint !== null) {
            $form['token_type_hint'] = $tokenTypeHint;
        }

        $request = new Request(Method::Post, '/oauth-apps/revoke', headers: ['Accept' => 'application/json'], form: $form);
        $response = $this->transport->send($request);

        if (! $response->successful()) {
            throw ErrorFactory::make($request, $response);
        }
    }
}

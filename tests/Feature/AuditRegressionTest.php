<?php

declare(strict_types=1);

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Reshapify\SendSeven\Exceptions\ApiException;
use Reshapify\SendSeven\Exceptions\AuthenticationFailed;
use Reshapify\SendSeven\Exceptions\ErrorDetail;
use Reshapify\SendSeven\Exceptions\FeatureDisabled;
use Reshapify\SendSeven\Exceptions\NotBillingAccountOwner;
use Reshapify\SendSeven\Exceptions\PermissionDenied;
use Reshapify\SendSeven\Exceptions\RateLimited;
use Reshapify\SendSeven\Http\FilePart;
use Reshapify\SendSeven\Http\Method;
use Reshapify\SendSeven\Http\PsrTransport;
use Reshapify\SendSeven\Http\Request;
use Reshapify\SendSeven\Http\Response;
use Reshapify\SendSeven\Http\RetryPolicy;
use Reshapify\SendSeven\OAuth\OAuthClient;
use Reshapify\SendSeven\OAuth\PkcePair;
use Reshapify\SendSeven\Pagination\Page;
use Reshapify\SendSeven\Pagination\Pagination;
use Reshapify\SendSeven\SendSeven;
use Reshapify\SendSeven\Testing\FakeTransport;
use Reshapify\SendSeven\Webhooks\Events\AgentGoalCompleted;
use Reshapify\SendSeven\Webhooks\Events\AttachmentSummarized;
use Reshapify\SendSeven\Webhooks\Events\CampaignEvent;
use Reshapify\SendSeven\Webhooks\Events\EmailEvent;
use Reshapify\SendSeven\Webhooks\Events\MessageReceived;
use Reshapify\SendSeven\Webhooks\Events\MessageStatusUpdated;
use Reshapify\SendSeven\Webhooks\Events\TagChanged;
use Reshapify\SendSeven\Webhooks\Events\WhatsAppFlowEvent;
use Reshapify\SendSeven\Webhooks\InvalidSignature;
use Reshapify\SendSeven\Webhooks\SignatureHeaderVerifier;
use Reshapify\SendSeven\Webhooks\Webhook;
use Reshapify\SendSeven\Widgets\WidgetIdentity;

it('returns binary Response from download endpoints and array data from untyped 2xx endpoints instead of void', function (): void {
    $fake = SendSeven::fake([
        'GET /attachments/att_1/download' => new Response(200, '%PDF-1.4-bytes', ['Content-Type' => 'application/pdf']),
        'GET /audit-log' => ['items' => [['id' => 'log_1']], 'total' => 1],
        'GET /channels/ch_1/file-support' => ['max_size_mb' => 16, 'supported' => ['image/jpeg']],
    ]);

    $download = $fake->client->attachments()->download('att_1');
    expect($download)->toBeInstanceOf(Response::class)
        ->and($download->body)->toBe('%PDF-1.4-bytes')
        ->and($download->header('content-type'))->toBe('application/pdf');

    expect($fake->client->auditLog()->list())->toBe(['items' => [['id' => 'log_1']], 'total' => 1])
        ->and($fake->client->channels()->getFileSupport('ch_1'))->toBe(['max_size_mb' => 16, 'supported' => ['image/jpeg']]);
});

it('encodes empty JSON bodies as {} and sanitises CRLF in multipart uploads', function (): void {
    $captured = [];
    $psr = new class($captured) implements ClientInterface
    {
        /** @param list<RequestInterface> $captured */
        public function __construct(public array &$captured) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $this->captured[] = $request;

            return new PsrResponse(200, ['Content-Type' => 'application/json'], '{}');
        }
    };

    $http = new HttpFactory;
    $transport = new PsrTransport('https://api.sendseven.test/api/v1', $psr, $http, $http);

    $transport->send(new Request(Method::Post, '/alerts/test', body: []));

    expect((string) $captured[0]->getBody())->toBe('{}');

    $transport->send(new Request(Method::Post, '/upload', multipart: [
        "file\r\nX-Evil: 1" => FilePart::fromContents('ok', "bad\r\nname.txt", "text/plain\r\nX-Injected: yes"),
    ]));
    $multipartBody = (string) $captured[1]->getBody();
    expect($multipartBody)->not->toContain("\r\nX-Injected:")
        ->and($multipartBody)->not->toContain("\r\nX-Evil:");

    $transport->send(new Request(Method::Post, '/oauth-apps/token', form: ['grant_type' => 'authorization_code', 'code' => 'abc']));
    expect($captured[2]->getHeaderLine('Content-Type'))->toBe('application/x-www-form-urlencoded')
        ->and((string) $captured[2]->getBody())->toBe('grant_type=authorization_code&code=abc');
});

it('strips Authorization header from ApiException requests and redacts tokens in debug info', function (): void {
    $fake = SendSeven::fake(['GET /channels' => Response::json(['detail' => 'Nope'], 401)]);

    try {
        $fake->client->channels()->list();
        test()->fail('Expected AuthenticationFailed');
    } catch (ApiException $apiException) {
        expect($apiException)->toBeInstanceOf(AuthenticationFailed::class)
            ->and($apiException->request->header('Authorization'))->toBeNull();
    }

    $factory = SendSeven::factory()->withToken('s7_top_secret_123');
    $client = $factory->make();

    expect($factory->__debugInfo()['token'])->toBe('[redacted]')
        ->and($client->connector()->__debugInfo()['token'])->toBe('[redacted]')
        ->and($client->fingerprint())->not->toContain('s7_top_secret_123')
        ->and($client->fingerprint())->toBe($factory->make()->fingerprint())
        ->and($client->fingerprint())->not->toBe($client->forTenant('t_other')->fingerprint());
});

it('keeps Factory immutable across with* calls', function (): void {
    $base = SendSeven::factory()->withToken('s7_base');
    $child = $base->withTenant('t_child')->withBaseUri('https://staging.sendseven.test/api/v1');

    expect($base->make()->tenantId())->toBeNull()
        ->and($child->make()->tenantId())->toBe('t_child')
        ->and($base->make()->fingerprint())->not->toBe($child->make()->fingerprint());
});

it('yields sequential keys from Page::lazy() and advances cursor-paginated lists without looping', function (): void {
    $p2 = new Page(['c', 'd'], new Pagination(4, 2, 2, 2, false, true));
    $p1 = new Page(['a', 'b'], new Pagination(4, 1, 2, 2, true, false), static fn (int $page): Page => $p2);

    expect(iterator_to_array($p1->lazy()))->toBe(['a', 'b', 'c', 'd']);

    $msg = static fn (string $id): array => ['id' => $id, 'conversation_id' => 'cv', 'channel_id' => 'ch', 'contact_id' => 'ct', 'direction' => 'inbound', 'message_type' => 'text', 'status' => 'received', 'created_at' => '2026-01-01T00:00:00Z'];
    $fake = SendSeven::fake([
        'GET /messages' => [
            Response::json(['items' => [$msg('m1')], 'pagination' => ['total' => 2, 'page' => 1, 'page_size' => 1, 'total_pages' => 2, 'has_next' => true, 'has_prev' => false, 'next_cursor' => 'cur_2']]),
            Response::json(['items' => [$msg('m2')], 'pagination' => ['total' => 2, 'page' => 2, 'page_size' => 1, 'total_pages' => 2, 'has_next' => false, 'has_prev' => true, 'next_cursor' => null]]),
        ],
    ]);

    $ids = array_map(static fn (Reshapify\SendSeven\Data\Message $m): string => $m->id, iterator_to_array($fake->client->messages()->list(cursor: 'cur_1')->lazy()));
    expect($ids)->toBe(['m1', 'm2']);
    $fake->assertSent('GET /messages', static fn (Request $r): bool => ($r->query['cursor'] ?? null) === 'cur_2');
});

it('uses the disambiguated idempotency header on Flows::startRun and sends If-Match on Flows::update', function (): void {
    $fake = SendSeven::fake([
        'POST /flows/fl_1/runs' => ['id' => 'run_1', 'flow_id' => 'fl_1', 'contact_id' => 'ct_1', 'status' => 'running', 'started_at' => '2026-01-01T00:00:00Z'],
        'PATCH /flows/fl_1' => ['id' => 'fl_1', 'name' => 'Updated', 'status' => 'draft', 'created_at' => '2026-01-01T00:00:00Z', 'updated_at' => '2026-01-01T00:00:00Z'],
    ]);

    $fake->client->flows()->startRun(flowId: 'fl_1', contactId: 'ct_1', idempotencyKey: 'body-key', idempotencyKeyIdempotency: 'hdr-key');
    $fake->assertSent('POST /flows/fl_1/runs', static fn (Request $r): bool => $r->header('Idempotency-Key') === 'hdr-key' && ($r->body['idempotency_key'] ?? null) === 'body-key');

    $fake->client->flows()->update(flowId: 'fl_1', name: 'Updated', ifMatch: '"v3"');
    $fake->assertSent('PATCH /flows/fl_1', static fn (Request $r): bool => $r->header('If-Match') === '"v3"');
});

it('does not swallow 401/429/500 errors in MessagesHelpers interactive fallback', function (int $status): void {
    $fake = SendSeven::fake([
        'POST /messages/send/interactive' => Response::json(['detail' => 'Error'], $status),
        'POST /messages' => ['id' => 'dup', 'status' => 'sent'],
    ]);

    expect(fn (): Reshapify\SendSeven\Data\InteractiveMessage|\Reshapify\SendSeven\Data\Message => $fake->client->messages()->sendButtons('ch_1', 'c_1', 'Pick', ['a' => 'A']))
        ->toThrow(ApiException::class);

    $fake->assertNotSent('POST /messages');
})->with([401, 403, 429, 500]);

it('treats FeatureDisabled and NotBillingAccountOwner as PermissionDenied and fixes ErrorDetail + Retry-After + FilePart + headers', function (): void {
    $req = Request::get('/test')->withHeader('Accept', 'text/plain')->withHeader('accept', 'application/json');
    expect($req->header('Accept'))->toBe('application/json')
        ->and(count($req->headers))->toBe(1);

    $res = new Response(429, '', ['Retry-After' => gmdate('D, d M Y H:i:s', time() + 15).' GMT']);
    expect($res->header('retry-after'))->not->toBeNull();

    $rateLimited = new RateLimited($req, $res, ErrorDetail::from($res));
    expect($rateLimited->retryAfter())->toBeGreaterThanOrEqual(13)->toBeLessThanOrEqual(16);

    $policy = new RetryPolicy(3, -100);
    expect($policy->baseDelayMilliseconds)->toBe(0)
        ->and($policy->delayMilliseconds(1, new Response(429, '', ['Retry-After' => '-5'])))->toBe(0);

    $emptyDetail = ErrorDetail::from(new Response(500, '{"detail":{}}'));
    expect($emptyDetail->code)->toBeNull();

    $topCode = ErrorDetail::from(new Response(402, '{"code":"insufficient_balance","message":"Top up"}'));
    expect($topCode->code)->toBe('insufficient_balance')
        ->and($topCode->message)->toBe('Top up');

    expect(new FeatureDisabled($req, new Response(403), new ErrorDetail('x')))->toBeInstanceOf(PermissionDenied::class)
        ->and(new NotBillingAccountOwner($req, new Response(403), new ErrorDetail('x')))->toBeInstanceOf(PermissionDenied::class)
        ->and(fn (): FilePart => FilePart::fromPath(sys_get_temp_dir()))->toThrow(InvalidArgumentException::class);
});

it('parses new webhook event types, list_id replies, failure errors, and unsupported placeholders', function (): void {
    $failed = Webhook::parse(json_encode([
        'id' => 'evt_f1',
        'type' => 'message.failed',
        'event_id' => 'msg_1',
        'data' => [
            'error' => 'Re-engagement message',
            'message' => [
                'id' => 'msg_1',
                'message_type' => 'text',
                'status' => 'failed',
                'meta' => [
                    'last_failed_error' => ['errors' => [['code' => 131047, 'title' => 'Re-engagement']]],
                ],
            ],
            'contact_method' => ['id' => 'cm_1', 'method_type' => 'whatsapp_bsuid', 'value' => 'bsuid_1'],
        ],
    ], JSON_THROW_ON_ERROR));

    expect($failed)->toBeInstanceOf(MessageStatusUpdated::class)
        ->and($failed->errorCode())->toBe('131047')
        ->and($failed->errorMessage())->toBe('Re-engagement message')
        ->and($failed->contactMethod?->value)->toBe('bsuid_1');

    $listReply = Webhook::parse(json_encode([
        'id' => 'evt_l1',
        'type' => 'message.received',
        'data' => [
            'message' => [
                'id' => 'msg_2',
                'message_type' => 'interactive',
                'reply_to_id' => 'msg_0',
                'attachments' => [['type' => 'list_reply', 'list_id' => 'ship_exp', 'list_title' => 'Express']],
            ],
        ],
    ], JSON_THROW_ON_ERROR));

    expect($listReply)->toBeInstanceOf(MessageReceived::class)
        ->and($listReply->message->replyToId)->toBe('msg_0')
        ->and($listReply->message->buttonReply()?->id)->toBe('ship_exp')
        ->and($listReply->message->buttonReply()?->title)->toBe('Express')
        ->and($listReply->message->buttonReply()?->fromList)->toBeTrue();

    $unsupported = Webhook::parse(json_encode([
        'id' => 'evt_u1',
        'type' => 'message.received',
        'data' => [
            'message' => [
                'id' => 'msg_3',
                'message_type' => 'system',
                'text' => 'Unsupported message type received',
                'meta' => ['unsupported' => true, 'unsupported_type' => 'poll_creation'],
            ],
        ],
    ], JSON_THROW_ON_ERROR));

    expect($unsupported)->toBeInstanceOf(MessageReceived::class)
        ->and($unsupported->message->isUnsupported())->toBeTrue()
        ->and($unsupported->message->unsupportedType())->toBe('poll_creation')
        ->and($unsupported->message->typedText())->toBeNull();

    expect(Webhook::parse('{"id":"e1","type":"whatsapp_flow.completed","data":{"session_id":"s1","answers":{"name":"Ana"}}}'))->toBeInstanceOf(WhatsAppFlowEvent::class)
        ->and(Webhook::parse('{"id":"e2","type":"attachment.summarized","data":{"attachment_id":"a1","summary":{"text":"Invoice"}}}'))->toBeInstanceOf(AttachmentSummarized::class)
        ->and(Webhook::parse('{"id":"e3","type":"conversation.tag_added","data":{"tag":{"id":"t1","name":"VIP"}}}'))->toBeInstanceOf(TagChanged::class)
        ->and(Webhook::parse('{"id":"e4","type":"email.bounced","data":{"email_message_id":"em1"}}'))->toBeInstanceOf(EmailEvent::class)
        ->and(Webhook::parse('{"id":"e5","type":"campaign.message.sent","data":{"campaign_id":"cp1"}}'))->toBeInstanceOf(CampaignEvent::class)
        ->and(Webhook::parse('{"id":"e6","type":"agent.goal_completed","data":{"agent_id":"ag1"}}'))->toBeInstanceOf(AgentGoalCompleted::class);
});

it('signs Live Chat widget identities matching SendSeven official test vector and verifies rotating t=,v1= signatures', function (): void {
    $signed = WidgetIdentity::sign(
        secret: 'test_secret_do_not_use',
        userId: 'cust-123',
        email: 'ada@example.com',
        issuedAt: 1790000000,
    );

    expect($signed['signature'])->toBe('0a15d9d4883f9ff7eb08d59e3e0b1e9a90082a6a9d6239a61db2cb1cae135ff0')
        ->and($signed)->not->toHaveKey('phone');

    $body = '{"action":"INIT"}';
    $now = 1791374400;
    $header = SignatureHeaderVerifier::header('whfs_new', $body, $now, extraSecrets: ['whfs_old']);

    expect((new SignatureHeaderVerifier('whfs_new'))->isValid($body, ['X-SendSeven-Signature' => $header], $now + 10))->toBeTrue()
        ->and((new SignatureHeaderVerifier('whfs_old'))->isValid($body, ['X-SendSeven-Signature' => $header], $now + 10))->toBeTrue()
        ->and((new SignatureHeaderVerifier('whfs_wrong'))->isValid($body, ['X-SendSeven-Signature' => $header], $now + 10))->toBeFalse()
        ->and(fn () => (new SignatureHeaderVerifier('whfs_new'))->verify($body, ['X-SendSeven-Signature' => $header], $now + 500))->toThrow(InvalidSignature::class);
});

it('builds PKCE S256 OAuth URLs and exchanges/refreshes/revokes tokens', function (): void {
    $transport = new FakeTransport;
    $transport->queue('POST /oauth-apps/token', [
        'access_token' => 'eyJ_access',
        'token_type' => 'Bearer',
        'expires_in' => 3600,
        'refresh_token' => 'ref_123',
        'tenant_id' => 't_1',
        'tenant_name' => 'Acme',
    ]);
    $transport->queue('GET /oauth-apps/userinfo', ['sub' => 'usr_1', 'email' => 'ada@example.com', 'tenant_id' => 't_1']);
    $transport->queue('POST /oauth-apps/revoke', new Response(200));

    $oauth = new OAuthClient('s7_app_1', 's7_secret_1', 'https://app.test/callback', $transport);
    $pkce = PkcePair::generate();
    $url = $oauth->authorizationUrl('state_123', ['openid', 'profile', 'email', 'offline_access'], tenantId: 't_1', pkce: $pkce);

    expect($url)->toContain('code_challenge='.$pkce->challenge)
        ->and($url)->toContain('code_challenge_method=S256')
        ->and($url)->toContain('tenant_id=t_1');

    $tokens = $oauth->exchangeCode('auth_code_1', $pkce->verifier);
    expect($tokens->accessToken)->toBe('eyJ_access')
        ->and($tokens->tenantId)->toBe('t_1')
        ->and($tokens->__debugInfo()['accessToken'])->toBe('[redacted]')
        ->and($oauth->userInfo($tokens->accessToken)['sub'])->toBe('usr_1');

    $oauth->revokeToken($tokens->refreshToken ?? '', 'refresh_token');
    expect(count($transport->requests()))->toBe(3);
});

it('exposes prose-documented Billing and Team Chat Bot resources', function (): void {
    $fake = SendSeven::fake([
        'GET /billing/tenant-usage' => ['scope' => 'account', 'tenants' => []],
        'POST /team-chat/bot/channels/general/messages' => ['id' => 'tc_1', 'is_bot' => true],
    ]);

    expect($fake->client->billing()->getTenantUsage(scope: 'account', period: 1))->toBe(['scope' => 'account', 'tenants' => []])
        ->and($fake->client->teamChat()->postChannelMessage('general', 'Deploy succeeded', botName: 'Deploy Bot'))->toBe(['id' => 'tc_1', 'is_bot' => true]);
});

it('supports Partner & ISV endpoints, binary contract PDFs, message deletion, token self-inspection, and tenant legal_entity fields', function (): void {
    $fake = SendSeven::fake([
        'GET /partner/contract/pdf' => new Response(200, '%PDF-1.7-contract', ['Content-Type' => 'application/pdf']),
        'GET /partner/contract/signed-upload' => new Response(200, '%PDF-1.7-signed', ['Content-Type' => 'application/pdf']),
        'GET /api-tokens/me' => ['id' => 'tok_1', 'name' => 'Prod', 'scopes' => ['messages:send'], 'tenant_id' => 't_1'],
        'DELETE /messages/msg_1' => ['id' => 'msg_1', 'deleted' => true],
        'POST /tenants' => ['id' => 't_2', 'name' => 'Acme', 'slug' => 'acme', 'legal_entity' => 'end_customer', 'is_test' => false],
    ]);

    $pdf = $fake->client->partnerIsv()->getContractPdf('en');
    $signed = $fake->client->partnerIsv()->downloadSignedContract();
    $me = $fake->client->apiTokens()->getCurrent();
    $deleted = $fake->client->messages()->delete('msg_1');
    $tenant = $fake->client->tenants()->create(
        name: 'Acme',
        billingAccountId: 'ba_1',
        plan: 'api_only',
        legalEntity: 'end_customer',
        endCustomer: ['company_legal_name' => 'Acme LLC', 'company_country' => 'US'],
    );

    expect($pdf->body)->toBe('%PDF-1.7-contract')
        ->and($signed->body)->toBe('%PDF-1.7-signed')
        ->and($me->id)->toBe('tok_1')
        ->and($deleted->raw()['deleted'] ?? null)->toBeTrue()
        ->and($tenant->legalEntity)->toBe('end_customer')
        ->and($tenant->isTest)->toBeFalse();

    $fake->assertSent('POST /tenants', fn (Request $r): bool => ($r->body['legal_entity'] ?? null) === 'end_customer'
        && ($r->body['plan'] ?? null) === 'api_only'
        && is_array($r->body['end_customer'] ?? null)
        && ($r->body['end_customer']['company_legal_name'] ?? null) === 'Acme LLC');
});

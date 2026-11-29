<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A message was posted in a Team Chat channel.
 */
final readonly class TeamChatMessageCreated extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public ?string $messageId,
        public ?string $channelId,
        public ?string $content,
        public bool $isBot,
        public ?string $botName,
        array $raw = [],
    ) {
        parent::__construct($id, $type, $eventId, $createdAt, $tenantId, $data, $raw);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function fromPayload(array $payload, EventType|string $type): self
    {
        $envelope = new Attributes($payload, 'event');
        $data = $envelope->array('data');
        $attributes = new Attributes($data, 'event.data');
        $message = is_array($data['message'] ?? null) ? $data['message'] : $data;
        $msgAttributes = new Attributes($message, 'event.data.message');

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            messageId: $msgAttributes->nullableString('id') ?? $attributes->nullableString('message_id'),
            channelId: $msgAttributes->nullableString('channel_id') ?? $attributes->nullableString('channel_id'),
            content: $msgAttributes->nullableString('content') ?? $msgAttributes->nullableString('text'),
            isBot: $msgAttributes->bool('is_bot'),
            botName: $msgAttributes->nullableString('bot_name'),
            raw: $payload,
        );
    }
}

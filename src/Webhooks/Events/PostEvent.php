<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A social post was created, updated or deleted.
 */
final readonly class PostEvent extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $post
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public array $post,
        public ?string $postId,
        public ?string $channelId,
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
        $post = $attributes->array('post');

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            post: $post,
            postId: $attributes->nullableString('post_id') ?? (is_string($post['id'] ?? null) ? $post['id'] : null),
            channelId: $attributes->nullableString('channel_id') ?? (is_string($post['channel_id'] ?? null) ? $post['channel_id'] : null),
            raw: $payload,
        );
    }
}

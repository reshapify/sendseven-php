<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A social comment (Instagram/Facebook) was received, updated or deleted.
 */
final readonly class CommentEvent extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $comment
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public array $comment,
        public ?string $commentId,
        public ?string $postId,
        public ?string $channelId,
        public ?string $text,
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
        $comment = $attributes->array('comment');

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            comment: $comment,
            commentId: $attributes->nullableString('comment_id') ?? (is_string($comment['id'] ?? null) ? $comment['id'] : null),
            postId: $attributes->nullableString('post_id') ?? (is_string($comment['post_id'] ?? null) ? $comment['post_id'] : null),
            channelId: $attributes->nullableString('channel_id') ?? (is_string($comment['channel_id'] ?? null) ? $comment['channel_id'] : null),
            text: $attributes->nullableString('text') ?? (is_string($comment['text'] ?? null) ? $comment['text'] : null),
            raw: $payload,
        );
    }
}

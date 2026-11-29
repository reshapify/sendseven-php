<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * An AI summary of an inbound image or PDF attachment is ready.
 */
final readonly class AttachmentSummarized extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $summary
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public string $attachmentId,
        public ?string $messageId,
        public ?string $conversationId,
        public ?string $contactId,
        public ?string $channelId,
        public array $summary,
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

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            attachmentId: $attributes->string('attachment_id'),
            messageId: $attributes->nullableString('message_id'),
            conversationId: $attributes->nullableString('conversation_id'),
            contactId: $attributes->nullableString('contact_id'),
            channelId: $attributes->nullableString('channel_id'),
            summary: $attributes->array('summary'),
            raw: $payload,
        );
    }

    public function text(): ?string
    {
        return is_string($this->summary['text'] ?? null) ? $this->summary['text'] : null;
    }
}

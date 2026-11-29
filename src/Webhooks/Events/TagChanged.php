<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A tag was added to or removed from a contact or conversation.
 */
final readonly class TagChanged extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $tag
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public array $tag,
        public ?string $contactId,
        public ?string $conversationId,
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
        $contact = is_array($data['contact'] ?? null) ? $data['contact'] : [];
        $conversation = is_array($data['conversation'] ?? null) ? $data['conversation'] : [];

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            tag: $attributes->array('tag'),
            contactId: $attributes->nullableString('contact_id') ?? (is_string($contact['id'] ?? null) ? $contact['id'] : null),
            conversationId: $attributes->nullableString('conversation_id') ?? (is_string($conversation['id'] ?? null) ? $conversation['id'] : null),
            raw: $payload,
        );
    }

    public function tagId(): ?string
    {
        return is_string($this->tag['id'] ?? null) ? $this->tag['id'] : null;
    }

    public function tagName(): ?string
    {
        return is_string($this->tag['name'] ?? null) ? $this->tag['name'] : null;
    }
}

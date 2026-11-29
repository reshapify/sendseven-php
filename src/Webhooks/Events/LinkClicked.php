<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\Data\Contact;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A tracked link was clicked by a contact.
 */
final readonly class LinkClicked extends Event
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
        public ?string $linkId,
        public ?string $url,
        public ?string $shortUrl,
        public ?Contact $contact,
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
        $link = is_array($data['link'] ?? null) ? $data['link'] : [];

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            linkId: $attributes->nullableString('link_id') ?? (is_string($link['id'] ?? null) ? $link['id'] : null),
            url: $attributes->nullableString('url') ?? (is_string($link['destination_url'] ?? null) ? $link['destination_url'] : null),
            shortUrl: $attributes->nullableString('short_url') ?? (is_string($link['short_url'] ?? null) ? $link['short_url'] : null),
            contact: $attributes->nullableObject('contact', Contact::fromArray(...)),
            raw: $payload,
        );
    }
}

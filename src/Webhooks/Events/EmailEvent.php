<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * An email event: received, sent, delivered, bounced, opened or complained.
 */
final readonly class EmailEvent extends Event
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
        public ?string $emailMessageId,
        public ?string $conversationId,
        public ?string $contactId,
        public ?string $subject,
        public ?string $fromEmail,
        public ?string $toEmail,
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
        $email = is_array($data['email'] ?? null) ? $data['email'] : (is_array($data['message'] ?? null) ? $data['message'] : []);

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            emailMessageId: $attributes->nullableString('email_message_id') ?? (is_string($email['id'] ?? null) ? $email['id'] : null),
            conversationId: $attributes->nullableString('conversation_id') ?? (is_string($email['conversation_id'] ?? null) ? $email['conversation_id'] : null),
            contactId: $attributes->nullableString('contact_id') ?? (is_string($email['contact_id'] ?? null) ? $email['contact_id'] : null),
            subject: $attributes->nullableString('subject') ?? (is_string($email['subject'] ?? null) ? $email['subject'] : null),
            fromEmail: $attributes->nullableString('from') ?? (is_string($email['from_email'] ?? null) ? $email['from_email'] : null),
            toEmail: $attributes->nullableString('to') ?? (is_string($email['to_email'] ?? null) ? $email['to_email'] : null),
            raw: $payload,
        );
    }
}

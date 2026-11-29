<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\Data\Contact;
use Reshapify\SendSeven\Webhooks\Data\ContactMethod;
use Reshapify\SendSeven\Webhooks\Data\Conversation;
use Reshapify\SendSeven\Webhooks\Data\Message;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * An outbound message was sent, delivered, read or failed.
 */
final readonly class MessageStatusUpdated extends Event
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
        public Message $message,
        public ?Conversation $conversation,
        public ?Contact $contact,
        array $raw = [],
        public ?ContactMethod $contactMethod = null,
        public ?string $error = null,
    ) {
        parent::__construct($id, $type, $eventId, $createdAt, $tenantId, $data, $raw);
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    public static function fromPayload(array $payload, EventType|string $type): self
    {
        $envelope = new Attributes($payload, 'event');
        $attributes = new Attributes($envelope->array('data'), 'event.data');

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $envelope->array('data'),
            message: $attributes->object('message', Message::fromArray(...)),
            conversation: $attributes->nullableObject('conversation', Conversation::fromArray(...)),
            contact: $attributes->nullableObject('contact', Contact::fromArray(...)),
            raw: $payload,
            contactMethod: $attributes->nullableObject('contact_method', ContactMethod::fromArray(...)),
            error: $attributes->nullableString('error'),
        );
    }

    /**
     * sent, delivered, read or failed.
     */
    public function status(): string
    {
        return substr($this->typeName(), strlen('message.'));
    }

    public function failed(): bool
    {
        return $this->type === EventType::MessageFailed;
    }

    public function errorCode(): ?string
    {
        return $this->message->errorCode();
    }

    public function errorMessage(): ?string
    {
        return $this->error ?? $this->message->errorMessage();
    }
}

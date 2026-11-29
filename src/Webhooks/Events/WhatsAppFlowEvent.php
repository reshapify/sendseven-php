<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A WhatsApp Flow completed, changed status, or raised/cleared a health alert.
 */
final readonly class WhatsAppFlowEvent extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $answers
     * @param  array<array-key, mixed>  $writeback
     * @param  array<array-key, mixed>  $media
     * @param  array<array-key, mixed>  $alert
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public ?string $sessionId,
        public ?string $flowDefinitionId,
        public ?string $flowName,
        public ?string $metaFlowId,
        public ?string $channelId,
        public ?string $contactId,
        public ?string $conversationId,
        public ?string $messageId,
        public array $answers,
        public array $writeback,
        public array $media,
        public ?string $oldStatus,
        public ?string $newStatus,
        public ?string $healthStatus,
        public array $alert,
        public ?DateTimeImmutable $completedAt,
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
        $flow = is_array($data['flow'] ?? null) ? $data['flow'] : [];

        return new self(
            id: $envelope->string('id'),
            type: $type,
            eventId: $envelope->nullableString('event_id'),
            createdAt: $envelope->nullableDateTime('created_at'),
            tenantId: $envelope->nullableString('tenant_id'),
            data: $data,
            sessionId: $attributes->nullableString('session_id'),
            flowDefinitionId: $attributes->nullableString('flow_definition_id') ?? (is_string($flow['id'] ?? null) ? $flow['id'] : null),
            flowName: $attributes->nullableString('flow_name') ?? (is_string($flow['name'] ?? null) ? $flow['name'] : null),
            metaFlowId: $attributes->nullableString('meta_flow_id') ?? (is_string($flow['meta_flow_id'] ?? null) ? $flow['meta_flow_id'] : null),
            channelId: $attributes->nullableString('channel_id'),
            contactId: $attributes->nullableString('contact_id'),
            conversationId: $attributes->nullableString('conversation_id'),
            messageId: $attributes->nullableString('message_id'),
            answers: $attributes->array('answers'),
            writeback: $attributes->array('writeback'),
            media: $attributes->array('media'),
            oldStatus: $attributes->nullableString('old_status'),
            newStatus: $attributes->nullableString('new_status'),
            healthStatus: $attributes->nullableString('health_status'),
            alert: $attributes->array('alert'),
            completedAt: $attributes->nullableDateTime('completed_at'),
            raw: $payload,
        );
    }
}

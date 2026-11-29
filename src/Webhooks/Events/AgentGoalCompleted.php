<?php

declare(strict_types=1);

namespace Reshapify\SendSeven\Webhooks\Events;

use DateTimeImmutable;
use Reshapify\SendSeven\Support\Attributes;
use Reshapify\SendSeven\Webhooks\EventType;

/**
 * A Conversational Agent completed a structured skill goal.
 */
final readonly class AgentGoalCompleted extends Event
{
    /**
     * @param  array<array-key, mixed>  $data
     * @param  array<array-key, mixed>  $collected
     * @param  array<array-key, mixed>  $raw
     */
    public function __construct(
        string $id,
        EventType|string $type,
        ?string $eventId,
        ?DateTimeImmutable $createdAt,
        ?string $tenantId,
        array $data,
        public ?string $agentId,
        public ?string $skillId,
        public ?string $conversationId,
        public ?string $contactId,
        public array $collected,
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
            agentId: $attributes->nullableString('agent_id'),
            skillId: $attributes->nullableString('skill_id'),
            conversationId: $attributes->nullableString('conversation_id'),
            contactId: $attributes->nullableString('contact_id'),
            collected: $attributes->array('collected'),
            raw: $payload,
        );
    }
}

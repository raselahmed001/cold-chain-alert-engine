<?php

namespace App\Services\Webhooks;

use App\Enums\DeliveryStatus;
use App\Enums\WebhookEventType;
use App\Models\WebhookEndpoint;
use App\Models\WebhookEvent;
use App\Tenancy\TenantContext;
use Illuminate\Support\Str;

class WebhookPublisher
{
    public function __construct(
        private readonly TenantContext $tenant,
        private readonly DeliveryDispatcher $dispatcher,
    ) {}

    /**
     * Records an event and one pending delivery per subscribed endpoint. Must be
     * called inside the transaction of the state change that caused the event.
     *
     * @param  array<string, mixed>  $data
     */
    public function publish(WebhookEventType $type, string $dedupeKey, array $data): void
    {
        if (WebhookEvent::query()->where('dedupe_key', $dedupeKey)->exists()) {
            return;
        }

        $eventId = 'evt_'.Str::ulid();

        $event = WebhookEvent::create([
            'event_id' => $eventId,
            'type' => $type,
            'dedupe_key' => $dedupeKey,
            'payload' => json_encode([
                'id' => $eventId,
                'type' => $type->value,
                'created_at' => now()->toIso8601ZuluString(),
                'tenant_id' => $this->tenant->id(),
                'data' => $data,
            ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
        ]);

        $endpoints = WebhookEndpoint::query()
            ->where('is_active', true)
            ->whereJsonContains('events', $type->value)
            ->get();

        foreach ($endpoints as $endpoint) {
            $delivery = $event->deliveries()->create([
                'webhook_endpoint_id' => $endpoint->id,
                'status' => DeliveryStatus::Pending,
                'next_attempt_at' => now(),
            ]);

            $this->dispatcher->dispatch($delivery, $endpoint);
        }
    }
}

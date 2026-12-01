<?php

namespace App\Http\Resources;

use App\Models\WebhookDelivery;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookDelivery
 */
class WebhookDeliveryResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'event' => $this->whenLoaded('event', fn () => [
                'id' => $this->event->event_id,
                'type' => $this->event->type,
                'payload' => json_decode($this->event->payload),
            ]),
            'endpoint' => $this->whenLoaded('endpoint', fn () => [
                'id' => $this->endpoint->id,
                'url' => $this->endpoint->url,
            ]),
            'status' => $this->status,
            'attempts' => $this->attempts,
            'next_retry_at' => $this->next_attempt_at?->toIso8601ZuluString(),
            'delivered_at' => $this->delivered_at?->toIso8601ZuluString(),
            'attempt_logs' => WebhookDeliveryAttemptResource::collection($this->whenLoaded('attemptLogs')),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

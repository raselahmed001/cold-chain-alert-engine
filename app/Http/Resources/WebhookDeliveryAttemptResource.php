<?php

namespace App\Http\Resources;

use App\Models\WebhookDeliveryAttempt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin WebhookDeliveryAttempt
 */
class WebhookDeliveryAttemptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'delivery_id' => $this->webhook_delivery_id,
            'event_id' => $this->event_id,
            'endpoint' => $this->whenLoaded('endpoint', fn () => [
                'id' => $this->endpoint->id,
                'url' => $this->endpoint->url,
            ]),
            'status' => $this->status,
            'response_code' => $this->response_code,
            'error' => $this->error,
            'attempt' => $this->attempt,
            'duration_ms' => $this->duration_ms,
            'next_retry_at' => $this->next_retry_at?->toIso8601ZuluString(),
            'attempted_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

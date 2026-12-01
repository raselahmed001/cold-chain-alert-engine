<?php

namespace App\Http\Resources;

use App\Models\AlertRule;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin AlertRule
 */
class AlertRuleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->whenLoaded('sensor', fn () => $this->sensor->external_id),
            'operator' => $this->operator,
            'threshold' => $this->threshold,
            'duration_minutes' => $this->duration_minutes,
            'state' => $this->state,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

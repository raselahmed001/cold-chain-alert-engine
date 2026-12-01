<?php

namespace App\Http\Resources;

use App\Models\Alert;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Alert
 */
class AlertResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'state' => $this->state,
            'sensor' => $this->whenLoaded('sensor', fn () => [
                'id' => $this->sensor->id,
                'sensor_id' => $this->sensor->external_id,
                'name' => $this->sensor->name,
                'unit' => $this->sensor->unit,
            ]),
            'rule_id' => $this->alert_rule_id,
            'condition' => [
                'operator' => $this->operator,
                'threshold' => $this->threshold,
                'duration_minutes' => $this->duration_minutes,
            ],
            'started_at' => $this->started_at?->toIso8601ZuluString(),
            'triggered_at' => $this->triggered_at?->toIso8601ZuluString(),
            'triggered_value' => $this->triggered_value,
            'ended_at' => $this->ended_at?->toIso8601ZuluString(),
            'resolved_value' => $this->resolved_value,
        ];
    }
}

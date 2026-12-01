<?php

namespace App\Http\Resources;

use App\Models\Sensor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sensor
 */
class SensorStatusResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'sensor_id' => $this->external_id,
            'name' => $this->name,
            'location' => $this->location,
            'status' => $this->isOnline() ? 'online' : 'offline',
            'offline_since' => $this->offline_since?->toIso8601ZuluString(),
            'latest_reading' => $this->last_reading_at === null ? null : [
                'value' => $this->last_value,
                'unit' => $this->unit,
                'timestamp' => $this->last_reading_at->toIso8601ZuluString(),
            ],
            'open_alerts_count' => $this->whenCounted('open_alerts'),
        ];
    }
}

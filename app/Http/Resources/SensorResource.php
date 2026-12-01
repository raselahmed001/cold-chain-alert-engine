<?php

namespace App\Http\Resources;

use App\Models\Sensor;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Sensor
 */
class SensorResource extends JsonResource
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
            'unit' => $this->unit,
            'offline_after_minutes' => $this->offline_after_minutes,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

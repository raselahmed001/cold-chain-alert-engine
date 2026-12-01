<?php

namespace App\Http\Resources;

use App\Models\Reading;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Reading
 */
class ReadingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'value' => $this->value,
            'timestamp' => $this->recorded_at?->toIso8601ZuluString(),
            'received_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}

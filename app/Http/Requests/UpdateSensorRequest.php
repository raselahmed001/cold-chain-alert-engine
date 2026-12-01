<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateSensorRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // The sensor_id is fixed, because devices are configured with it.
            'sensor_id' => ['prohibited'],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'location' => ['sometimes', 'required', 'string', 'max:255'],
            'unit' => ['sometimes', 'required', 'string', 'max:20'],
            'offline_after_minutes' => ['sometimes', 'required', 'integer', 'min:1', 'max:525600'],
        ];
    }
}

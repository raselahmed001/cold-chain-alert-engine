<?php

namespace App\Http\Requests;

use App\Tenancy\TenantContext;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreSensorRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sensor_id' => [
                'required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:-]+$/',
                Rule::unique('sensors', 'external_id')->where('tenant_id', app(TenantContext::class)->id()),
            ],
            'name' => ['required', 'string', 'max:150'],
            'location' => ['required', 'string', 'max:255'],
            'unit' => ['sometimes', 'required', 'string', 'max:20'],
            'offline_after_minutes' => ['required', 'integer', 'min:1', 'max:525600'],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function attributesForModel(): array
    {
        $data = $this->validated();
        $data['external_id'] = $data['sensor_id'];
        unset($data['sensor_id']);

        return $data;
    }
}

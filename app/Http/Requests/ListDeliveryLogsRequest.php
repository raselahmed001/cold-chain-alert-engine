<?php

namespace App\Http\Requests;

use App\Enums\AttemptStatus;
use Illuminate\Validation\Rule;

class ListDeliveryLogsRequest extends ListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'endpoint_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::enum(AttemptStatus::class)],
        ];
    }
}

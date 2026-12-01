<?php

namespace App\Http\Requests;

use App\Enums\DeliveryStatus;
use Illuminate\Validation\Rule;

class ListDeliveriesRequest extends ListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'endpoint_id' => ['sometimes', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::enum(DeliveryStatus::class)],
        ];
    }
}

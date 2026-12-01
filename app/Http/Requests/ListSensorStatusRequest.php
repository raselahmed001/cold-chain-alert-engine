<?php

namespace App\Http\Requests;

use Illuminate\Validation\Rule;

class ListSensorStatusRequest extends ListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'status' => ['sometimes', Rule::in(['online', 'offline'])],
        ];
    }
}

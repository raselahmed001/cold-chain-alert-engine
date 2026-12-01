<?php

namespace App\Http\Requests;

class ListReadingsRequest extends ListRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'from' => ['sometimes', 'date'],
            'to' => ['sometimes', 'date', ...($this->filled('from') ? ['after_or_equal:from'] : [])],
        ];
    }
}

<?php

namespace App\Http\Requests;

use App\Enums\AlertState;
use Illuminate\Validation\Rule;

class ListAlertsRequest extends ListRequest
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
            'sensor_id' => ['sometimes', 'string', 'max:100'],
            // "ok" is a rule state only; an alert record is alerting or resolved.
            'state' => ['sometimes', Rule::in([AlertState::Alerting->value, AlertState::Resolved->value])],
        ];
    }
}

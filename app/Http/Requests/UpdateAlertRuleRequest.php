<?php

namespace App\Http\Requests;

use App\Enums\RuleOperator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateAlertRuleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'operator' => ['sometimes', 'required', Rule::enum(RuleOperator::class)],
            'threshold' => ['sometimes', 'required', 'numeric', 'between:-1000000,1000000'],
            'duration_minutes' => ['sometimes', 'required', 'integer', 'min:0', 'max:10080'],
        ];
    }
}

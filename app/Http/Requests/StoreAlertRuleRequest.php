<?php

namespace App\Http\Requests;

use App\Enums\RuleOperator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreAlertRuleRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'operator' => ['required', Rule::enum(RuleOperator::class)],
            'threshold' => ['required', 'numeric', 'between:-1000000,1000000'],
            'duration_minutes' => ['required', 'integer', 'min:0', 'max:10080'],
        ];
    }
}

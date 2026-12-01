<?php

namespace App\Http\Requests;

use App\Enums\WebhookEventType;
use App\Rules\SafeWebhookUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateWebhookEndpointRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'url' => ['bail', 'sometimes', 'required', 'string', 'max:2048', new SafeWebhookUrl],
            'secret' => ['sometimes', 'required', 'string', 'min:16', 'max:255'],
            'events' => ['sometimes', 'required', 'array', 'min:1'],
            'events.*' => ['required', 'distinct', Rule::enum(WebhookEventType::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

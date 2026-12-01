<?php

namespace App\Http\Requests;

use App\Enums\WebhookEventType;
use App\Rules\SafeWebhookUrl;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebhookEndpointRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'url' => ['bail', 'required', 'string', 'max:2048', new SafeWebhookUrl],
            // Generated when omitted. Returned only in the creation response.
            'secret' => ['sometimes', 'required', 'string', 'min:16', 'max:255'],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'distinct', Rule::enum(WebhookEventType::class)],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}

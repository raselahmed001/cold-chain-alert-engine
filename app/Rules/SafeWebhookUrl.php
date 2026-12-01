<?php

namespace App\Rules;

use App\Services\Webhooks\UnsafeUrlException;
use App\Services\Webhooks\UrlGuard;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeWebhookUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            app(UrlGuard::class)->inspect((string) $value);
        } catch (UnsafeUrlException $exception) {
            $fail($exception->getMessage());
        }
    }
}

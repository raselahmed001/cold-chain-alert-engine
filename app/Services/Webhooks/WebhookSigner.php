<?php

namespace App\Services\Webhooks;

use SensitiveParameter;

class WebhookSigner
{
    /**
     * HMAC-SHA256 of the raw request body, hex encoded.
     */
    public function sign(string $body, #[SensitiveParameter] string $secret): string
    {
        return hash_hmac('sha256', $body, $secret);
    }
}

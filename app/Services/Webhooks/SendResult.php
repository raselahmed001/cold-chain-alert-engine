<?php

namespace App\Services\Webhooks;

final readonly class SendResult
{
    public function __construct(
        public bool $successful,
        public int $durationMs,
        public ?int $responseCode = null,
        public ?string $error = null,
    ) {}
}

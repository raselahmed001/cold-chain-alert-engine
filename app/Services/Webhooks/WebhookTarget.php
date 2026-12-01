<?php

namespace App\Services\Webhooks;

final readonly class WebhookTarget
{
    /**
     * @param  list<string>  $addresses  Verified IP addresses to connect to.
     */
    public function __construct(
        public string $host,
        public int $port,
        public array $addresses = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function httpOptions(): array
    {
        // A proxy would resolve the host itself and bypass the pinned address.
        $options = ['proxy' => ''];

        if ($this->addresses !== []) {
            $options['curl'] = [
                CURLOPT_RESOLVE => ["{$this->host}:{$this->port}:".implode(',', $this->addresses)],
            ];
        }

        return $options;
    }
}

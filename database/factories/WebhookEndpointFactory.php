<?php

namespace Database\Factories;

use App\Enums\WebhookEventType;
use App\Models\WebhookEndpoint;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WebhookEndpoint>
 */
class WebhookEndpointFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'url' => 'https://hooks.example.com/cold-chain',
            'secret' => 'whsec_test_secret_value_1234567890',
            'events' => array_column(WebhookEventType::cases(), 'value'),
        ];
    }
}

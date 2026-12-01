<?php

namespace Database\Factories;

use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'slug' => fake()->unique()->slug(2),
            'api_key_hash' => hash('sha256', Str::random(48)),
            'api_key_last_four' => 'test',
        ];
    }

    public function withApiKey(string $key): static
    {
        return $this->state(['api_key_hash' => hash('sha256', $key), 'api_key_last_four' => substr($key, -4)]);
    }
}

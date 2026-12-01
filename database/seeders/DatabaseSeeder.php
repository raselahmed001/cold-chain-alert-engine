<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\WebhookEventType;
use App\Models\Sensor;
use App\Models\Tenant;
use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Services\Tenancy\SensorApiKey;
use App\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use LogicException;

/**
 * Two demo companies for local development. The credentials are public, so this
 * seeder refuses to run in production.
 */
class DatabaseSeeder extends Seeder
{
    public function run(TenantContext $context, SensorApiKey $apiKeys): void
    {
        if (app()->isProduction()) {
            throw new LogicException('Demo data must never be seeded in production.');
        }

        foreach (['acme' => 'Acme Pharmacy', 'globex' => 'Globex Foods'] as $slug => $name) {
            $tenant = new Tenant(['name' => $name, 'slug' => $slug]);
            $apiKey = "cck_demo_{$slug}_sensor_key_for_local_use_only";
            $apiKeys->assign($tenant, $apiKey);
            $tenant->save();

            foreach ([UserRole::Owner, UserRole::Staff] as $role) {
                $user = new User([
                    'name' => "{$name} {$role->name}",
                    'email' => "{$role->value}@{$slug}.test",
                    'password' => 'Password123!',
                    'role' => $role,
                ]);
                $user->tenant()->associate($tenant);
                $user->save();
            }

            $context->run($tenant->id, fn () => $this->seedMonitoring($slug));

            $this->command?->info("{$name}: tenant id {$tenant->id}, company \"{$slug}\", sensor key {$apiKey}");
        }
    }

    private function seedMonitoring(string $slug): void
    {
        foreach (['fridge-01' => 'Vaccine fridge', 'freezer-01' => 'Plasma freezer'] as $externalId => $name) {
            $sensor = Sensor::create([
                'external_id' => $externalId,
                'name' => $name,
                'location' => 'Storage room A',
                'offline_after_minutes' => 15,
            ]);

            $sensor->alertRules()->create([
                'operator' => '>',
                'threshold' => $externalId === 'fridge-01' ? 8 : -15,
                'duration_minutes' => $externalId === 'fridge-01' ? 10 : 0,
            ]);
        }

        // The mock receiver started with "npm run receiver".
        WebhookEndpoint::create([
            'url' => config('coldchain.demo_webhook_url')."/{$slug}",
            'secret' => 'whsec_demo_secret_for_local_use_only',
            'events' => array_column(WebhookEventType::cases(), 'value'),
        ]);
    }
}

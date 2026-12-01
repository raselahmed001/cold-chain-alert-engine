<?php

namespace App\Services\Tenancy;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SensitiveParameter;

class TenantRegistrar
{
    public function __construct(private readonly SensorApiKey $apiKeys) {}

    /**
     * Creates a company with its first owner.
     *
     * @param  array{name: string, email: string, password: string}  $owner
     * @return array{tenant: Tenant, owner: User, apiKey: string}
     */
    public function register(string $companyName, #[SensitiveParameter] array $owner): array
    {
        return DB::transaction(function () use ($companyName, $owner): array {
            $apiKey = $this->apiKeys->generate();

            $tenant = new Tenant([
                'name' => $companyName,
                // The random suffix avoids revealing which companies already exist.
                'slug' => (Str::slug(Str::limit($companyName, 40, '')) ?: 'company').'-'.Str::lower(Str::random(6)),
            ]);
            $this->apiKeys->assign($tenant, $apiKey);
            $tenant->save();

            $user = new User([...$owner, 'role' => UserRole::Owner]);
            $user->tenant()->associate($tenant);
            $user->save();

            return ['tenant' => $tenant, 'owner' => $user, 'apiKey' => $apiKey];
        });
    }
}

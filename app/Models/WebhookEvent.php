<?php

namespace App\Models;

use App\Enums\WebhookEventType;
use App\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['event_id', 'type', 'dedupe_key', 'payload'])]
class WebhookEvent extends Model
{
    use BelongsToTenant;

    /**
     * @return HasMany<WebhookDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(WebhookDelivery::class);
    }

    protected function casts(): array
    {
        return [
            'type' => WebhookEventType::class,
        ];
    }
}

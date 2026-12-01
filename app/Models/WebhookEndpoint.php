<?php

namespace App\Models;

use App\Tenancy\BelongsToTenant;
use Database\Factories\WebhookEndpointFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Fillable(['url', 'secret', 'events', 'is_active'])]
#[Hidden(['secret'])]
class WebhookEndpoint extends Model
{
    /** @use HasFactory<WebhookEndpointFactory> */
    use BelongsToTenant, HasFactory, SoftDeletes;

    protected $attributes = [
        'is_active' => true,
        'consecutive_failures' => 0,
        'deleted_at' => null,
    ];

    public function canReceive(): bool
    {
        return $this->is_active && ! $this->trashed();
    }

    protected function casts(): array
    {
        return [
            'secret' => 'encrypted',
            'events' => 'array',
            'is_active' => 'boolean',
            'consecutive_failures' => 'integer',
        ];
    }
}

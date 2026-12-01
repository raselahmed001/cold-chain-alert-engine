<?php

namespace App\Console\Commands;

use App\Enums\DeliveryStatus;
use App\Models\WebhookDelivery;
use App\Services\Webhooks\DeliveryDispatcher;
use App\Tenancy\TenantContext;
use App\Tenancy\TenantScope;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

/**
 * Safety net of the outbox: recovers deliveries whose job was lost (crash after
 * commit, Redis data loss) or whose worker died while sending.
 */
#[Signature('webhooks:dispatch-due')]
#[Description('Re-queue webhook deliveries that are overdue or abandoned')]
class DispatchDueWebhooks extends Command
{
    public function handle(TenantContext $tenant, DeliveryDispatcher $dispatcher): int
    {
        $overdue = now()->subSeconds(config('coldchain.webhooks.redispatch_after_seconds'));
        $count = 0;

        $stuck = fn (Builder $query) => $query->where(function (Builder $either) use ($overdue): void {
            $either->where(fn (Builder $pending) => $pending
                ->where('status', DeliveryStatus::Pending)
                ->where('next_attempt_at', '<', $overdue))
                ->orWhere(fn (Builder $abandoned) => $abandoned
                    ->where('status', DeliveryStatus::Sending)
                    ->where('locked_until', '<', now()));
        });

        // Deliberately cross-tenant; each row is processed in its own tenant context.
        WebhookDelivery::query()
            ->withoutGlobalScope(TenantScope::class)
            ->select(['id', 'tenant_id'])
            ->tap($stuck)
            ->chunkById(200, function ($rows) use ($tenant, $dispatcher, $stuck, &$count): void {
                foreach ($rows as $row) {
                    $tenant->run($row->tenant_id, function () use ($row, $dispatcher, $stuck, &$count): void {
                        // Conditional update: a worker may have finished it in the meantime.
                        $released = WebhookDelivery::query()->whereKey($row->id)->tap($stuck)->update([
                            'status' => DeliveryStatus::Pending,
                            'next_attempt_at' => now(),
                            'locked_until' => null,
                        ]);

                        if ($released === 0) {
                            return;
                        }

                        $delivery = WebhookDelivery::query()->with('endpoint')->findOrFail($row->id);

                        $dispatcher->dispatch($delivery, $delivery->endpoint);
                        $count++;
                    });
                }
            });

        $this->info("Re-queued {$count} delivery(ies).");

        return self::SUCCESS;
    }
}

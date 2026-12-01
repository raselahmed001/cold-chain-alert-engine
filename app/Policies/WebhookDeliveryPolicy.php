<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WebhookDelivery;
use Illuminate\Auth\Access\Response;

class WebhookDeliveryPolicy extends TenantResourcePolicy
{
    use AllowsStaffToView;

    public function resend(User $user, WebhookDelivery $delivery): Response
    {
        return $this->ownTenant($user, $delivery, $user->isOwner());
    }
}

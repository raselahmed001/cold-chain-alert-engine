<?php

namespace App\Policies;

class WebhookDeliveryAttemptPolicy extends TenantResourcePolicy
{
    use AllowsStaffToView;
}

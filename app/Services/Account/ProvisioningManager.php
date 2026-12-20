<?php

namespace App\Services\Account;

use App\Enums\ProvisioningStatus;
use App\Jobs\ProvisionWhmcsCustomer;
use App\Models\User;

class ProvisioningManager
{
    public function queueIfReady(User $user): bool
    {
        if (! $user->hasVerifiedEmail()
            || ! $user->hasCompletedAccountDetails()
            || $user->isProvisioned()
            || $user->whmcs_customer_id !== null) {
            return false;
        }

        $user->forceFill(['whmcs_provisioning_status' => ProvisioningStatus::Queued])->save();

        ProvisionWhmcsCustomer::dispatch($user->id);

        return true;
    }

    public function retry(User $user): bool
    {
        if ($user->whmcs_customer_id !== null || ! $user->hasCompletedAccountDetails()) {
            return false;
        }

        return $this->queueIfReady($user);
    }
}

<?php

namespace App\Jobs;

use App\Enums\ProvisioningStatus;
use App\Integrations\WHMCS\CustomerProvisioner;
use App\Models\User;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use RuntimeException;

class ProvisionWhmcsCustomer implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public int $timeout = 60;

    public int $uniqueFor = 600;

    public function __construct(public int $userId)
    {
        //
    }

    public function uniqueId(): string
    {
        return 'whmcs-provision:'.$this->userId;
    }

    /**
     * @return array<int, int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function handle(CustomerProvisioner $provisioner, ?PortalNotifier $notifier = null): void
    {
        $notifier ??= app(PortalNotifier::class);
        $user = User::query()->find($this->userId);

        if ($user === null || $user->whmcs_customer_id !== null) {
            return;
        }

        if (! $user->hasCompletedAccountDetails()) {
            $user->forceFill(['whmcs_provisioning_status' => ProvisioningStatus::PendingDetails])->save();

            return;
        }

        $user->forceFill(['whmcs_provisioning_status' => ProvisioningStatus::Provisioning])->save();

        try {
            $customerId = $provisioner->provision($user);
        } catch (\Throwable $exception) {
            $user->forceFill(['whmcs_provisioning_status' => ProvisioningStatus::Failed])->save();
            $notifier->send(
                $user,
                'account.provisioning_failed',
                'Action needed for your portal',
                'We could not finish activating your portal. Please try again from the loading screen or contact support.',
            );

            throw new RuntimeException('WHMCS customer provisioning failed.', previous: $exception);
        }

        $user->forceFill([
            'whmcs_customer_id' => $customerId,
            'whmcs_contact_email' => $user->email,
            'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
            'whmcs_provisioned_at' => now(),
        ])->save();

        $notifier->send(
            $user,
            'account.provisioned',
            'Your portal is ready',
            'Your customer account is ready. You can now view your services, domains, invoices and support requests from your dashboard.',
        );
    }
}

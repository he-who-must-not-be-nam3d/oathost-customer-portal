<?php

namespace App\Services\WHMCS;

use App\Integrations\WHMCS\DTOs\CustomerContact;
use App\Models\User;
use App\Services\Notifications\PortalNotifier;
use RuntimeException;

class WhmcsContactSyncService
{
    public function __construct(private PortalNotifier $notifier) {}

    public function sync(User $user, CustomerContact $contact, string $sourceKey): void
    {
        if (! $user->isProvisioned() || $user->whmcs_customer_id !== $contact->clientId) {
            throw new RuntimeException('WHMCS customer contact does not match the portal account mapping.');
        }

        $previousWhmcsEmail = (string) ($user->whmcs_contact_email ?: $user->email);
        $externalEmailChanged = strcasecmp($previousWhmcsEmail, $contact->email) !== 0;
        $portalEmailMismatch = strcasecmp($user->email, $contact->email) !== 0;
        $changeWasRequestedInPortal = is_string($user->pending_email)
            && strcasecmp($user->pending_email, $contact->email) === 0;

        if ($externalEmailChanged && $portalEmailMismatch && ! $changeWasRequestedInPortal) {
            $this->notifier->send(
                $user,
                'security.whmcs_email_changed:'.$sourceKey,
                'WHMCS contact email changed',
                'Your WHMCS contact email changed. Verify the new address in account settings to update your portal sign-in email.',
            );
        }

        $user->forceFill([
            ...$contact->localAttributes,
            'whmcs_contact_email' => $contact->email,
        ])->save();
    }
}

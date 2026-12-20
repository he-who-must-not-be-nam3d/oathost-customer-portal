<?php

namespace App\Enums;

enum ProvisioningStatus: string
{
    case PendingDetails = 'pending_details';
    case Queued = 'queued';
    case Provisioning = 'provisioning';
    case Provisioned = 'provisioned';
    case Failed = 'failed';

    public function canRetry(): bool
    {
        return $this === self::Failed;
    }
}

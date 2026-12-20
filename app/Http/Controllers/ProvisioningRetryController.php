<?php

namespace App\Http\Controllers;

use App\Enums\ProvisioningStatus;
use App\Services\Account\ProvisioningManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProvisioningRetryController extends Controller
{
    public function __invoke(Request $request, ProvisioningManager $provisioning): RedirectResponse
    {
        $user = $request->user();

        if ($user->isProvisioned()) {
            return redirect()->route('dashboard');
        }

        if ($user->whmcs_provisioning_status === ProvisioningStatus::Failed) {
            $provisioning->retry($user);
        }

        return redirect()->route($user->setupDestinationRouteName());
    }
}

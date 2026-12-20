<?php

namespace App\Http\Controllers;

use App\Enums\ProvisioningStatus;
use App\Http\Requests\Auth\AccountDetailsRequest;
use App\Services\Account\ProvisioningManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountDetailsController extends Controller
{
    public function edit(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isProvisioned()) {
            return redirect()->route('account.show');
        }

        if ($user->hasCompletedAccountDetails()
            && $user->whmcs_provisioning_status !== ProvisioningStatus::Failed) {
            return redirect()->route('account.setup');
        }

        return view('account.details', [
            'user' => $user,
        ]);
    }

    public function update(AccountDetailsRequest $request, ProvisioningManager $provisioning): RedirectResponse
    {
        $user = $request->user();

        if ($user->isProvisioned()) {
            return redirect()->route('account.show');
        }

        $user->forceFill($request->validated())->save();

        $provisioning->queueIfReady($user);

        return redirect()->route('account.setup');
    }
}

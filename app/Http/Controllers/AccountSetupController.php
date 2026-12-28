<?php

namespace App\Http\Controllers;

use App\Enums\ProvisioningStatus;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class AccountSetupController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isProvisioned()) {
            $destination = $request->session()->pull('portal.checkout.continue', false)
                ? route('checkout.show')
                : route('dashboard');

            return redirect()->to($destination);
        }

        if (! $user->hasCompletedAccountDetails()) {
            return redirect()->route('account.details.edit');
        }

        return view('account.setup', [
            'user' => $user,
            'failed' => $user->whmcs_provisioning_status === ProvisioningStatus::Failed,
        ]);
    }

    public function status(Request $request): JsonResponse
    {
        $user = $request->user();

        return response()->json([
            'provisioned' => $user->isProvisioned(),
            'failed' => $user->whmcs_provisioning_status === ProvisioningStatus::Failed,
        ]);
    }
}

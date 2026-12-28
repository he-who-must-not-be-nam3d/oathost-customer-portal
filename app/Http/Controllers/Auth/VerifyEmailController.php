<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Account\ProvisioningManager;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class VerifyEmailController extends Controller
{
    public function __invoke(
        Request $request,
        int $id,
        string $hash,
        ProvisioningManager $provisioning,
        PortalNotifier $notifications,
    ): RedirectResponse {
        $user = User::query()->find($id);

        if ($user === null || $request->user() === null || ! $request->user()->is($user)) {
            abort(403);
        }

        if (! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            event(new Verified($user));
            $notifications->send(
                $user,
                'account.verified',
                'Email address verified',
                'Your email address has been verified.',
            );
            $provisioning->queueIfReady($user);
        }

        if ($user->isProvisioned()) {
            $destination = $request->session()->pull('portal.checkout.continue', false)
                ? route('checkout.show')
                : route('dashboard');

            return redirect()->to($destination);
        }

        return redirect()->route($user->setupDestinationRouteName());
    }
}

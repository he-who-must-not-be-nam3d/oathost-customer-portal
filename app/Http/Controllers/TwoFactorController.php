<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\ConfirmTwoFactorRequest;
use App\Models\UserSession;
use App\Services\Notifications\PortalNotifier;
use App\Services\Security\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class TwoFactorController extends Controller
{
    public function enable(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return redirect()->route('account.security');
        }

        $user->forceFill([
            'two_factor_secret' => app(TwoFactorService::class)->generateSecret(),
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        return redirect()->route('account.security');
    }

    public function confirm(ConfirmTwoFactorRequest $request, TwoFactorService $twoFactor, PortalNotifier $notifier): RedirectResponse
    {
        $user = $request->user();

        if (blank($user->two_factor_secret) || $user->hasTwoFactorEnabled()) {
            return redirect()->route('account.security');
        }

        if (! $twoFactor->verifyCode((string) $user->two_factor_secret, $request->validated('code'))) {
            throw ValidationException::withMessages([
                'code' => 'The provided authentication code was invalid.',
            ]);
        }

        $plainCodes = $twoFactor->generatePlainRecoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($plainCodes),
        ])->save();

        $notifier->send(
            $user,
            'security.two_factor_enabled:'.Str::uuid(),
            'Two-factor authentication enabled',
            'Two-factor authentication was enabled for your portal account.',
        );

        return redirect()->route('account.security')
            ->with('status', 'Two-factor authentication has been enabled.')
            ->with('recovery_codes', $plainCodes);
    }

    public function disable(Request $request, PortalNotifier $notifier): RedirectResponse
    {
        $user = $request->user();

        $this->validateCurrentPassword($request);

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        if ($request->hasSession()) {
            $currentHash = UserSession::hashSessionId($request->session()->getId());
            $user->sessions()
                ->where('session_hash', '!=', $currentHash)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        $notifier->send(
            $user,
            'security.two_factor_disabled:'.Str::uuid(),
            'Two-factor authentication disabled',
            'Two-factor authentication was disabled for your portal account.',
        );

        return redirect()->route('account.security')
            ->with('status', 'Two-factor authentication has been disabled.');
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorService $twoFactor, PortalNotifier $notifier): RedirectResponse
    {
        $user = $request->user();
        $this->validateCurrentPassword($request);

        if (! $user->hasTwoFactorEnabled()) {
            return redirect()->route('account.security');
        }

        $plainCodes = $twoFactor->generatePlainRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => $twoFactor->hashRecoveryCodes($plainCodes),
        ])->save();

        $notifier->send(
            $user,
            'security.recovery_codes_regenerated:'.Str::uuid(),
            'Recovery codes regenerated',
            'New recovery codes were generated for your portal account. Previous codes can no longer be used.',
        );

        return redirect()->route('account.security')
            ->with('status', 'New recovery codes have been generated.')
            ->with('recovery_codes', $plainCodes);
    }

    private function validateCurrentPassword(Request $request): void
    {
        if ($request->user()->password === null) {
            return;
        }

        $request->validate([
            'current_password' => ['required', 'current_password'],
        ]);
    }
}

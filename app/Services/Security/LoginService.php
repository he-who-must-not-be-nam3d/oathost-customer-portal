<?php

namespace App\Services\Security;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginService
{
    public function login(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put([
                'auth.two_factor_user_id' => $user->id,
                'auth.two_factor_remember' => $remember,
            ]);
            $request->session()->regenerate();

            return redirect()->route('two-factor.challenge');
        }

        return $this->completeLogin($request, $user, $remember);
    }

    public function completeLogin(Request $request, User $user, bool $remember = false): RedirectResponse
    {
        Auth::login($user, $remember);
        $request->session()->regenerate();

        if (! $user->hasVerifiedEmail()) {
            return redirect()->route('verification.notice');
        }

        if (! $user->isProvisioned()) {
            return redirect()->route($user->setupDestinationRouteName());
        }

        if ($request->session()->pull('portal.checkout.continue', false)) {
            return redirect()->route('checkout.show');
        }

        return redirect()->intended(route('dashboard'));
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\LoginService;
use App\Services\Security\TwoFactorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TwoFactorChallengeController extends Controller
{
    public function create(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('auth.two_factor_user_id')) {
            return redirect()->route('login');
        }

        return view('auth.two-factor-challenge');
    }

    public function store(Request $request, TwoFactorService $twoFactor, LoginService $loginService): RedirectResponse
    {
        $user = User::query()->find($request->session()->get('auth.two_factor_user_id'));

        if ($user === null || ! $user->isActive() || ! $user->hasTwoFactorEnabled()) {
            $request->session()->forget(['auth.two_factor_user_id', 'auth.two_factor_remember']);

            return redirect()->route('login')->withErrors([
                'email' => 'Your sign-in session has expired. Please sign in again.',
            ]);
        }

        $request->validate([
            'code' => ['nullable', 'string', 'max:10'],
            'recovery_code' => ['nullable', 'string', 'max:64'],
        ]);

        $code = (string) $request->input('code', '');
        $recoveryCode = (string) $request->input('recovery_code', '');
        $valid = false;

        if ($code !== '') {
            $valid = $twoFactor->verifyCode((string) $user->two_factor_secret, $code);
        } elseif ($recoveryCode !== '') {
            $valid = $twoFactor->consumeRecoveryCode($user, $recoveryCode);
        }

        if (! $valid) {
            throw ValidationException::withMessages([
                'code' => 'The provided two factor authentication code was invalid.',
            ]);
        }

        $remember = (bool) $request->session()->pull('auth.two_factor_remember', false);
        $request->session()->forget('auth.two_factor_user_id');

        return $loginService->completeLogin($request, $user, $remember);
    }
}

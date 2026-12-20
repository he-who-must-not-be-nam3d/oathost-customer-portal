<?php

namespace App\Http\Controllers;

use App\Models\UserSession;
use App\Services\Security\TwoFactorService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function show(Request $request, TwoFactorService $twoFactor): View
    {
        $user = $request->user();
        $activeSessions = $user->sessions()
            ->whereNull('revoked_at')
            ->orderByDesc('last_activity_at')
            ->get();

        $twoFactorQrCode = null;

        if (filled($user->two_factor_secret) && ! $user->hasTwoFactorEnabled()) {
            $twoFactorQrCode = $twoFactor->qrCodeDataUri($user, (string) $user->two_factor_secret);
        }

        return view('account.security', [
            'user' => $user,
            'activeSessions' => $activeSessions,
            'twoFactorQrCode' => $twoFactorQrCode,
            'recoveryCodesRemaining' => $twoFactor->recoveryCodesRemaining($user),
            'currentSessionHash' => $request->hasSession() ? UserSession::hashSessionId($request->session()->getId()) : null,
        ]);
    }
}

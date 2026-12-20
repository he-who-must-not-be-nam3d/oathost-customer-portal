<?php

namespace App\Http\Controllers;

use App\Http\Requests\Auth\UpdatePasswordRequest;
use App\Models\UserSession;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Str;

class PasswordController extends Controller
{
    public function update(UpdatePasswordRequest $request, PortalNotifier $notifier): RedirectResponse
    {
        $user = $request->user();
        $user->forceFill(['password' => $request->validated('password')])->save();

        if ($request->hasSession()) {
            $currentHash = UserSession::hashSessionId($request->session()->getId());
            $user->sessions()
                ->where('session_hash', '!=', $currentHash)
                ->whereNull('revoked_at')
                ->update(['revoked_at' => now()]);
        }

        $notifier->send(
            $user,
            'security.password_changed:'.Str::uuid(),
            'Password changed',
            'Your portal password was changed. If you did not make this change, review your security settings.',
        );

        return redirect()->route('account.security')->with('status', 'Your password has been updated.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\UserSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class SessionController extends Controller
{
    public function destroyOthers(Request $request): RedirectResponse
    {
        $user = $request->user();
        $currentHash = $request->hasSession() ? UserSession::hashSessionId($request->session()->getId()) : null;

        $user->sessions()
            ->whereNull('revoked_at')
            ->when($currentHash !== null, fn ($query) => $query->where('session_hash', '!=', $currentHash))
            ->update(['revoked_at' => now()]);

        return redirect()->route('account.security')->with('status', 'Other sessions have been signed out.');
    }

    public function destroy(Request $request, UserSession $userSession): RedirectResponse
    {
        abort_unless($userSession->user_id === $request->user()->id, 404);

        if ($request->hasSession() && $userSession->isCurrent($request->session()->getId())) {
            return redirect()->route('account.security')->withErrors([
                'session' => 'Use sign out to end your current session.',
            ]);
        }

        if (! $userSession->isRevoked()) {
            $userSession->forceFill(['revoked_at' => now()])->save();
        }

        return redirect()->route('account.security')->with('status', 'The session has been signed out.');
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\UserSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class TrackUserSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user === null || ! $request->hasSession()) {
            return $next($request);
        }

        $sessionId = $request->session()->getId();
        $sessionHash = UserSession::hashSessionId($sessionId);
        $userSession = UserSession::query()->where('session_hash', $sessionHash)->first();

        if ($userSession !== null) {
            if ($userSession->user_id !== $user->id || $userSession->isRevoked()) {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Unauthenticated.'], 401);
                }

                return redirect()->route('login')
                    ->withErrors(['email' => 'Your session has ended. Please sign in again.']);
            }

            $userSession->forceFill([
                'last_activity_at' => now(),
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 2000),
            ])->save();
        } else {
            $user->sessions()->create([
                'session_hash' => $sessionHash,
                'ip_address' => $request->ip(),
                'user_agent' => mb_substr((string) $request->userAgent(), 0, 2000),
                'last_activity_at' => now(),
            ]);
        }

        return $next($request);
    }
}

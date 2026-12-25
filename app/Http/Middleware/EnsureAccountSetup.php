<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureAccountSetup
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->hasVerifiedEmail() || $user->isProvisioned()) {
            return $next($request);
        }

        $allowedRoutes = [
            'account.details.edit',
            'account.details.update',
            'account.setup',
            'account.setup.status',
            'account.provisioning.retry',
            'logout',
        ];

        if (in_array($request->route()?->getName(), $allowedRoutes, true)) {
            return $next($request);
        }

        if (! $user->hasCompletedAccountDetails()) {
            return redirect()->route('account.details.edit');
        }

        return redirect()->route('account.setup');
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\ForgotPasswordRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(ForgotPasswordRequest $request): RedirectResponse
    {
        $email = $request->validated('email');
        $user = User::query()->where('email', $email)->first();

        if (! $user?->hasPendingWhmcsPortalInvitation()) {
            Password::sendResetLink(['email' => $email]);
        }

        return back()->with('status', 'If an account exists for that email address, check your inbox for the next step. If you received a portal invitation, use that invitation link to set your first password.');
    }
}

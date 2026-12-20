<?php

namespace App\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AccountController extends Controller
{
    public function show(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        $user->loadCount([
            'sessions' => fn ($query) => $query->whereNull('revoked_at'),
        ]);

        return view('account.show', [
            'user' => $user,
            'activeSessionCount' => $user->sessions_count,
        ]);
    }
}

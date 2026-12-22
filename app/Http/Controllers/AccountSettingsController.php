<?php

namespace App\Http\Controllers;

use App\Integrations\WHMCS\WhmcsApiContract;
use App\Integrations\WHMCS\WhmcsUrlBuilder;
use App\Mail\VerifyPortalEmailChange;
use App\Models\User;
use App\Models\UserSession;
use App\Services\Notifications\PortalNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class AccountSettingsController extends Controller
{
    private const TIMEZONES = [
        'UTC',
        'Africa/Nairobi',
        'America/Los_Angeles',
        'America/New_York',
        'Asia/Kuala_Lumpur',
        'Asia/Singapore',
        'Australia/Sydney',
        'Europe/London',
        'Europe/Paris',
    ];

    public function show(Request $request): View
    {
        return view('account.profile', [
            'user' => $request->user(),
            'preferences' => $request->user()->portalPreferences(),
            'clientAreaUrl' => app(WhmcsUrlBuilder::class)->clientArea(),
            'timezones' => self::TIMEZONES,
        ]);
    }

    public function updateProfile(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'timezone' => ['required', Rule::in(self::TIMEZONES)],
            'date_format' => ['required', Rule::in(['M j, Y', 'd M Y', 'Y-m-d'])],
            'time_format' => ['required', Rule::in(['12h', '24h'])],
        ]);

        $user = $request->user();
        $user->forceFill([
            'name' => trim($validated['name']),
            'preferences' => [
                'timezone' => $validated['timezone'],
                'date_format' => $validated['date_format'],
                'time_format' => $validated['time_format'],
            ],
        ])->save();

        return redirect()->route('account.profile')->with('status', 'Portal profile and display preferences saved.');
    }

    public function updateContact(Request $request, WhmcsApiContract $api, PortalNotifier $notifier): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user->isProvisioned() && $user->whmcs_customer_id > 0, 404);

        $request->merge([
            'country' => strtoupper(trim((string) $request->input('country'))),
            'companyname' => $request->filled('companyname') ? trim((string) $request->input('companyname')) : '',
            'address2' => $request->filled('address2') ? trim((string) $request->input('address2')) : '',
        ]);
        $rules = [
            'firstname' => ['required', 'string', 'max:100'],
            'lastname' => ['required', 'string', 'max:100'],
            'companyname' => ['nullable', 'string', 'max:191'],
            'address1' => ['required', 'string', 'max:191'],
            'address2' => ['nullable', 'string', 'max:191'],
            'city' => ['required', 'string', 'max:100'],
            'state' => ['required', 'string', 'max:100'],
            'postcode' => ['required', 'string', 'max:32'],
            'country' => ['required', 'string', 'size:2', 'alpha'],
            'phonenumber' => ['required', 'string', 'max:40'],
        ];

        if ($user->password !== null) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $request->validate($rules);
        $contact = collect($validated)->except('current_password')->all();

        try {
            $response = $api->callOrFail('UpdateClient', [
                'clientid' => $user->whmcs_customer_id,
                ...$contact,
            ]);

            $responseClientId = $response['clientid'] ?? $response['userid'] ?? null;

            if (is_numeric($responseClientId) && (int) $responseClientId !== $user->whmcs_customer_id) {
                throw new \RuntimeException('WHMCS updated a different customer record.');
            }
        } catch (Throwable $exception) {
            Log::warning('WHMCS customer contact details could not be updated.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return back()->withInput()->withErrors([
                'contact' => 'WHMCS could not update your contact details. Please try again or contact support.',
            ]);
        }

        $user->forceFill($contact)->save();
        $notifier->send($user, 'account.contact_updated:'.Str::uuid(), 'Contact details updated', 'Your contact details were updated in your WHMCS account.');

        return redirect()->route('account.profile')->with('status', 'Your WHMCS contact details have been updated.');
    }

    public function requestEmailChange(Request $request): RedirectResponse
    {
        $user = $request->user();
        $request->merge(['new_email' => strtolower(trim((string) $request->input('new_email')))]);
        $rules = [
            'new_email' => [
                'required',
                'email',
                'max:254',
                Rule::notIn([strtolower((string) $user->email)]),
                Rule::unique('users', 'email'),
                Rule::unique('users', 'pending_email')->ignore($user),
            ],
        ];

        if ($user->password !== null) {
            $rules['current_password'] = ['required', 'current_password'];
        }

        $validated = $request->validate($rules);
        $pendingEmail = $validated['new_email'];
        $user->forceFill(['pending_email' => $pendingEmail])->save();
        $verificationUrl = URL::temporarySignedRoute(
            'account.email.verify',
            now()->addHour(),
            ['user' => $user->getKey(), 'hash' => sha1($pendingEmail)],
        );

        try {
            Mail::to($pendingEmail)->send(new VerifyPortalEmailChange($user->name, $verificationUrl));
        } catch (Throwable $exception) {
            Log::warning('Portal email verification message could not be sent.', [
                'user_id' => $user->getKey(),
                'exception' => $exception::class,
            ]);

            return back()->withErrors([
                'new_email' => 'We could not send the verification email. Check your address or try again later.',
            ]);
        }

        return redirect()->route('account.profile')->with('status', 'Check the new email address to verify and complete this change.');
    }

    public function verifyEmailChange(
        Request $request,
        int $user,
        string $hash,
        WhmcsApiContract $api,
        PortalNotifier $notifier,
    ): RedirectResponse {
        $account = User::query()->findOrFail($user);
        $pendingEmail = (string) $account->pending_email;

        abort_if($pendingEmail === '' || ! hash_equals(sha1($pendingEmail), $hash), 403);
        abort_if(
            User::query()->whereRaw('LOWER(email) = ?', [strtolower($pendingEmail)])
                ->where('id', '!=', $account->getKey())
                ->exists(),
            409,
        );

        if ($account->isProvisioned()) {
            try {
                $response = $api->callOrFail('UpdateClient', [
                    'clientid' => $account->whmcs_customer_id,
                    'email' => $pendingEmail,
                ]);

                $responseClientId = $response['clientid'] ?? $response['userid'] ?? null;

                if (is_numeric($responseClientId) && (int) $responseClientId !== $account->whmcs_customer_id) {
                    throw new \RuntimeException('WHMCS updated a different customer record.');
                }
            } catch (Throwable $exception) {
                Log::warning('Verified portal email could not be synced to WHMCS.', [
                    'user_id' => $account->getKey(),
                    'exception' => $exception::class,
                ]);

                return redirect()->route('account.profile')->withErrors([
                    'new_email' => 'WHMCS could not update the customer email. Your current sign-in email is unchanged; contact support for help.',
                ]);
            }
        }

        $oldEmail = $account->email;
        $account->forceFill([
            'email' => $pendingEmail,
            'whmcs_contact_email' => $account->isProvisioned() ? $pendingEmail : $account->whmcs_contact_email,
            'pending_email' => null,
            'email_verified_at' => now(),
        ])->save();

        $currentSessionHash = Auth::id() === $account->getKey() && $request->hasSession()
            ? UserSession::hashSessionId($request->session()->getId())
            : null;
        $account->sessions()
            ->whereNull('revoked_at')
            ->when($currentSessionHash !== null, fn ($query) => $query->where('session_hash', '!=', $currentSessionHash))
            ->update(['revoked_at' => now()]);

        $notifier->send($account, 'security.email_changed:'.Str::uuid(), 'Sign-in email changed', 'The verified email address for your portal account changed from '.$oldEmail.'.');

        if (Auth::id() === $account->getKey()) {
            Auth::setUser($account->fresh());

            return redirect()->route('account.profile')->with('status', 'Your email address has been verified and updated.');
        }

        return redirect()->route('login')->with('status', 'Your email address has been verified and updated. Sign in with the new address.');
    }

    public function cancelEmailChange(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user->password !== null) {
            $request->validate(['current_password' => ['required', 'current_password']]);
        }

        $user->forceFill(['pending_email' => null])->save();

        return redirect()->route('account.profile')->with('status', 'The pending email change was cancelled.');
    }
}

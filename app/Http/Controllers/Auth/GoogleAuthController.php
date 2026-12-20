<?php

namespace App\Http\Controllers\Auth;

use App\Enums\AccountStatus;
use App\Enums\ProvisioningStatus;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Security\LoginService;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Throwable;

class GoogleAuthController extends Controller
{
    public function redirect(Request $request): RedirectResponse
    {
        if (blank(config('services.google.client_id')) || blank(config('services.google.client_secret'))) {
            return redirect()->route('login')->withErrors([
                'email' => 'Google sign-in is not configured yet.',
            ]);
        }

        return Socialite::driver('google')
            ->scopes(['openid', 'profile', 'email'])
            ->redirect();
    }

    public function callback(Request $request, LoginService $loginService): RedirectResponse
    {
        try {
            /** @var SocialiteUser $googleUser */
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $exception) {
            Log::warning('Google sign-in failed.', ['exception' => $exception::class]);

            return redirect()->route('login')->withErrors([
                'email' => 'Google sign-in could not be completed. Please try again.',
            ]);
        }

        $googleId = (string) $googleUser->getId();
        $email = Str::lower(trim((string) $googleUser->getEmail()));
        $raw = $googleUser->getRaw();
        $emailVerified = filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($googleId === '' || ! filter_var($email, FILTER_VALIDATE_EMAIL) || ! $emailVerified) {
            return redirect()->route('login')->withErrors([
                'email' => 'Google did not return a verified email address.',
            ]);
        }

        $user = User::query()->where('google_id', $googleId)->first();

        if ($user === null) {
            $user = User::query()->where('email', $email)->first();

            if ($user !== null && $user->google_id !== null && $user->google_id !== $googleId) {
                return redirect()->route('login')->withErrors([
                    'email' => 'This email address is already linked to a different Google account.',
                ]);
            }

            if ($user === null) {
                [$firstname, $lastname] = $this->splitName((string) $googleUser->getName(), $email);

                $user = User::create([
                    'name' => trim($firstname.' '.$lastname),
                    'firstname' => $firstname,
                    'lastname' => $lastname,
                    'email' => $email,
                    'google_id' => $googleId,
                    'password' => null,
                    'status' => AccountStatus::Active,
                    'whmcs_provisioning_status' => ProvisioningStatus::PendingDetails,
                    'email_verified_at' => now(),
                ]);

                event(new Registered($user));
                $user->refresh();
            } else {
                $user->forceFill([
                    'google_id' => $googleId,
                    'email_verified_at' => $user->email_verified_at ?? now(),
                ])->save();
            }
        }

        if (! $user->isActive()) {
            return redirect()->route('login')->withErrors([
                'email' => 'Your account is unavailable. Please contact support.',
            ]);
        }

        return $loginService->login($request, $user);
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function splitName(string $name, string $email): array
    {
        $parts = preg_split('/\s+/', trim($name), 2, PREG_SPLIT_NO_EMPTY) ?: [];

        if (count($parts) === 2) {
            return [$parts[0], $parts[1]];
        }

        if (count($parts) === 1) {
            return [$parts[0], 'Customer'];
        }

        return [Str::before($email, '@'), 'Customer'];
    }
}

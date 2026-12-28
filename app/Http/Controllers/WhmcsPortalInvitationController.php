<?php

namespace App\Http\Controllers;

use App\Enums\AccountStatus;
use App\Enums\ProvisioningStatus;
use App\Http\Requests\CompleteWhmcsPortalInvitationRequest;
use App\Mail\WhmcsPortalPasswordCode;
use App\Models\User;
use App\Models\WhmcsPortalInvitation as WhmcsPortalInvitationRecord;
use App\Services\Security\LoginService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

class WhmcsPortalInvitationController extends Controller
{
    private const CODE_LENGTH = 6;

    private const CODE_EXPIRATION_MINUTES = 10;

    private const CODE_RESEND_COOLDOWN_SECONDS = 60;

    private const CODE_MAX_ATTEMPTS = 5;

    public function show(string $token): View
    {
        $invitation = $this->claimableInvitation($token);

        return view('auth.whmcs-portal-invitation', [
            'token' => $token,
            'email' => $this->maskEmail($invitation->email),
            'codeSent' => $invitation->otp_hash !== null
                && $invitation->otp_expires_at !== null
                && $invitation->otp_expires_at->isFuture(),
            'codeExpiresInMinutes' => self::CODE_EXPIRATION_MINUTES,
        ]);
    }

    public function sendCode(string $token): RedirectResponse
    {
        $invitation = $this->claimableInvitation($token);

        if (config('mail.default') === 'log') {
            return back()->withErrors([
                'email' => 'Email delivery is not configured yet. Contact support to finish setting up your portal access.',
            ]);
        }

        if (
            $invitation->otp_sent_at !== null
            && $invitation->otp_sent_at->greaterThan(now()->subSeconds(self::CODE_RESEND_COOLDOWN_SECONDS))
        ) {
            return redirect()->route('portal.invitation.show', ['token' => $token])
                ->with('status', 'A code was sent recently. Check your email before requesting another.');
        }

        $code = str_pad((string) random_int(0, (10 ** self::CODE_LENGTH) - 1), self::CODE_LENGTH, '0', STR_PAD_LEFT);
        $invitation->forceFill([
            'otp_hash' => Hash::make($code),
            'otp_expires_at' => now()->addMinutes(self::CODE_EXPIRATION_MINUTES),
            'otp_sent_at' => now(),
            'otp_attempts' => 0,
        ])->save();

        try {
            Mail::to($invitation->email)->send(new WhmcsPortalPasswordCode(
                recipientName: $invitation->user->name,
                code: $code,
                expiresInMinutes: self::CODE_EXPIRATION_MINUTES,
            ));
        } catch (Throwable $exception) {
            $invitation->forceFill([
                'otp_hash' => null,
                'otp_expires_at' => null,
                'otp_sent_at' => null,
                'otp_attempts' => 0,
            ])->save();

            Log::warning('Portal invitation password code email could not be sent.', [
                'invitation_id' => $invitation->getKey(),
                'exception' => $exception::class,
            ]);

            return back()->withErrors([
                'email' => 'The verification code could not be sent. Please try again later or contact support.',
            ]);
        }

        return redirect()->route('portal.invitation.show', ['token' => $token])
            ->with('status', 'A verification code has been emailed to '.$this->maskEmail($invitation->email).'.');
    }

    public function complete(
        CompleteWhmcsPortalInvitationRequest $request,
        string $token,
        LoginService $loginService,
    ): RedirectResponse {
        $invitation = $this->claimableInvitation($token);
        $validated = $request->validated();
        $tokenHash = hash('sha256', $token);

        $result = DB::transaction(function () use ($invitation, $validated, $tokenHash): array {
            $lockedInvitation = WhmcsPortalInvitationRecord::query()
                ->whereKey($invitation->getKey())
                ->where('token_hash', $tokenHash)
                ->lockForUpdate()
                ->first();

            if (
                $lockedInvitation === null
                || $lockedInvitation->claimed_at !== null
                || $lockedInvitation->expires_at->isPast()
            ) {
                return ['error' => 'This invitation has expired or was already used. Request a new invitation.'];
            }

            if (
                $lockedInvitation->otp_hash === null
                || $lockedInvitation->otp_expires_at === null
                || $lockedInvitation->otp_expires_at->isPast()
            ) {
                return ['error' => 'The verification code has expired. Request a new code.'];
            }

            if ($lockedInvitation->otp_attempts >= self::CODE_MAX_ATTEMPTS) {
                return ['error' => 'Too many incorrect codes. Request a new code after the resend wait.'];
            }

            if (! Hash::check($validated['code'], $lockedInvitation->otp_hash)) {
                $attempts = $lockedInvitation->otp_attempts + 1;
                $lockedInvitation->forceFill([
                    'otp_attempts' => $attempts,
                    ...($attempts >= self::CODE_MAX_ATTEMPTS ? [
                        'otp_hash' => null,
                        'otp_expires_at' => null,
                    ] : []),
                ])->save();

                return ['error' => $attempts >= self::CODE_MAX_ATTEMPTS
                    ? 'Too many incorrect codes. Request a new code after the resend wait.'
                    : 'That verification code is not correct.'];
            }

            $user = User::query()->lockForUpdate()->find($lockedInvitation->user_id);

            if (
                $user === null
                || $user->status !== AccountStatus::Disabled
                || $user->password !== null
                || $user->whmcs_customer_id !== $lockedInvitation->whmcs_customer_id
                || Str::lower($user->email) !== Str::lower($lockedInvitation->email)
            ) {
                return ['error' => 'This invitation can no longer be used. Contact support.'];
            }

            $user->forceFill([
                'password' => $validated['password'],
                'status' => AccountStatus::Active,
                'email_verified_at' => now(),
                'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
                'whmcs_provisioned_at' => $user->whmcs_provisioned_at ?? now(),
                'whmcs_contact_email' => $lockedInvitation->email,
            ])->save();

            $lockedInvitation->forceFill([
                'claimed_at' => now(),
                'otp_hash' => null,
                'otp_expires_at' => null,
                'otp_sent_at' => null,
                'otp_attempts' => 0,
            ])->save();

            return ['user_id' => $user->getKey()];
        });

        if (isset($result['error'])) {
            throw ValidationException::withMessages(['code' => $result['error']]);
        }

        $user = User::query()->findOrFail($result['user_id']);

        return $loginService->login($request, $user);
    }

    private function claimableInvitation(string $token): WhmcsPortalInvitationRecord
    {
        abort_unless(preg_match('/^[A-Za-z0-9]{64}$/', $token) === 1, 404);

        $invitation = WhmcsPortalInvitationRecord::query()
            ->with('user')
            ->where('token_hash', hash('sha256', $token))
            ->first();

        abort_unless(
            $invitation !== null
                && $invitation->claimed_at === null
                && $invitation->expires_at->isFuture()
                && $invitation->user !== null
                && Str::lower($invitation->user->email) === Str::lower($invitation->email)
                && $invitation->user->status === AccountStatus::Disabled
                && $invitation->user->password === null,
            404,
        );

        return $invitation;
    }

    private function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');
        $visible = mb_substr($local, 0, 1);

        return ($visible !== '' ? $visible : '*').str_repeat('*', max(2, mb_strlen($local) - 1)).'@'.$domain;
    }
}

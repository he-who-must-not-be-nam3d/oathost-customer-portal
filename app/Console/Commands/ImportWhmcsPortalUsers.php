<?php

namespace App\Console\Commands;

use App\Enums\AccountStatus;
use App\Enums\ProvisioningStatus;
use App\Integrations\WHMCS\DTOs\WhmcsClientRecord;
use App\Integrations\WHMCS\WhmcsClientDirectory;
use App\Mail\WhmcsPortalInvitation;
use App\Models\User;
use App\Models\WhmcsPortalInvitation as WhmcsPortalInvitationRecord;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Throwable;

#[Signature('portal:users:import-whmcs {--dry-run : Preview eligible WHMCS clients without changes} {--send-invitations : Create disabled portal accounts and email invitations} {--resend : Rotate and resend pending invitations} {--yes : Skip confirmation before sending invitations}')]
#[Description('Import active WHMCS clients as disabled portal accounts and invite them to set a password')]
class ImportWhmcsPortalUsers extends Command
{
    private const PAGE_SIZE = 100;

    private const INVITATION_EXPIRATION_DAYS = 7;

    public function handle(WhmcsClientDirectory $directory): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $sendInvitations = (bool) $this->option('send-invitations');
        $resend = (bool) $this->option('resend');

        if ($dryRun === $sendInvitations) {
            $this->components->error('Choose exactly one mode: --dry-run or --send-invitations.');

            return self::FAILURE;
        }

        if ($resend && ! $sendInvitations) {
            $this->components->error('--resend requires --send-invitations.');

            return self::FAILURE;
        }

        if ($sendInvitations && config('mail.default') === 'log') {
            $this->components->error('Mail is configured to log only. Configure a real email transport before sending portal invitations.');

            return self::FAILURE;
        }

        try {
            $records = $this->allClients($directory);
        } catch (Throwable $exception) {
            $this->components->error('WHMCS client listing failed: '.$exception->getMessage());

            return self::FAILURE;
        }

        $allEmailCounts = [];
        $activeRecords = [];
        $inactiveCount = 0;
        $invalidEmailCount = 0;

        foreach ($records as $record) {
            $email = Str::lower(trim($record->email));

            if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $allEmailCounts[$email] = ($allEmailCounts[$email] ?? 0) + 1;
            }

            if (strcasecmp($record->status, 'Active') !== 0) {
                $inactiveCount++;

                continue;
            }

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $invalidEmailCount++;

                continue;
            }

            $activeRecords[] = [
                'record' => $record,
                'email' => $email,
            ];
        }

        $uniqueRecords = array_values(array_filter(
            $activeRecords,
            static fn (array $candidate): bool => $allEmailCounts[$candidate['email']] === 1,
        ));
        $duplicateEmailCount = count($activeRecords) - count($uniqueRecords);
        $plans = [];

        foreach ($uniqueRecords as $candidate) {
            $plans[] = [
                'record' => $candidate['record'],
                'email' => $candidate['email'],
                'action' => $this->plannedAction($candidate['record'], $candidate['email'], $resend),
            ];
        }

        $counts = array_count_values(array_column($plans, 'action'));
        $this->components->info(sprintf(
            'WHMCS clients: %d total; %d non-active skipped; %d invalid-email skipped; %d clients with duplicate email skipped.',
            count($records),
            $inactiveCount,
            $invalidEmailCount,
            $duplicateEmailCount,
        ));
        $this->line(sprintf(
            'Actions: %d invitations, %d verified portal accounts to link, %d already active/invited, %d conflicts to review.',
            ($counts['invite'] ?? 0),
            ($counts['link'] ?? 0),
            ($counts['already_active'] ?? 0) + ($counts['already_invited'] ?? 0) + ($counts['already_claimed'] ?? 0),
            ($counts['conflict'] ?? 0),
        ));

        if ($dryRun) {
            $this->info('Dry run complete; no portal accounts or emails were changed.');

            return self::SUCCESS;
        }

        $invitationCount = ($counts['invite'] ?? 0);
        $linkCount = ($counts['link'] ?? 0);

        if (
            ($invitationCount > 0 || $linkCount > 0)
            && ! $this->option('yes')
            && ! $this->confirm("Send {$invitationCount} invitation(s) and link {$linkCount} verified portal account(s)?", false)
        ) {
            $this->warn('Import cancelled; no accounts or emails were changed.');

            return self::SUCCESS;
        }

        $results = [];

        foreach ($plans as $plan) {
            if (! in_array($plan['action'], ['invite', 'link'], true)) {
                $results[$plan['action']] = ($results[$plan['action']] ?? 0) + 1;

                continue;
            }

            try {
                $result = $this->processClient($plan['record'], $plan['email'], $resend);
                $results[$result] = ($results[$result] ?? 0) + 1;
            } catch (QueryException $exception) {
                Log::notice('WHMCS portal import encountered a uniqueness conflict.', [
                    'whmcs_customer_id' => $plan['record']->id,
                    'exception' => $exception::class,
                ]);
                $results['conflict'] = ($results['conflict'] ?? 0) + 1;
            }
        }

        $this->line(sprintf(
            'Results: %d invitations sent, %d linked, %d already active/invited, %d conflicts, %d email failures.',
            ($results['invited'] ?? 0),
            ($results['linked'] ?? 0),
            ($results['already_active'] ?? 0) + ($results['already_invited'] ?? 0) + ($results['already_claimed'] ?? 0),
            ($results['conflict'] ?? 0),
            ($results['mail_failed'] ?? 0),
        ));

        return ($results['mail_failed'] ?? 0) > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return list<WhmcsClientRecord> */
    private function allClients(WhmcsClientDirectory $directory): array
    {
        $clients = [];
        $offset = 0;

        do {
            $page = $directory->page($offset, self::PAGE_SIZE);

            if ($page->clients === []) {
                break;
            }

            array_push($clients, ...$page->clients);
            $offset += count($page->clients);
        } while ($offset < $page->totalResults);

        return $clients;
    }

    private function plannedAction(WhmcsClientRecord $record, string $email, bool $resend): string
    {
        $user = User::query()->where('whmcs_customer_id', $record->id)->first();

        if ($user !== null) {
            if (Str::lower($user->email) !== $email) {
                return 'conflict';
            }

            if ($user->isActive() && $user->hasVerifiedEmail() && ($user->password !== null || $user->google_id !== null)) {
                return 'already_active';
            }

            if ($user->status !== AccountStatus::Disabled || $user->password !== null) {
                return 'conflict';
            }

            $invitation = WhmcsPortalInvitationRecord::query()->where('user_id', $user->id)->first();

            if ($invitation?->claimed_at !== null) {
                return 'already_claimed';
            }

            if (
                $invitation !== null
                && $invitation->sent_at !== null
                && $invitation->expires_at->isFuture()
                && ! $resend
            ) {
                return 'already_invited';
            }

            return 'invite';
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null) {
            return 'invite';
        }

        if (
            $user->whmcs_customer_id === null
            && $user->isActive()
            && $user->hasVerifiedEmail()
            && ($user->password !== null || $user->google_id !== null)
        ) {
            return 'link';
        }

        return 'conflict';
    }

    private function processClient(WhmcsClientRecord $record, string $email, bool $resend): string
    {
        if ($this->plannedAction($record, $email, $resend) === 'link') {
            return DB::transaction(function () use ($record, $email): string {
                $user = User::query()->where('email', $email)->lockForUpdate()->first();

                if ($user === null || $user->whmcs_customer_id !== null || ! $user->isActive() || ! $user->hasVerifiedEmail()) {
                    return 'conflict';
                }

                $user->forceFill([
                    'whmcs_customer_id' => $record->id,
                    'whmcs_contact_email' => $email,
                    'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
                    'whmcs_provisioned_at' => now(),
                ])->save();

                return 'linked';
            });
        }

        $token = Str::random(64);
        $prepared = DB::transaction(function () use ($record, $email, $token, $resend): array {
            $user = User::query()->where('whmcs_customer_id', $record->id)->lockForUpdate()->first();

            if ($user === null) {
                $existingEmailUser = User::query()->where('email', $email)->lockForUpdate()->first();

                if ($existingEmailUser !== null) {
                    return ['action' => 'conflict'];
                }

                $user = User::query()->create([
                    'name' => $record->displayName(),
                    'firstname' => $record->firstName !== '' ? $record->firstName : null,
                    'lastname' => $record->lastName !== '' ? $record->lastName : null,
                    'companyname' => $record->companyName,
                    'address1' => $record->address1,
                    'address2' => $record->address2,
                    'city' => $record->city,
                    'state' => $record->state,
                    'postcode' => $record->postcode,
                    'country' => $record->country,
                    'phonenumber' => $record->phoneNumber,
                    'email' => $email,
                    'password' => null,
                    'status' => AccountStatus::Disabled,
                    'whmcs_customer_id' => $record->id,
                    'whmcs_contact_email' => $email,
                    'whmcs_provisioning_status' => ProvisioningStatus::Provisioned,
                    'whmcs_provisioned_at' => now(),
                ]);
            } elseif (
                Str::lower($user->email) !== $email
                || $user->status !== AccountStatus::Disabled
                || $user->password !== null
            ) {
                return ['action' => 'conflict'];
            }

            $invitation = WhmcsPortalInvitationRecord::query()->where('user_id', $user->id)->lockForUpdate()->first();

            if ($invitation?->claimed_at !== null) {
                return ['action' => 'already_claimed'];
            }

            if (
                $invitation !== null
                && $invitation->sent_at !== null
                && $invitation->expires_at->isFuture()
                && ! $resend
            ) {
                return ['action' => 'already_invited'];
            }

            $invitation ??= new WhmcsPortalInvitationRecord(['user_id' => $user->id]);
            $invitation->forceFill([
                'user_id' => $user->id,
                'whmcs_customer_id' => $record->id,
                'email' => $email,
                'token_hash' => hash('sha256', $token),
                'expires_at' => now()->addDays(self::INVITATION_EXPIRATION_DAYS),
                'sent_at' => null,
                'otp_hash' => null,
                'otp_expires_at' => null,
                'otp_sent_at' => null,
                'otp_attempts' => 0,
                'claimed_at' => null,
            ])->save();

            return [
                'action' => 'invite',
                'invitation_id' => $invitation->id,
                'name' => $user->name,
            ];
        });

        if ($prepared['action'] !== 'invite') {
            return $prepared['action'];
        }

        $invitationUrl = URL::route('portal.invitation.show', ['token' => $token]);

        try {
            Mail::to($email)->send(new WhmcsPortalInvitation(
                recipientName: $prepared['name'],
                invitationUrl: $invitationUrl,
                expiresInDays: self::INVITATION_EXPIRATION_DAYS,
            ));
        } catch (Throwable $exception) {
            Log::warning('WHMCS portal invitation email could not be sent.', [
                'whmcs_customer_id' => $record->id,
                'exception' => $exception::class,
            ]);

            return 'mail_failed';
        }

        WhmcsPortalInvitationRecord::query()
            ->whereKey($prepared['invitation_id'])
            ->update(['sent_at' => now()]);

        return 'invited';
    }
}

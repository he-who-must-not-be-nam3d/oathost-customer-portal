<?php

namespace App\Models;

use App\Enums\AccountStatus;
use App\Enums\ProvisioningStatus;
use Carbon\CarbonImmutable;
use Database\Factories\UserFactory;
use DateTimeInterface;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable([
    'name',
    'firstname',
    'lastname',
    'companyname',
    'address1',
    'address2',
    'city',
    'state',
    'postcode',
    'country',
    'phonenumber',
    'email',
    'password',
    'status',
    'google_id',
    'whmcs_customer_id',
    'whmcs_contact_email',
    'whmcs_provisioning_status',
    'whmcs_provisioned_at',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'two_factor_confirmed_at',
    'email_verified_at',
    'pending_email',
    'notification_preferences',
    'preferences',
])]
#[Hidden([
    'password',
    'remember_token',
    'two_factor_secret',
    'two_factor_recovery_codes',
    'pending_email',
    'whmcs_contact_email',
    'notification_preferences',
    'preferences',
])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'status' => AccountStatus::class,
            'whmcs_provisioning_status' => ProvisioningStatus::class,
            'whmcs_provisioned_at' => 'datetime',
            'two_factor_confirmed_at' => 'datetime',
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'notification_preferences' => 'array',
            'preferences' => 'array',
        ];
    }

    public function notificationPreference(string $channel, string $category): bool
    {
        $preferences = $this->arrayAttribute('notification_preferences');
        $value = data_get($preferences, $channel.'.'.$category);

        if ($value === null) {
            return $channel === 'portal';
        }

        return (bool) $value;
    }

    public function preferredTimezone(): string
    {
        $timezone = (string) ($this->portalPreferences()['timezone'] ?? config('app.timezone', 'UTC'));

        return in_array($timezone, timezone_identifiers_list(), true) ? $timezone : (string) config('app.timezone', 'UTC');
    }

    public function formatDateTime(?DateTimeInterface $value, bool $dateOnly = false): string
    {
        if ($value === null) {
            return '—';
        }

        $preferences = $this->portalPreferences();

        try {
            $date = CarbonImmutable::instance($value)->setTimezone($this->preferredTimezone());
        } catch (\Throwable) {
            $date = CarbonImmutable::instance($value)->setTimezone((string) config('app.timezone', 'UTC'));
        }

        $dateFormat = match ($preferences['date_format'] ?? 'M j, Y') {
            'Y-m-d' => 'Y-m-d',
            'd M Y' => 'd M Y',
            default => 'M j, Y',
        };

        if ($dateOnly) {
            return $date->format($dateFormat);
        }

        $timeFormat = ($preferences['time_format'] ?? '12h') === '24h' ? 'H:i' : 'g:i A';

        return $date->format($dateFormat.' '.$timeFormat);
    }

    /**
     * @return array<string, mixed>
     */
    public function portalPreferences(): array
    {
        return $this->arrayAttribute('preferences');
    }

    public function pendingEmail(): ?string
    {
        $email = $this->getAttributeFromArray('pending_email');

        return is_string($email) && $email !== '' ? $email : null;
    }

    /**
     * @return array<string, mixed>
     */
    private function arrayAttribute(string $key): array
    {
        $value = $this->getAttributeFromArray($key);

        if (is_array($value)) {
            return $value;
        }

        if (is_string($value)) {
            $decoded = json_decode($value, true);

            return is_array($decoded) ? $decoded : [];
        }

        return [];
    }

    /**
     * @return HasMany<UserSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(UserSession::class);
    }

    /** @return HasOne<WhmcsPortalInvitation, $this> */
    public function whmcsPortalInvitation(): HasOne
    {
        return $this->hasOne(WhmcsPortalInvitation::class);
    }

    /**
     * @return MorphMany<PortalDatabaseNotification, $this>
     */
    public function notifications(): MorphMany
    {
        return $this->morphMany(PortalDatabaseNotification::class, 'notifiable')->latest();
    }

    /**
     * @return HasMany<WhmcsSyncState, $this>
     */
    public function whmcsSyncStates(): HasMany
    {
        return $this->hasMany(WhmcsSyncState::class);
    }

    public function isActive(): bool
    {
        return $this->status === AccountStatus::Active;
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_confirmed_at !== null && filled($this->two_factor_secret);
    }

    public function hasCompletedAccountDetails(): bool
    {
        return filled($this->firstname)
            && filled($this->lastname)
            && filled($this->address1)
            && filled($this->city)
            && filled($this->state)
            && filled($this->postcode)
            && filled($this->country)
            && filled($this->phonenumber);
    }

    public function isProvisioned(): bool
    {
        return $this->whmcs_customer_id !== null
            && $this->whmcs_provisioning_status === ProvisioningStatus::Provisioned;
    }

    public function hasPendingWhmcsPortalInvitation(): bool
    {
        return $this->status === AccountStatus::Disabled
            && $this->password === null
            && $this->whmcs_customer_id !== null
            && $this->whmcsPortalInvitation()->whereNull('claimed_at')->exists();
    }

    public function setupDestinationRouteName(): string
    {
        return $this->hasCompletedAccountDetails() ? 'account.setup' : 'account.details.edit';
    }
}

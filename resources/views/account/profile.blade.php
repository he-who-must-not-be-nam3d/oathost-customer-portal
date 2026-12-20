<x-layouts::portal title="Account settings">
    <x-ui.page-header
        title="Profile and preferences"
        description="Portal display settings are managed here. Customer billing/contact records remain in WHMCS."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Account', 'url' => route('account.show')], ['label' => 'Profile and preferences']]"
    />

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <x-form.error-summary />

    @php
        $timezoneOptions = collect($timezones)->mapWithKeys(fn ($timezone) => [$timezone => $timezone])->all();
        $dateFormatOptions = ['M j, Y' => 'Dec 22, 2026', 'd M Y' => '22 Dec 2026', 'Y-m-d' => '2026-12-22'];
        $timeFormatOptions = ['12h' => '12-hour (2:30 PM)', '24h' => '24-hour (14:30)'];
    @endphp

    <x-ui.card title="Portal profile" description="Your display name and date/time preferences affect portal pages only.">
        <form method="POST" action="{{ route('account.profile.update') }}" class="grid gap-4 sm:grid-cols-2">
            @csrf
            @method('PUT')
            <x-form.input name="name" label="Display name" type="text" :value="$user->name" required maxlength="255" class="sm:col-span-2" />
            <x-form.select name="timezone" label="Timezone" :options="$timezoneOptions" :selected="$preferences['timezone'] ?? config('app.timezone', 'UTC')" required />
            <x-form.select name="date_format" label="Date format" :options="$dateFormatOptions" :selected="$preferences['date_format'] ?? 'M j, Y'" required />
            <x-form.select name="time_format" label="Time format" :options="$timeFormatOptions" :selected="$preferences['time_format'] ?? '12h'" required />
            <x-form.actions align="left" class="sm:col-span-2">
                <x-ui.button type="submit" icon="check_circle">Save portal profile</x-ui.button>
            </x-form.actions>
        </form>
    </x-ui.card>

    <x-ui.card title="Sign-in email" description="Changing your email requires verification. For provisioned accounts, the verified change is also sent to WHMCS.">
        <x-ui.detail-list>
            <x-ui.detail-item label="Current email" value-class="font-label text-title-sm text-on-surface">{{ $user->email }}</x-ui.detail-item>
            <x-ui.detail-item label="Verification">
                <x-ui.badge :tone="$user->hasVerifiedEmail() ? 'green' : 'amber'" dot>{{ $user->hasVerifiedEmail() ? 'Verified' : 'Not verified' }}</x-ui.badge>
            </x-ui.detail-item>
        </x-ui.detail-list>

        @if ($user->pendingEmail())
            <div class="mt-4 rounded-md border border-warning/40 bg-warning-container p-4 text-on-warning-container">
                <p class="text-body-sm">Verification is pending for {{ $user->pendingEmail() }}.</p>
                <form method="POST" action="{{ route('account.email.cancel') }}" class="mt-3 flex flex-col gap-3">
                    @csrf
                    @method('DELETE')
                    @if ($user->password !== null)
                        <x-form.input id="cancel_current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required class="max-w-sm" />
                    @endif
                    <x-ui.button type="submit" variant="secondary" size="sm" class="w-fit">Cancel email change</x-ui.button>
                </form>
            </div>
        @endif

        <form method="POST" action="{{ route('account.email.request') }}" class="mt-5 grid gap-4 sm:grid-cols-2">
            @csrf
            <x-form.input name="new_email" label="New email address" type="email" :value="$user->pendingEmail()" autocomplete="email" required maxlength="254" class="sm:col-span-2" />
            @if ($user->password !== null)
                <x-form.input id="email_current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required class="sm:col-span-2 max-w-sm" />
            @endif
            <x-form.actions align="left" class="sm:col-span-2">
                <x-ui.button type="submit" variant="secondary" icon="send">Send verification link</x-ui.button>
            </x-form.actions>
        </form>
    </x-ui.card>

    @if ($user->isProvisioned())
        <x-ui.card title="Customer contact details" description="These details belong to your WHMCS customer account. Updates are sent to WHMCS and mirrored in the portal only after WHMCS accepts them.">
            <form method="POST" action="{{ route('account.contact.update') }}" class="grid gap-4 sm:grid-cols-2">
                @csrf
                @method('PUT')
                <x-form.input name="firstname" label="First name" type="text" :value="$user->firstname" required maxlength="100" />
                <x-form.input name="lastname" label="Last name" type="text" :value="$user->lastname" required maxlength="100" />
                <x-form.input name="companyname" label="Company (optional)" type="text" :value="$user->companyname" maxlength="191" class="sm:col-span-2" />
                <x-form.input name="address1" label="Address line 1" type="text" :value="$user->address1" required maxlength="191" class="sm:col-span-2" />
                <x-form.input name="address2" label="Address line 2 (optional)" type="text" :value="$user->address2" maxlength="191" class="sm:col-span-2" />
                <x-form.input name="city" label="City" type="text" :value="$user->city" required maxlength="100" />
                <x-form.input name="state" label="State / region" type="text" :value="$user->state" required maxlength="100" />
                <x-form.input name="postcode" label="Postal code" type="text" :value="$user->postcode" required maxlength="32" />
                <x-form.input name="country" label="Country code" type="text" :value="$user->country" required maxlength="2" />
                <x-form.input name="phonenumber" label="Phone number" type="tel" :value="$user->phonenumber" required maxlength="40" class="sm:col-span-2" />
                @if ($user->password !== null)
                    <x-form.input id="contact_current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required class="sm:col-span-2 max-w-sm" />
                @endif
                @error('contact')
                    <x-ui.alert tone="danger" class="sm:col-span-2">{{ $message }}</x-ui.alert>
                @enderror
                <x-form.actions align="left" class="sm:col-span-2">
                    <x-ui.button type="submit" variant="secondary" icon="sync">Update WHMCS contact details</x-ui.button>
                    @if ($clientAreaUrl)
                        <x-ui.button href="{{ $clientAreaUrl }}" target="_blank" rel="noopener noreferrer" variant="ghost" icon="open_in_new">Open WHMCS client area</x-ui.button>
                    @endif
                </x-form.actions>
            </form>
        </x-ui.card>
    @else
        <x-ui.card title="Customer contact details">
            <div class="flex flex-col items-start gap-3">
                <p class="text-body-md text-on-surface-variant">Add your billing contact details to complete customer account setup.</p>
                <x-ui.button href="{{ route('account.details.edit') }}" icon="edit">Complete account details</x-ui.button>
            </div>
        </x-ui.card>
    @endif

    <x-ui.card title="Security and notifications" description="Manage sign-in security and choose how you hear from us.">
        <div class="flex flex-wrap gap-3">
            <x-ui.button href="{{ route('account.security') }}" variant="secondary" icon="shield">Security settings</x-ui.button>
            <x-ui.button href="{{ route('notifications.preferences') }}" variant="secondary" icon="notifications">Notification preferences</x-ui.button>
        </div>
    </x-ui.card>
</x-layouts::portal>

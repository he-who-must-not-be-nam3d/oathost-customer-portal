<x-layouts::portal title="Security">
    <x-ui.page-header
        title="Security settings"
        description="Manage two-factor authentication, password and active sessions."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Account', 'url' => route('account.show')], ['label' => 'Security settings']]"
    />

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <x-form.error-summary />

    @if (session('recovery_codes'))
        <x-ui.alert tone="warning" title="Save your recovery codes">
            <p>Each code can be used once. Store them somewhere safe; they will not be shown again.</p>
            <ul class="mt-4 grid gap-2 font-mono text-mono-md sm:grid-cols-2">
                @foreach (session('recovery_codes') as $recoveryCode)
                    <li class="rounded border border-outline-variant bg-surface-container-lowest px-3 py-2 text-on-surface">{{ $recoveryCode }}</li>
                @endforeach
            </ul>
        </x-ui.alert>
    @endif

    <x-ui.card title="Two-factor authentication">
        @if ($user->hasTwoFactorEnabled())
            <div class="flex flex-col gap-4">
                <div>
                    <x-ui.alert tone="success">Two-factor authentication is enabled.</x-ui.alert>
                    <p class="mt-2 text-body-sm text-on-surface-variant">{{ $recoveryCodesRemaining }} recovery {{ $recoveryCodesRemaining === 1 ? 'code' : 'codes' }} remaining.</p>
                </div>

                <div class="grid gap-5 lg:grid-cols-2">
                    <form method="POST" action="{{ route('two-factor.recovery-codes') }}" class="flex flex-col gap-3 rounded border border-outline-variant bg-surface-container-low p-4">
                        @csrf
                        @if ($user->password !== null)
                            <x-form.input id="regen_current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required class="max-w-sm" />
                        @endif
                        <x-ui.button type="submit" variant="secondary" icon="refresh" class="w-fit">Generate new recovery codes</x-ui.button>
                    </form>

                    <form method="POST" action="{{ route('two-factor.disable') }}" class="flex flex-col gap-3 rounded border border-error/30 bg-error-container/30 p-4">
                        @csrf
                        @method('DELETE')
                        @if ($user->password !== null)
                            <x-form.input id="disable_current_password" name="current_password" label="Current password" type="password" autocomplete="current-password" required class="max-w-sm" />
                        @endif
                        <x-ui.button type="submit" variant="danger" icon="lock" class="w-fit">Disable two-factor authentication</x-ui.button>
                    </form>
                </div>
            </div>
        @elseif ($twoFactorQrCode !== null)
            <div class="flex flex-col gap-4">
                <p class="text-body-md text-on-surface-variant">Scan this QR code with your authenticator app, then enter the 6-digit code it shows.</p>
                <img src="{{ $twoFactorQrCode }}" alt="Two-factor authentication QR code" class="h-56 w-56 rounded border border-outline-variant bg-white p-3">
                <form method="POST" action="{{ route('two-factor.confirm') }}" class="flex flex-col gap-4">
                    @csrf
                    <x-form.input id="code" name="code" label="Authentication code" type="text" inputmode="numeric" autocomplete="one-time-code" required class="max-w-xs" />
                    <x-ui.button type="submit" icon="verified_user" class="w-fit">Confirm and enable</x-ui.button>
                </form>
            </div>
        @else
            <div class="flex flex-col items-start gap-4">
                <p class="text-body-md text-on-surface-variant">Add a second step to your sign-in using an authenticator app.</p>
                <form method="POST" action="{{ route('two-factor.enable') }}">
                    @csrf
                    <x-ui.button type="submit" icon="security">Set up two-factor authentication</x-ui.button>
                </form>
            </div>
        @endif
    </x-ui.card>

    <x-ui.card title="Security notifications" description="Review sign-in and security-related account events.">
        <div class="flex flex-wrap gap-3">
            <x-ui.button href="{{ route('notifications.index') }}" variant="secondary" icon="notifications">View notifications</x-ui.button>
            <x-ui.button href="{{ route('notifications.preferences') }}" variant="secondary" icon="tune">Manage preferences</x-ui.button>
        </div>
    </x-ui.card>

    <x-ui.card title="Password" description="Choose a new password for signing in to the portal.">
        <form method="POST" action="{{ route('account.password.update') }}" class="flex flex-col gap-4">
            @csrf
            @method('PUT')
            <x-form.input
                id="current_password"
                name="current_password"
                label="Current password"
                type="password"
                autocomplete="current-password"
                :required="$user->password !== null"
                :hint="$user->password === null ? 'Your account currently signs in with Google or a reset link.' : null"
                class="max-w-sm"
            />
            <x-form.input id="password" name="password" label="New password" type="password" required autocomplete="new-password" revealable class="max-w-sm" />
            <x-form.input id="password_confirmation" name="password_confirmation" label="Confirm new password" type="password" required autocomplete="new-password" revealable class="max-w-sm" />
            <x-ui.button type="submit" icon="lock" class="w-fit">Update password</x-ui.button>
        </form>
    </x-ui.card>

    <x-ui.card title="Active sessions" description="Sign out browsers or devices you no longer use.">
        <x-slot:actions>
            <form method="POST" action="{{ route('account.sessions.destroy-others') }}">
                @csrf
                @method('DELETE')
                <x-ui.button type="submit" variant="secondary" size="sm" icon="logout">Sign out other sessions</x-ui.button>
            </form>
        </x-slot:actions>

        <ul class="flex flex-col gap-3">
            @forelse ($activeSessions as $activeSession)
                <li class="rounded border border-outline-variant bg-surface-container-low p-4 text-body-sm">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div>
                            <p class="font-label text-title-sm text-on-surface">{{ $activeSession->user_agent ?: 'Unknown device' }}</p>
                            <p class="mt-1 font-label text-label-sm text-on-surface-variant">{{ $activeSession->ip_address ?: 'Unknown IP' }} &middot; Last active {{ $activeSession->last_activity_at?->diffForHumans() }}</p>
                            @if ($currentSessionHash !== null && $activeSession->session_hash === $currentSessionHash)
                                <x-ui.badge tone="green" dot class="mt-2">This device</x-ui.badge>
                            @endif
                        </div>
                        @if ($currentSessionHash === null || $activeSession->session_hash !== $currentSessionHash)
                            <form method="POST" action="{{ route('account.sessions.destroy', $activeSession) }}">
                                @csrf
                                @method('DELETE')
                                <x-ui.button type="submit" variant="secondary" size="sm">Sign out</x-ui.button>
                            </form>
                        @endif
                    </div>
                </li>
            @empty
                <li class="text-body-sm text-on-surface-variant">No active sessions found.</li>
            @endforelse
        </ul>
    </x-ui.card>
</x-layouts::portal>

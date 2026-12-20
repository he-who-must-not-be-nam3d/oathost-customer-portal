<x-layouts::portal title="Account">
    <x-ui.page-header
        title="Welcome, {{ $user->name ?: $user->firstname }}"
        :description="$user->email"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Account']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('account.profile') }}" variant="secondary" icon="settings">Manage profile and preferences</x-ui.button>
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <x-form.error-summary />

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.card title="Profile" description="Your customer contact information.">
            <x-ui.detail-list>
                <x-ui.detail-item label="Name">{{ $user->name ?: trim($user->firstname.' '.$user->lastname) ?: '—' }}</x-ui.detail-item>
                <x-ui.detail-item label="Email">{{ $user->email }}</x-ui.detail-item>
                <x-ui.detail-item label="Company">{{ $user->companyname ?: '—' }}</x-ui.detail-item>
                <x-ui.detail-item label="Phone">{{ $user->phonenumber ?: '—' }}</x-ui.detail-item>
            </x-ui.detail-list>
        </x-ui.card>

        <x-ui.card title="Security" description="Sign-in protection and active sessions.">
            <p class="text-body-md text-on-surface-variant">
                Two-factor authentication is
                <strong class="font-label text-on-surface">{{ $user->hasTwoFactorEnabled() ? 'enabled' : 'not enabled' }}</strong>.
            </p>
            <p class="mt-1 text-body-sm text-on-surface-variant">{{ $activeSessionCount }} active {{ $activeSessionCount === 1 ? 'session' : 'sessions' }}.</p>
            <x-ui.button href="{{ route('account.security') }}" variant="secondary" icon="shield" class="mt-4">Manage security settings</x-ui.button>
        </x-ui.card>
    </div>
</x-layouts::portal>

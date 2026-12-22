<x-layouts::portal title="Notification preferences">
    <x-ui.page-header
        title="Notification preferences"
        description="Choose which categories appear in your portal and which may be emailed."
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Notifications', 'url' => route('notifications.index')], ['label' => 'Preferences']]"
    />

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    <form method="POST" action="{{ route('notifications.preferences.update') }}" class="flex flex-col gap-5">
        @csrf
        @method('PUT')

        <x-ui.table>
            <x-ui.table.head>
                <x-ui.table.row>
                    <x-ui.table.heading>Category</x-ui.table.heading>
                    <x-ui.table.heading>Portal</x-ui.table.heading>
                    <x-ui.table.heading>Email</x-ui.table.heading>
                </x-ui.table.row>
            </x-ui.table.head>
            <x-ui.table.body>
                @foreach ($categories as $category => $label)
                    <x-ui.table.row>
                        <x-ui.table.heading scope="row" class="bg-transparent font-label text-title-sm normal-case text-on-surface">{{ $label }}</x-ui.table.heading>
                        <x-ui.table.cell>
                            <input type="hidden" name="portal[{{ $category }}]" value="0">
                            <x-form.checkbox
                                name="portal[{{ $category }}]"
                                value="1"
                                :label="'Show '.$label.' in portal'"
                                label-class="sr-only"
                                :checked="(bool) ($preferences['portal'][$category] ?? false)"
                            />
                        </x-ui.table.cell>
                        <x-ui.table.cell>
                            <input type="hidden" name="email[{{ $category }}]" value="0">
                            <x-form.checkbox
                                name="email[{{ $category }}]"
                                value="1"
                                :label="'Email '.$label"
                                label-class="sr-only"
                                :checked="(bool) ($preferences['email'][$category] ?? false)"
                            />
                        </x-ui.table.cell>
                    </x-ui.table.row>
                @endforeach
            </x-ui.table.body>
        </x-ui.table>

        @if (! $emailEnabled)
            <x-ui.alert tone="warning">Email delivery is disabled for this installation. Your email preferences will be saved and take effect if an administrator enables `PORTAL_EMAIL_NOTIFICATIONS` and configures mail.</x-ui.alert>
        @endif

        <x-form.actions align="left">
            <x-ui.button type="submit" icon="check_circle">Save preferences</x-ui.button>
            <x-ui.button href="{{ route('account.profile') }}" variant="secondary" icon="settings">Account settings</x-ui.button>
        </x-form.actions>
    </form>
</x-layouts::portal>

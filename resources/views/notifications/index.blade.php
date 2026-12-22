<x-layouts::portal title="Notifications">
    <x-ui.page-header
        title="Notifications"
        :description="$unreadCount.' unread '.($unreadCount === 1 ? 'notification' : 'notifications')"
        :breadcrumbs="[['label' => 'Portal', 'url' => route('dashboard')], ['label' => 'Notifications']]"
    >
        <x-slot:actions>
            <x-ui.button href="{{ route('notifications.preferences') }}" variant="secondary" icon="tune">Preferences</x-ui.button>
            @if ($unreadCount > 0)
                <form method="POST" action="{{ route('notifications.read-all') }}">
                    @csrf
                    <x-ui.button type="submit" icon="check_circle">Mark all read</x-ui.button>
                </form>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if (session('status'))
        <x-ui.alert tone="success">{{ session('status') }}</x-ui.alert>
    @endif

    @if ($notifications->isEmpty())
        <x-ui.empty-state title="No notifications" description="There are no notifications in the categories you have enabled." icon="notifications" />
    @else
        <div class="flex flex-col gap-3">
            @foreach ($notifications as $notification)
                @php($data = is_array($notification->data) ? $notification->data : [])
                <article class="rounded-md border p-4 shadow-card {{ $notification->read_at === null ? 'border-info/40 bg-info-container/40' : 'border-outline-variant bg-surface-container-lowest' }}">
                    <div class="flex flex-wrap items-start justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="font-label text-title-md text-on-surface">{{ $data['title'] ?? 'Notification' }}</h2>
                                @if ($notification->read_at === null)
                                    <x-ui.badge tone="blue" dot>Unread</x-ui.badge>
                                @endif
                                <x-ui.badge>{{ ucfirst($categories[$notification->id] ?? 'account') }}</x-ui.badge>
                            </div>
                            @if (! empty($data['message']))
                                <p class="mt-2 whitespace-pre-line text-body-sm text-on-surface-variant">{{ $data['message'] }}</p>
                            @endif
                            <p class="mt-2 font-label text-label-sm text-on-surface-variant">{{ $user->formatDateTime($notification->created_at) }}</p>
                        </div>
                        <div class="flex shrink-0 items-center gap-3">
                            <a href="{{ $links[$notification->id] ?? route('dashboard') }}" class="font-label text-label-lg text-primary underline-offset-4 hover:underline">View</a>
                            @if ($notification->read_at === null)
                                <form method="POST" action="{{ route('notifications.read', $notification->id) }}">
                                    @csrf
                                    <button type="submit" class="font-label text-label-lg text-on-surface-variant underline-offset-4 hover:text-on-surface hover:underline">Mark read</button>
                                </form>
                            @endif
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        <x-ui.pagination :paginator="$notifications" />
    @endif
</x-layouts::portal>
